<?php

declare(strict_types=1);

namespace App\Services\Api;

use App\Enums\SubscriberSource;
use App\Enums\SubscriberStatus;
use App\Models\EmailList;
use App\Models\ListField;
use App\Models\Subscriber;
use App\Services\Imports\ImportGuard;
use App\Services\Lists\FieldValueService;
use App\Services\Verification\RealTimeGate;

/**
 * Single write path for API subscriber inserts/updates (Part 5,
 * F-Endpoints-to-impleme-003/004) — shared by the single-create endpoint, the
 * sync bulk path and the queued bulk chunks. Applies, in order:
 *
 *   1. blacklist guard — same ImportGuard semantics as CSV imports (WP-16
 *      apply-at-import setting + D-74 isolation via BlacklistMatcher);
 *   2. real-time verification — RealTimeGate, the hook its docblock reserves
 *      for "the API insert endpoint";
 *   3. duplicate handling — update / skip / error per caller;
 *   4. custom-field validation per ListFieldType via FieldValueService;
 *   5. the actual model write — status changes always go through the
 *      Subscriber model so lifecycle cascades fire.
 */
final class ApiSubscriberWriter
{
    public const RESULT_CREATED = 'created';

    public const RESULT_UPDATED = 'updated';

    public const RESULT_SKIPPED = 'skipped';

    public const RESULT_DUPLICATE = 'duplicate';

    public const RESULT_BLACKLISTED = 'blacklisted';

    public const RESULT_REJECTED = 'rejected';

    public const RESULT_INVALID = 'invalid';

    public function __construct(
        private readonly FieldValueService $fieldValues,
        private readonly RealTimeGate $realTimeGate,
    ) {}

    /**
     * @param  array{email: string, status?: string|null, ip?: string|null, fields?: array<string, mixed>|null}  $payload
     * @param  'update'|'skip'|'error'  $onDuplicate
     * @return array{result: string, subscriber: Subscriber|null, errors: array<string, list<string>>}
     */
    public function write(EmailList $list, array $payload, string $onDuplicate = 'error'): array
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            // Bulk rows and queued chunks arrive without per-row FormRequest
            // validation — invalid addresses fail as single items.
            return $this->result(self::RESULT_INVALID, errors: ['email' => [__('validation.email', ['attribute' => 'email'])]]);
        }

        if ($this->guard()?->shouldSkip($email, $list) === true) {
            return $this->result(self::RESULT_BLACKLISTED, errors: ['email' => [__('api.errors.email_blacklisted')]]);
        }

        $rejection = $this->realTimeGate->rejects($list, $email);

        if ($rejection !== null) {
            return $this->result(self::RESULT_REJECTED, errors: ['email' => [$rejection]]);
        }

        /** @var Subscriber|null $existing */
        $existing = Subscriber::withoutTenancy()
            ->where('list_id', $list->id)
            ->where('email', $email)
            ->first();

        // Resolved AFTER the duplicate lookup (but validated before the
        // duplicate branches, so field errors still win) purely so the
        // F-2.2.9-005 unique check can ignore the row being updated.
        [$fieldMap, $fieldErrors] = $this->resolveFields($list, $payload['fields'] ?? null, $existing?->id);

        if ($fieldErrors !== []) {
            return $this->result(self::RESULT_INVALID, errors: $fieldErrors);
        }

        $status = SubscriberStatus::tryFrom((string) ($payload['status'] ?? '')) ?? SubscriberStatus::Confirmed;

        if ($existing !== null) {
            if ($onDuplicate === 'error') {
                return $this->result(self::RESULT_DUPLICATE, $existing, ['email' => [__('api.errors.duplicate_subscriber')]]);
            }

            if ($onDuplicate === 'skip') {
                return $this->result(self::RESULT_SKIPPED, $existing);
            }

            if (array_key_exists('status', $payload) && $payload['status'] !== null) {
                $existing->status = $status; // Through the model — cascades fire.
            }

            if (array_key_exists('ip', $payload) && $payload['ip'] !== null) {
                $existing->ip = (string) $payload['ip'];
            }

            $existing->save();
            $this->applyFields($existing, $fieldMap);

            return $this->result(self::RESULT_UPDATED, $existing->refresh());
        }

        $subscriber = new Subscriber;
        $subscriber->customer_id = $list->customer_id;
        $subscriber->list_id = $list->id;
        $subscriber->email = $email;
        $subscriber->status = $status;
        $subscriber->source = SubscriberSource::Api;
        $subscriber->ip = isset($payload['ip']) ? (string) $payload['ip'] : null;
        $subscriber->save();

        $this->applyFields($subscriber, $fieldMap);

        return $this->result(self::RESULT_CREATED, $subscriber);
    }

    /**
     * @return array{0: list<array{0: ListField, 1: mixed}>, 1: array<string, list<string>>}
     */
    private function resolveFields(EmailList $list, ?array $fields, ?int $ignoreSubscriberId = null): array
    {
        if ($fields === null || $fields === []) {
            return [[], []];
        }

        $byTag = $list->fields->keyBy('tag');
        $map = [];
        $errors = [];

        foreach ($fields as $tag => $value) {
            $tag = strtoupper(trim((string) $tag));

            /** @var ListField|null $field */
            $field = $byTag->get($tag);

            if ($field === null) {
                $errors["fields.{$tag}"] = [__('validation.exists', ['attribute' => $tag])];

                continue;
            }

            $messages = $this->fieldValues->validateValue($field, $value);

            // F-2.2.9-005 — per-field unique values. validateValue() covers the
            // type rules only, so the unique rule is applied here explicitly:
            // without it the API would be the one door that bypasses the
            // constraint the public form and the panel both enforce.
            if ($messages === [] && (bool) $field->is_unique
                && $this->fieldValues->valueTaken($field, $value, $ignoreSubscriberId)) {
                $messages = [__('lists.fields.not_unique', ['label' => $field->label])];
            }

            if ($messages !== []) {
                $errors["fields.{$tag}"] = array_values($messages);

                continue;
            }

            $map[] = [$field, $value];
        }

        return [$map, $errors];
    }

    /**
     * @param  list<array{0: ListField, 1: mixed}>  $fieldMap
     */
    private function applyFields(Subscriber $subscriber, array $fieldMap): void
    {
        foreach ($fieldMap as [$field, $value]) {
            $this->fieldValues->set($subscriber, $field, $value);
        }
    }

    private function guard(): ?ImportGuard
    {
        return app()->bound(ImportGuard::class) ? app(ImportGuard::class) : null;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array{result: string, subscriber: Subscriber|null, errors: array<string, list<string>>}
     */
    private function result(string $result, ?Subscriber $subscriber = null, array $errors = []): array
    {
        return ['result' => $result, 'subscriber' => $subscriber, 'errors' => $errors];
    }
}

<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Transactional;

/**
 * One transactional message request (spec §2.11 F-2.11-003) — the shape both
 * the REST API and the panel resend action hand to TransactionalSender.
 *
 * Either `templateSlug` (send-template) or an inline subject+html/text pair
 * (send) must be present; the sender resolves and validates that.
 * `variables` are `{TAG}` placeholder values, keys upper-cased on
 * construction so a caller may send `{"first_name": …}` or `{"FIRST_NAME": …}`
 * interchangeably.
 *
 * NOT readonly-promoted through a queued job: the job carries the log id, not
 * this DTO, so D-46 does not apply — but readonly is still avoided for
 * consistency with the rest of the send stack.
 */
final class TransactionalMessageData
{
    /**
     * @param  array<string, string>  $variables
     */
    public function __construct(
        public string $toEmail,
        public ?string $toName = null,
        public ?string $subject = null,
        public ?string $html = null,
        public ?string $text = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        public ?string $templateSlug = null,
        public array $variables = [],
        public ?bool $trackOpens = null,
        public ?bool $trackClicks = null,
    ) {
        $this->variables = self::normalizeVariables($variables);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            toEmail: mb_strtolower(trim((string) ($payload['to'] ?? $payload['to_email'] ?? ''))),
            toName: self::stringOrNull($payload['to_name'] ?? null),
            subject: self::stringOrNull($payload['subject'] ?? null),
            html: self::stringOrNull($payload['html'] ?? null),
            text: self::stringOrNull($payload['text'] ?? null),
            fromEmail: self::stringOrNull($payload['from_email'] ?? null),
            fromName: self::stringOrNull($payload['from_name'] ?? null),
            replyTo: self::stringOrNull($payload['reply_to'] ?? null),
            templateSlug: self::stringOrNull($payload['template'] ?? $payload['template_slug'] ?? null),
            variables: is_array($payload['variables'] ?? null) ? $payload['variables'] : [],
            trackOpens: isset($payload['track_opens']) ? (bool) $payload['track_opens'] : null,
            trackClicks: isset($payload['track_clicks']) ? (bool) $payload['track_clicks'] : null,
        );
    }

    /**
     * @param  array<mixed, mixed>  $variables
     * @return array<string, string>
     */
    public static function normalizeVariables(array $variables): array
    {
        $out = [];

        foreach ($variables as $key => $value) {
            $name = mb_strtoupper(trim((string) $key));

            if ($name === '' || is_array($value) || is_object($value)) {
                continue;
            }

            $out[$name] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        return $out;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

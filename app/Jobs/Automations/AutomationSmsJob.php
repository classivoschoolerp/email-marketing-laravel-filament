<?php

declare(strict_types=1);

namespace App\Jobs\Automations;

use App\Enums\ListFieldType;
use App\Jobs\Concerns\IdempotentJob;
use App\Models\AutomationNode;
use App\Models\AutomationRun;
use App\Models\AutomationRunLog;
use App\Models\Customer;
use App\Models\ListField;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\Subscriber;
use App\Services\Sms\SmsRejection;
use App\Services\Sms\SmsSender;
use App\Sms\PhoneNumber;
use App\Support\Queue\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/**
 * §2.10 F-2.10-012 — sends the SMS for one automation `action.sms` node.
 *
 * Idempotency (docs/ARCHITECTURE.md rule 6) is the job key `automation-sms:{run}:{node}`,
 * the same shape AutomationSendJob uses for email. There is no second
 * database arbiter because SmsSender's own (campaign, subscriber) claim does
 * not apply to automation traffic — the key is therefore released on every
 * path that decides NOT to send, so a legitimate re-dispatch is not dropped
 * (D-61).
 *
 * The recipient's number comes from a list field of the subscriber's list:
 * the node names one, otherwise the list's first `phone` field is used. A
 * missing or unusable number is logged on the run's trail and the journey
 * continues — the executor already returned CONTINUE, so nothing wedges.
 *
 * Engine purity (AutomationEnginePurityTest): no Filament, Livewire,
 * controller or Request imports here.
 */
class AutomationSmsJob implements ShouldQueue
{
    use Dispatchable;
    use IdempotentJob;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public readonly int $runId,
        public readonly int $nodeId,
    ) {
        $this->onQueue(Queues::AUTOMATION);
    }

    public function idempotencyKey(): string
    {
        return 'automation-sms:'.$this->runId.':'.$this->nodeId;
    }

    public function handle(SmsSender $sender): void
    {
        $run = AutomationRun::withoutTenancy()->find($this->runId);
        $node = AutomationNode::withoutGlobalScopes()->find($this->nodeId);

        if ($run === null || $node === null) {
            $this->releaseIdempotencyKey();

            return;
        }

        $customer = Customer::query()->withoutGlobalScopes()->find($run->customer_id);
        $subscriber = Subscriber::withoutTenancy()->find($run->subscriber_id);

        if ($customer === null || $subscriber === null) {
            $this->releaseIdempotencyKey();

            return;
        }

        $number = $this->numberFor($subscriber, $node);

        if ($number === null) {
            $this->log($run, $node, __('automations.errors.sms_no_number'));

            return;
        }

        $gateway = $this->gatewayFor($node, (int) $customer->id);

        try {
            $sender->accept(
                customer: $customer,
                to: $number,
                body: (string) $node->config('body', ''),
                gateway: $gateway,
                senderId: $this->stringOrNull($node->config('sender_id')),
                source: SmsLog::SOURCE_AUTOMATION,
                subscriber: $subscriber,
                shortenLinks: (bool) $node->config('shorten_links', true),
            );
        } catch (SmsRejection $rejection) {
            $this->log($run, $node, $rejection->getMessage());
        }
    }

    private function numberFor(Subscriber $subscriber, AutomationNode $node): ?string
    {
        $fieldId = $node->config('phone_field_id');
        $query = ListField::withoutTenancy()->where('list_id', $subscriber->list_id);

        $field = $fieldId !== null && (int) $fieldId > 0
            ? (clone $query)->whereKey((int) $fieldId)->first()
            : null;

        $field ??= $query->where('type', ListFieldType::Phone)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($field === null) {
            return null;
        }

        $raw = $subscriber->fieldValues()->where('list_field_id', $field->id)->value('value');

        return PhoneNumber::normalize($raw === null ? null : (string) $raw);
    }

    private function gatewayFor(AutomationNode $node, int $customerId): ?SmsGatewayConfig
    {
        $id = $node->config('sms_gateway_id');

        if ($id === null || (int) $id <= 0) {
            return null; // SmsSender falls back to the account default
        }

        /** @var SmsGatewayConfig|null */
        return SmsGatewayConfig::withoutTenancy()
            ->where('customer_id', $customerId)
            ->whereKey((int) $id)
            ->first();
    }

    private function log(AutomationRun $run, AutomationNode $node, string $error): void
    {
        AutomationRunLog::query()->create([
            'automation_id' => $run->automation_id,
            'run_id' => $run->id,
            'node_id' => $node->id,
            'node_type' => $node->type->value,
            'action' => AutomationRunLog::ACTION_ERROR,
            'detail' => ['error' => $error],
            'created_at' => Carbon::now(),
        ]);
    }

    private function stringOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

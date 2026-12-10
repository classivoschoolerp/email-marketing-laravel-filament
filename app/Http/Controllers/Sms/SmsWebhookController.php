<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Services\Sms\SmsOptOutService;
use App\Sms\SmsGatewayRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Inbound gateway webhooks (spec §2.10 F-2.10-005 STOP keywords,
 * F-2.10-006 delivery reports).
 *
 * ONE endpoint pair per configured gateway, addressed by the gateway uid:
 *
 *   POST /sms/webhook/{gateway_uid}/inbound   — MO messages (STOP/START)
 *   POST /sms/webhook/{gateway_uid}/delivery  — delivery receipts
 *
 * The uid resolves the tenant, so no ambient auth exists and none is
 * possible: the endpoints are CSRF-exempt machine endpoints (the same
 * treatment as the RFC 8058 one-click unsubscribe). Vendor payload shapes are
 * decoded by the driver's parseWebhook(), so adding a vendor never touches
 * this controller.
 *
 * TENANCY: every write is scoped to the gateway's customer — a delivery
 * receipt naming another tenant's message id updates nothing.
 */
class SmsWebhookController extends Controller
{
    public function __construct(
        private readonly SmsGatewayRegistry $registry,
        private readonly SmsOptOutService $optOuts,
    ) {}

    /** POST /sms/webhook/{gateway_uid}/inbound */
    public function inbound(Request $request, string $gatewayUid): JsonResponse
    {
        $gateway = $this->gateway($gatewayUid);
        $customer = Customer::query()->withoutGlobalScopes()->find($gateway->customer_id);

        abort_if($customer === null, 404);

        $handled = [];

        foreach ($this->events($gateway, $request) as $event) {
            if (($event['type'] ?? '') !== 'inbound') {
                continue;
            }

            $action = $this->optOuts->handleInbound(
                $customer,
                (string) ($event['from'] ?? ''),
                (string) ($event['text'] ?? ''),
            );

            if ($action !== null) {
                $handled[] = $action;
            }
        }

        return response()->json(['handled' => $handled]);
    }

    /** POST /sms/webhook/{gateway_uid}/delivery */
    public function delivery(Request $request, string $gatewayUid): JsonResponse
    {
        $gateway = $this->gateway($gatewayUid);
        $updated = 0;

        foreach ($this->events($gateway, $request) as $event) {
            if (($event['type'] ?? '') !== 'delivery') {
                continue;
            }

            $messageId = trim((string) ($event['message_id'] ?? ''));

            if ($messageId === '') {
                continue;
            }

            /** @var SmsLog|null $log */
            $log = SmsLog::withoutTenancy()
                ->where('customer_id', $gateway->customer_id)
                ->where(function ($query) use ($messageId): void {
                    $query->where('gateway_message_id', $messageId)
                        ->orWhere('uid', $messageId); // vendors that echo our client-ref
                })
                ->first();

            if ($log === null) {
                continue;
            }

            $status = (string) ($event['status'] ?? '');

            if (! in_array($status, SmsLog::STATUSES, true)) {
                continue;
            }

            $log->forceFill([
                'status' => $status,
                'error' => $event['error'] ?? $log->error,
                'delivered_at' => $status === SmsLog::STATUS_DELIVERED ? Carbon::now() : $log->delivered_at,
            ])->save();

            if ($status === SmsLog::STATUS_DELIVERED && $log->sms_campaign_id !== null) {
                SmsCampaign::withoutTenancy()->whereKey($log->sms_campaign_id)->increment('delivered_count');
            }

            $updated++;
        }

        return response()->json(['updated' => $updated]);
    }

    private function gateway(string $uid): SmsGatewayConfig
    {
        /** @var SmsGatewayConfig|null $gateway */
        $gateway = SmsGatewayConfig::withoutTenancy()->where('uid', $uid)->first();

        abort_if($gateway === null, 404);

        return $gateway;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(SmsGatewayConfig $gateway, Request $request): array
    {
        if (! $this->registry->has((string) $gateway->driver)) {
            return [];
        }

        return $this->registry->forGateway($gateway)->parseWebhook($request->all());
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DataTransferObjects\Transactional\TransactionalMessageData;
use App\Http\Requests\Api\V1\SendSmsRequest;
use App\Http\Resources\Api\V1\SmsMessageResource;
use App\Models\Customer;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Services\Sms\SmsRejection;
use App\Services\Sms\SmsSender;
use App\Support\Api\ApiEnvelope;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Transactional SMS API (spec §2.10 F-2.10-008).
 *
 *   POST /sms/send   queue one message
 *   GET  /sms/{id}   its status, including gateway delivery receipts
 *
 * Tenancy comes from the API key: ApiAuthenticate binds the customer, the
 * SmsLog global scope fences the read, and the optional `gateway` uid is
 * re-resolved inside the tenant — a foreign gateway uid is a 422, never a
 * cross-tenant send.
 */
final class SmsController extends ApiController
{
    public function __construct(private readonly SmsSender $sender) {}

    public function send(SendSmsRequest $request): JsonResponse
    {
        $customer = $this->customer();
        $data = $request->validated();

        $gateway = null;
        $gatewayUid = trim((string) ($data['gateway'] ?? ''));

        if ($gatewayUid !== '') {
            /** @var SmsGatewayConfig|null $gateway */
            $gateway = SmsGatewayConfig::query()->where('uid', $gatewayUid)->first();

            if ($gateway === null) {
                return ApiEnvelope::error('no_gateway', __('sms.errors.no_gateway'), 422);
            }
        }

        try {
            $log = $this->sender->accept(
                customer: $customer,
                to: (string) $data['to'],
                body: (string) $data['body'],
                gateway: $gateway,
                senderId: $data['sender_id'] ?? null,
                variables: TransactionalMessageData::normalizeVariables((array) ($data['variables'] ?? [])),
                source: SmsLog::SOURCE_TRANSACTIONAL,
            );
        } catch (SmsRejection $rejection) {
            return ApiEnvelope::error($rejection->errorCode, $rejection->getMessage(), $rejection->status);
        }

        return ApiEnvelope::data([
            'id' => $log->uid,
            'to' => $log->to_number,
            'status' => $log->status,
            'segments' => (int) $log->segments,
            'encoding' => (string) $log->encoding,
            'credits' => (int) $log->credits,
        ], status: 202);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        /** @var SmsLog|null $log */
        $log = SmsLog::query()->where('uid', $id)->first();

        if ($log === null) {
            $this->notFound();
        }

        return ApiEnvelope::data((new SmsMessageResource($log))->resolve($request));
    }

    private function customer(): Customer
    {
        $customer = app(CurrentCustomer::class)->get();

        if (! $customer instanceof Customer) {
            $this->notFound();
        }

        return $customer;
    }
}

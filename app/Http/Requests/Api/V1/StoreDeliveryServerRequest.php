<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\DeliveryServerStatus;
use App\Enums\QuotaExceededAction;
use App\Enums\ServerProtocol;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/delivery-servers (F-Endpoints-to-impleme-015).
 *
 * The rule set is the writable surface of the model: `customer_id`,
 * `customer_groups`, `locked`, `use_for`, `warmup_plan_id` and
 * `validation_token` are deliberately absent — those are admin-side columns
 * (D-53) and must not be settable by a tenant key. Secrets are accepted on the
 * way IN (they land in the encrypted columns, D-48) but never come back out.
 */
class StoreDeliveryServerRequest extends ApiRequest
{
    /**
     * Attributes a tenant key may write, shared with the update request.
     *
     * @return array<string, mixed>
     */
    public static function writableRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['nullable', Rule::enum(ServerProtocol::class)],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:2000'],
            'api_key' => ['nullable', 'string', 'max:2000'],
            'region' => ['nullable', 'string', 'max:64'],
            'from_email' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'reply_to_email' => ['nullable', 'email', 'max:255'],
            'force_from' => ['nullable', 'boolean'],
            'force_reply_to' => ['nullable', 'boolean'],
            'probability' => ['nullable', 'integer', 'min:0', 'max:100'],
            'hourly_quota' => ['nullable', 'integer', 'min:0'],
            'daily_quota' => ['nullable', 'integer', 'min:0'],
            'monthly_quota' => ['nullable', 'integer', 'min:0'],
            'quota_exceeded_action' => ['nullable', Rule::enum(QuotaExceededAction::class)],
            'max_connection_messages' => ['nullable', 'integer', 'min:0'],
            'connection_timeout' => ['nullable', 'integer', 'min:1', 'max:600'],
            'keep_alive' => ['nullable', 'boolean'],
            'custom_headers' => ['nullable', 'array'],
            'dkim_signing_enabled' => ['nullable', 'boolean'],
            'dkim_private_key' => ['nullable', 'string'],
            'dkim_selector' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', Rule::in([
                DeliveryServerStatus::Active->value,
                DeliveryServerStatus::Inactive->value,
            ])],
            'config' => ['nullable', 'array'],
        ];
    }

    public function rules(): array
    {
        return array_merge(
            ['type' => ['required', 'string', 'max:32']],
            self::writableRules(creating: true),
        );
    }
}

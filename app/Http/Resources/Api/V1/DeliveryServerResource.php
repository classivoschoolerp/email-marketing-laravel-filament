<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\DeliveryServer;
use Illuminate\Http\Request;

/**
 * API shape of a delivery server (F-Endpoints-to-impleme-015).
 *
 * D-48: the encrypted secret columns (`password`, `api_key`,
 * `dkim_private_key`) and the `validation_token` are NEVER serialised — the
 * attribute list below is an explicit allow-list, not `$model->toArray()`, so
 * a future column cannot leak by accident. `has_password` / `has_api_key` /
 * `has_dkim_private_key` booleans tell an integration whether a secret is set
 * without revealing it.
 *
 * D-53: `is_system` + `editable` describe the read-only-ness of admin rows a
 * customer can browse but not write.
 */
final class DeliveryServerResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var DeliveryServer $server */
        $server = $this->resource;

        return [
            'uid' => $server->uid,
            'type' => $server->type,
            'name' => $server->name,
            'hostname' => $server->hostname,
            'port' => $server->port === null ? null : (int) $server->port,
            'protocol' => $server->protocol?->value,
            'username' => $server->username,
            'region' => $server->region,
            'from_email' => $server->from_email,
            'from_name' => $server->from_name,
            'reply_to_email' => $server->reply_to_email,
            'force_from' => (bool) $server->force_from,
            'force_reply_to' => (bool) $server->force_reply_to,
            'probability' => (int) $server->probability,
            'hourly_quota' => (int) $server->hourly_quota,
            'daily_quota' => (int) $server->daily_quota,
            'monthly_quota' => (int) $server->monthly_quota,
            'quota_exceeded_action' => $server->quota_exceeded_action?->value,
            'max_connection_messages' => (int) $server->max_connection_messages,
            'connection_timeout' => (int) $server->connection_timeout,
            'keep_alive' => (bool) $server->keep_alive,
            'custom_headers' => $server->custom_headers,
            'dkim_signing_enabled' => (bool) $server->dkim_signing_enabled,
            'dkim_selector' => $server->dkim_selector,
            'status' => $server->status?->value,
            'config' => $server->config,
            'locked' => (bool) $server->locked,
            'is_system' => $server->isSystem(),
            'editable' => ! $server->isSystem() && ! $server->locked,
            // Presence flags only — the secrets themselves never leave the DB.
            'has_password' => $server->password !== null && $server->password !== '',
            'has_api_key' => $server->api_key !== null && $server->api_key !== '',
            'has_dkim_private_key' => $server->dkim_private_key !== null && $server->dkim_private_key !== '',
            'validated_at' => $server->validated_at?->toIso8601String(),
            'last_used_at' => $server->last_used_at?->toIso8601String(),
            'created_at' => $server->created_at?->toIso8601String(),
            'updated_at' => $server->updated_at?->toIso8601String(),
        ];
    }
}

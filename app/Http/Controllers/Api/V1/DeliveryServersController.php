<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeliveryServerStatus;
use App\Http\Requests\Api\V1\StoreDeliveryServerRequest;
use App\Http\Requests\Api\V1\UpdateDeliveryServerRequest;
use App\Http\Resources\Api\V1\DeliveryServerResource;
use App\Models\Customer;
use App\Models\DeliveryServer;
use App\Sending\DriverRegistry;
use App\Services\Sending\DeliveryServerQuota;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/delivery-servers (F-Endpoints-to-impleme-015).
 *
 * Reads use {@see DeliveryServer::scopeBrowsable()} — the tenant's own rows
 * plus the system rows assigned to their customer group (D-53). Writes run the
 * same gates as the panel:
 *
 *   D-47  `servers.delivery.add` permission + `max_delivery_servers` count +
 *         the per-driver type whitelist chain (DeliveryServerQuota);
 *   D-48  secrets are accepted into the encrypted password/api_key/
 *         dkim_private_key columns and never serialised back out;
 *   D-53  system rows (and admin-locked rows) are strictly read-only — update
 *         and delete answer 403, not 404, because the caller CAN see them.
 */
final class DeliveryServersController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = DeliveryServer::query()->browsable();
        ApiQuery::applyFilters($query, $request, ['type', 'status', 'name', 'hostname']);
        ApiQuery::applySort($query, $request, ['name', 'type', 'status', 'created_at', 'updated_at'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            DeliveryServerResource::collection($paginator->items())->resolve($request),
        );
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        return ApiEnvelope::data((new DeliveryServerResource($this->findServer($uid)))->resolve($request));
    }

    public function store(
        StoreDeliveryServerRequest $request,
        DeliveryServerQuota $quota,
        DriverRegistry $registry,
    ): JsonResponse {
        $customer = app(CurrentCustomer::class)->get();

        if (! $customer instanceof Customer) {
            return ApiEnvelope::error('forbidden', __('api.errors.forbidden'), 403);
        }

        $data = $request->validated();
        $type = (string) $data['type'];

        if (! $registry->has($type)) {
            return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                'type' => [__('api.errors.server_type_unknown')],
            ]);
        }

        // D-47 — permission + count quota, then the per-type whitelist chain.
        if (! $quota->canCreate($customer)) {
            return ApiEnvelope::error('quota_exceeded', __('api.errors.quota_exceeded'), 403);
        }

        if (! $quota->typeAllowed($customer, $type)) {
            return ApiEnvelope::error('forbidden', __('api.errors.server_type_not_allowed'), 403);
        }

        $server = new DeliveryServer;
        $server->customer_id = $customer->id;
        $server->type = $type;
        $server->status = DeliveryServerStatus::Inactive;
        $this->fill($server, $data);
        $server->save();

        return ApiEnvelope::data(
            (new DeliveryServerResource($server->refresh()))->resolve($request),
            status: 201,
        );
    }

    public function update(UpdateDeliveryServerRequest $request, string $uid): JsonResponse
    {
        $server = $this->findServer($uid);

        if (($writable = $this->assertWritable($server)) !== null) {
            return $writable;
        }

        $this->fill($server, $request->validated());
        $server->save();

        return ApiEnvelope::data((new DeliveryServerResource($server->refresh()))->resolve($request));
    }

    public function destroy(string $uid): JsonResponse
    {
        $server = $this->findServer($uid);

        if (($writable = $this->assertWritable($server)) !== null) {
            return $writable;
        }

        $server->delete(); // Soft delete — same as the panel.

        return ApiEnvelope::data(['deleted' => true]);
    }

    /**
     * Own rows + group-assigned system rows. A row belonging to another tenant
     * simply does not exist for this key (404, standard envelope).
     */
    private function findServer(string $uid): DeliveryServer
    {
        /** @var DeliveryServer|null $server */
        $server = DeliveryServer::query()->browsable()->where('uid', $uid)->first();

        return $server ?? $this->notFound();
    }

    /** D-53 — system rows and admin-locked rows are read-only for customers. */
    private function assertWritable(DeliveryServer $server): ?JsonResponse
    {
        $customer = app(CurrentCustomer::class)->get();

        if ($customer instanceof Customer && $server->isEditableByCustomer($customer)) {
            return null;
        }

        return ApiEnvelope::error('forbidden', __('api.errors.server_read_only'), 403);
    }

    /**
     * Columns that accept an explicit `null` write. Everything else is a
     * NOT NULL column with a schema default (probability, the quota windows,
     * status, …) or an encrypted secret (D-48) that an explicit null must not
     * wipe — a null for those is treated as "leave alone".
     *
     * @var list<string>
     */
    private const NULLABLE = [
        'hostname', 'port', 'username', 'region',
        'from_email', 'from_name', 'reply_to_email',
        'custom_headers', 'dkim_selector', 'config',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(DeliveryServer $server, array $data): void
    {
        unset($data['type']); // Immutable after creation (panel parity).

        foreach ($data as $attribute => $value) {
            if ($value === null && ! in_array($attribute, self::NULLABLE, true)) {
                continue;
            }

            $server->{$attribute} = $value;
        }
    }
}

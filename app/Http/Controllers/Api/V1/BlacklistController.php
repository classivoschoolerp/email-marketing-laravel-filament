<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreBlacklistEntryRequest;
use App\Http\Resources\Api\V1\BlacklistEntryResource;
use App\Models\GlobalBlacklistEmail;
use App\Services\Settings\SettingsReader;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/blacklist (F-Endpoints-to-impleme-018) with WP-16 isolation rules
 * (D-74): reads mirror the customer panel (shared mode → every row, isolated
 * mode → the customer's own rows); writes create rows owned by the customer;
 * deletes touch the customer's OWN rows only, in both modes.
 */
final class BlacklistController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();

        $query = GlobalBlacklistEmail::query();

        if (! SettingsReader::blacklist()->sharedAcrossCustomers()) {
            $query->where('customer_id', $customerId);
        }

        ApiQuery::applyFilters($query, $request, ['email', 'source', 'is_domain']);
        ApiQuery::applySort($query, $request, ['email', 'created_at'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            BlacklistEntryResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreBlacklistEntryRequest $request): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validated();
        $email = strtolower(ltrim(trim((string) $data['email']), '@'));

        $existing = GlobalBlacklistEmail::query()->where('email', $email)->first();

        if ($existing !== null) {
            // The email column is unique install-wide. Only expose row details
            // the caller may see (shared mode, or own/install-wide rows in
            // isolated mode) — otherwise acknowledge without leaking metadata.
            $visible = SettingsReader::blacklist()->sharedAcrossCustomers()
                || $existing->customer_id === null
                || $existing->customer_id === $customerId;

            return $visible
                ? ApiEnvelope::data((new BlacklistEntryResource($existing))->resolve($request))
                : ApiEnvelope::data(['email' => $email, 'listed' => true]);
        }

        $entry = GlobalBlacklistEmail::query()->create([
            'email' => $email,
            'reason' => $data['reason'] ?? null,
            'source' => GlobalBlacklistEmail::SOURCE_MANUAL,
            'customer_id' => $customerId,
            'is_domain' => (bool) ($data['is_domain'] ?? false),
        ]);

        return ApiEnvelope::data((new BlacklistEntryResource($entry))->resolve($request), status: 201);
    }

    public function destroy(Request $request, string $email): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $email = strtolower(ltrim(trim(rawurldecode($email)), '@'));

        $entry = GlobalBlacklistEmail::query()
            ->where('email', $email)
            ->where('customer_id', $customerId) // Own rows only — D-74.
            ->first();

        if ($entry === null) {
            $this->notFound();
        }

        $entry->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }
}

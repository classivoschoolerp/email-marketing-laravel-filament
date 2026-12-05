<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\Zone;
use App\Support\Api\ApiEnvelope;
use App\Support\Geo\Countries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/countries + /api/v1/zones (F-Endpoints-to-impleme-023).
 *
 * Countries come from App\Support\Geo\Countries, which since WP-24 reads the
 * §3.23 countries table and falls back to its static ISO 3166-1 list.
 *
 * WP-24 SURGICAL EDIT: /zones now reads the `zones` table (§3.23 F-3.23-005)
 * instead of returning the honest empty collection WP-19 shipped. The
 * response SHAPE is unchanged — an install that has not imported the dataset
 * still gets `data: []` plus the "unavailable" note, so no client breaks.
 */
final class CountriesController extends ApiController
{
    public function countries(Request $request): JsonResponse
    {
        $countries = [];

        foreach (Countries::all() as $code => $name) {
            $countries[] = ['code' => $code, 'name' => $name];
        }

        return ApiEnvelope::data($countries, ['total' => count($countries)]);
    }

    public function zones(Request $request): JsonResponse
    {
        $country = strtoupper(trim((string) $request->query('country', '')));

        if ($country !== '' && ! array_key_exists($country, Countries::all())) {
            $this->notFound();
        }

        $zones = Zone::query()
            ->where('zones.active', true)
            ->join('countries', 'countries.id', '=', 'zones.country_id')
            ->when($country !== '', fn ($query) => $query->where('countries.code', $country))
            ->orderBy('countries.code')
            ->orderBy('zones.name')
            ->get(['zones.code as code', 'zones.name as name', 'zones.type as type', 'countries.code as country'])
            ->map(static fn (Zone $zone): array => [
                'country' => $zone->getAttribute('country'),
                'code' => $zone->getAttribute('code'),
                'name' => $zone->getAttribute('name'),
                'type' => $zone->getAttribute('type'),
            ])
            ->all();

        $meta = [
            'total' => count($zones),
            'country' => $country === '' ? null : $country,
        ];

        if ($zones === []) {
            // Dataset not imported (`php artisan emp:geo-import`) — say so.
            $meta['note'] = __('api.errors.zones_unavailable');
        }

        return ApiEnvelope::data($zones, $meta);
    }
}

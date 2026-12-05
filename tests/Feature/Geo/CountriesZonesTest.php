<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\CountryResource;
use App\Filament\Admin\Resources\ZoneResource;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Zone;
use App\Services\Geo\GeoDataImporter;
use App\Support\Geo\Countries;
use App\Support\Geo\Zones;
use Livewire\Livewire;
use Tests\Support\AdminTestHelpers;
use Tests\Support\ApiTestHelpers;

// §3.23 F-3.23-004/005 — countries + zones tables, admin CRUD, import, the
// Countries static-list fallback and the /api/v1/zones endpoint.

/* ================================================================ *
 *  Import (built-in datasets + CSV/JSON)
 * ================================================================ */

it('imports the built-in ISO datasets idempotently', function (): void {
    $importer = app(GeoDataImporter::class);

    $countries = $importer->importBuiltInCountries();
    $zones = $importer->importBuiltInZones();

    expect($countries)->toBeGreaterThan(150)
        ->and(Country::query()->count())->toBe($countries)
        ->and(Country::query()->where('code', 'US')->value('name'))->toBe('United States')
        ->and($zones)->toBe(collect(Zones::seed())->flatten(1)->count());

    // The authored subdivisions the spec asks for.
    foreach (['US' => 'CA', 'CA' => 'QC', 'AU' => 'NSW', 'IN' => 'MH'] as $country => $code) {
        $countryId = Country::query()->where('code', $country)->value('id');

        expect(Zone::query()->where('country_id', $countryId)->where('code', $code)->exists())->toBeTrue();
    }

    // Re-running updates in place — never duplicates.
    $importer->importBuiltInCountries();
    $importer->importBuiltInZones();

    expect(Country::query()->count())->toBe($countries)
        ->and(Zone::query()->count())->toBe($zones);
});

it('imports countries and zones from CSV and JSON uploads', function (): void {
    $importer = app(GeoDataImporter::class);

    $csv = "code,name,code3,phone_prefix\nMA,Morocco,MAR,+212\nzz,Zedland,ZZZ,+999\n";
    $rows = $importer->parse($csv, GeoDataImporter::FORMAT_CSV);

    expect($importer->importCountries($rows))->toBe(2)
        ->and(Country::query()->where('code', 'MA')->value('code3'))->toBe('MAR')
        ->and(Country::query()->where('code', 'ZZ')->value('name'))->toBe('Zedland');

    $json = json_encode([
        ['country_code' => 'MA', 'code' => '01', 'name' => 'Tanger-Tétouan-Al Hoceïma', 'type' => 'region'],
        ['country_code' => 'XX', 'code' => '99', 'name' => 'Orphan zone'],  // no parent → skipped
        ['country_code' => 'MA', 'code' => '', 'name' => 'No code'],        // invalid → skipped
    ]);

    $zoneRows = $importer->parse((string) $json, GeoDataImporter::FORMAT_JSON);

    expect($importer->importZones($zoneRows))->toBe(1)
        ->and(Zone::query()->where('code', '01')->value('name'))->toBe('Tanger-Tétouan-Al Hoceïma')
        ->and(Zone::query()->where('code', '99')->exists())->toBeFalse();

    expect(fn () => $importer->parse('{not json', GeoDataImporter::FORMAT_JSON))
        ->toThrow(InvalidArgumentException::class);

    expect($importer->formatFor('countries.JSON'))->toBe(GeoDataImporter::FORMAT_JSON)
        ->and($importer->formatFor('countries.csv'))->toBe(GeoDataImporter::FORMAT_CSV);
});

it('runs the emp:geo-import command', function (): void {
    $this->artisan('emp:geo-import')->assertSuccessful();

    expect(Country::query()->count())->toBeGreaterThan(150)
        ->and(Zone::query()->count())->toBeGreaterThan(90);
});

/* ================================================================ *
 *  Countries support class: table-backed with the static fallback
 * ================================================================ */

it('keeps Countries::all() working before and after the table is populated', function (): void {
    // Table empty → the WP-02 static list still answers (surgical-edit contract).
    expect(Country::query()->count())->toBe(0)
        ->and(Countries::all())->toBe(Countries::fallback())
        ->and(Countries::all()['DE'])->toBe('Germany')
        ->and(Countries::codes())->toContain('MA');

    app(GeoDataImporter::class)->importBuiltInCountries();

    expect(Countries::all()['DE'])->toBe('Germany')
        ->and(count(Countries::all()))->toBe(Country::query()->count());

    // Operator edits and deactivations flow through immediately.
    Country::query()->where('code', 'DE')->update(['name' => 'Deutschland']);
    Country::query()->where('code', 'FR')->update(['active' => false]);

    expect(Countries::all()['DE'])->toBe('Deutschland')
        ->and(Countries::all())->not->toHaveKey('FR');
});

/* ================================================================ *
 *  Admin CRUD (F-3.23-004/005) + admin-guard denials
 * ================================================================ */

it('manages countries and zones from the admin panel', function (): void {
    AdminTestHelpers::actingAdmin(['location.manage']);

    $this->get(CountryResource::getUrl('index', panel: 'admin'))->assertOk();
    $this->get(ZoneResource::getUrl('index', panel: 'admin'))->assertOk();

    Livewire::test(CountryResource\Pages\CreateCountry::class)
        ->fillForm(['code' => 'ma', 'name' => 'Morocco', 'code3' => 'mar', 'phone_prefix' => '+212', 'active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $country = Country::query()->firstOrFail();

    expect($country->code)->toBe('MA')        // upper-cased on save
        ->and($country->code3)->toBe('MAR');

    Livewire::test(ZoneResource\Pages\CreateZone::class)
        ->fillForm(['country_id' => $country->id, 'code' => 'cas', 'name' => 'Casablanca-Settat', 'type' => 'region'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Zone::query()->first()->code)->toBe('CAS');

    Livewire::test(CountryResource\Pages\ListCountries::class)
        ->assertCanSeeTableRecords([$country])
        ->callAction('importBuiltIn');

    expect(Country::query()->count())->toBeGreaterThan(150);

    Livewire::test(ZoneResource\Pages\ListZones::class)->callAction('importBuiltIn');

    expect(Zone::query()->count())->toBeGreaterThan(90);
});

it('denies the countries and zones managers without location.manage', function (): void {
    AdminTestHelpers::actingAdmin(); // no permission

    $this->get(CountryResource::getUrl('index', panel: 'admin'))->assertForbidden();
    $this->get(ZoneResource::getUrl('index', panel: 'admin'))->assertForbidden();
});

it('denies the countries and zones managers to customer-guard users', function (): void {
    $this->actingAs(Customer::factory()->create(), 'customer');

    $this->get(CountryResource::getUrl('index', panel: 'admin'))->assertRedirect();
    $this->get(ZoneResource::getUrl('index', panel: 'admin'))->assertRedirect();
});

/* ================================================================ *
 *  /api/v1/zones now reads the table (WP-19 stub closed)
 * ================================================================ */

it('serves zones from the table through the API', function (): void {
    $ctx = ApiTestHelpers::key();

    // Before the import the WP-19 contract is preserved exactly.
    $this->getJson('/api/v1/zones?country=US', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0)
        ->assertJsonStructure(['meta' => ['note']]);

    app(GeoDataImporter::class)->importBuiltInCountries();
    app(GeoDataImporter::class)->importBuiltInZones();

    $response = $this->getJson('/api/v1/zones?country=US', $ctx['headers'])->assertOk();

    // 50 states + DC + 6 outlying areas.
    expect($response->json('meta.total'))->toBe(57)
        ->and($response->json('meta.country'))->toBe('US')
        ->and(collect($response->json('data'))->firstWhere('code', 'CA'))
        ->toBe(['country' => 'US', 'code' => 'CA', 'name' => 'California', 'type' => 'state']);

    // Unknown country still 404s.
    $this->getJson('/api/v1/zones?country=XX', $ctx['headers'])->assertStatus(404);

    // No filter returns every zone.
    $all = $this->getJson('/api/v1/zones', $ctx['headers'])->assertOk();

    expect($all->json('meta.total'))->toBe(Zone::query()->count())
        ->and($all->json('meta.country'))->toBeNull();
});

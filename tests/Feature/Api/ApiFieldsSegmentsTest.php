<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — /api/v1/lists/{uid}/fields (types per ListFieldType) and
 * /segments (conditions per the SegmentQueryBuilder vocabulary)
 * (F-Endpoints-to-impleme-008/009).
 */

use App\Models\EmailList;
use App\Models\ListField;
use App\Models\ListSegment;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_fs_list(array $ctx): EmailList
{
    return EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
}

it('round-trips custom field CRUD including options (F-Endpoints-to-impleme-008)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_fs_list($ctx);

    $created = $this->postJson("/api/v1/lists/{$list->uid}/fields", [
        'label' => 'Colour',
        'tag' => 'colour',
        'type' => 'dropdown',
        'options' => [
            ['label' => 'Red', 'value' => 'red'],
            ['label' => 'Blue', 'value' => 'blue'],
        ],
    ], $ctx['headers'])->assertCreated();

    $id = $created->json('data.id');
    expect($created->json('data.tag'))->toBe('COLOUR')
        ->and($created->json('data.options'))->toHaveCount(2);

    $this->getJson("/api/v1/lists/{$list->uid}/fields", $ctx['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->putJson("/api/v1/lists/{$list->uid}/fields/{$id}", [
        'label' => 'Color',
        'options' => [['label' => 'Green', 'value' => 'green']],
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.label', 'Color')
        ->assertJsonCount(1, 'data.options');

    $this->deleteJson("/api/v1/lists/{$list->uid}/fields/{$id}", [], $ctx['headers'])
        ->assertOk();

    expect(ListField::withoutTenancy()->whereKey($id)->exists())->toBeFalse();
});

it('rejects invalid types, reserved tags, duplicate tags and optionless dropdowns (F-Endpoints-to-impleme-008)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_fs_list($ctx);

    $this->postJson("/api/v1/lists/{$list->uid}/fields", [
        'label' => 'X', 'tag' => 'XX', 'type' => 'hologram',
    ], $ctx['headers'])->assertStatus(422);

    $this->postJson("/api/v1/lists/{$list->uid}/fields", [
        'label' => 'X', 'tag' => 'EMAIL', 'type' => 'text',
    ], $ctx['headers'])->assertStatus(422);

    $this->postJson("/api/v1/lists/{$list->uid}/fields", [
        'label' => 'X', 'tag' => 'PICKY', 'type' => 'dropdown',
    ], $ctx['headers'])->assertStatus(422);

    ListField::factory()->create(['list_id' => $list->id, 'tag' => 'TAKEN']);

    $this->postJson("/api/v1/lists/{$list->uid}/fields", [
        'label' => 'X', 'tag' => 'taken', 'type' => 'text',
    ], $ctx['headers'])->assertStatus(422);
});

it('round-trips segment CRUD with vocabulary-checked conditions (F-Endpoints-to-impleme-009)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_fs_list($ctx);

    $field = ListField::factory()->create(['list_id' => $list->id, 'tag' => 'AGE', 'type' => 'number']);

    $created = $this->postJson("/api/v1/lists/{$list->uid}/segments", [
        'name' => 'Adults on gmail',
        'match_type' => 'all',
        'conditions' => [
            ['type' => 'field', 'field_key' => 'email', 'operator' => 'contains', 'value' => '@gmail.'],
            ['type' => 'field', 'list_field_id' => $field->id, 'operator' => 'greater_than', 'value' => '17'],
        ],
    ], $ctx['headers'])->assertCreated();

    $uid = $created->json('data.uid');
    expect($created->json('data.conditions'))->toHaveCount(2);

    $this->putJson("/api/v1/lists/{$list->uid}/segments/{$uid}", [
        'name' => 'Renamed',
        'conditions' => [
            ['type' => 'status', 'operator' => 'is', 'value' => 'confirmed'],
        ],
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonCount(1, 'data.conditions');

    $this->deleteJson("/api/v1/lists/{$list->uid}/segments/{$uid}", [], $ctx['headers'])->assertOk();

    expect(ListSegment::withoutTenancy()->where('uid', $uid)->exists())->toBeFalse();
});

it('rejects operators outside the condition type\'s family and missing between values (F-Endpoints-to-impleme-009)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_fs_list($ctx);

    // date condition with a field operator
    $this->postJson("/api/v1/lists/{$list->uid}/segments", [
        'name' => 'Bad', 'match_type' => 'all',
        'conditions' => [['type' => 'date', 'field_key' => 'subscribed', 'operator' => 'contains', 'value' => 'x']],
    ], $ctx['headers'])->assertStatus(422);

    // between without value2
    $this->postJson("/api/v1/lists/{$list->uid}/segments", [
        'name' => 'Bad', 'match_type' => 'all',
        'conditions' => [['type' => 'date', 'field_key' => 'subscribed', 'operator' => 'between', 'value' => '2026-01-01']],
    ], $ctx['headers'])->assertStatus(422);

    // unknown operator entirely
    $this->postJson("/api/v1/lists/{$list->uid}/segments", [
        'name' => 'Bad', 'match_type' => 'all',
        'conditions' => [['type' => 'field', 'field_key' => 'email', 'operator' => 'sounds_like', 'value' => 'x']],
    ], $ctx['headers'])->assertStatus(422);

    // list_field_id belonging to another list
    $foreignField = ListField::factory()->create([
        'list_id' => EmailList::factory()->create(['customer_id' => $ctx['customer']->id])->id,
    ]);

    $this->postJson("/api/v1/lists/{$list->uid}/segments", [
        'name' => 'Bad', 'match_type' => 'all',
        'conditions' => [['type' => 'field', 'list_field_id' => $foreignField->id, 'operator' => 'is', 'value' => 'x']],
    ], $ctx['headers'])->assertStatus(422);
});

it('fences fields and segments to the key\'s tenant (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreignList = EmailList::factory()->create(['customer_id' => $other['customer']->id]);
    $foreignField = ListField::factory()->create(['list_id' => $foreignList->id]);
    $foreignSegment = ListSegment::factory()->create(['list_id' => $foreignList->id]);

    $this->getJson("/api/v1/lists/{$foreignList->uid}/fields", $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/lists/{$foreignList->uid}/fields/{$foreignField->id}", [], $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/lists/{$foreignList->uid}/segments/{$foreignSegment->uid}", [], $mine['headers'])->assertStatus(404);

    expect(ListField::withoutTenancy()->whereKey($foreignField->id)->exists())->toBeTrue()
        ->and(ListSegment::withoutTenancy()->whereKey($foreignSegment->id)->exists())->toBeTrue();
});

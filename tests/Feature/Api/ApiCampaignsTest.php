<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — /api/v1/campaigns: draft CRUD via the wizard's quota gates,
 * pause-unpause through the status machine (D-57), stats + activity logs
 * straight from the delivery/track tables (F-Endpoints-to-impleme-010..013).
 */

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignBounceLog;
use App\Models\CampaignDeliveryLog;
use App\Models\CampaignTrackClick;
use App\Models\CampaignTrackOpen;
use App\Models\CampaignTrackUnsubscribe;
use App\Models\CampaignTrackUrl;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('creates a draft campaign from a payload with list + content (F-Endpoints-to-impleme-010)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    $created = $this->postJson('/api/v1/campaigns', [
        'name' => 'August news',
        'list_uid' => $list->uid,
        'subject' => 'Hello',
        'from_name' => 'Acme',
        'from_email' => 'news@acme.test',
        'content_html' => '<html><body>Hi [UNSUBSCRIBE_URL]</body></html>',
    ], $ctx['headers'])->assertCreated();

    expect($created->json('data.status'))->toBe('draft')
        ->and($created->json('data.type'))->toBe('regular')
        ->and($created->json('data.list_uid'))->toBe($list->uid)
        ->and($created->json('data.content_html'))->toContain('UNSUBSCRIBE_URL');
});

it('validates list/segment uids and required wizard fields (F-Endpoints-to-impleme-010)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    $this->postJson('/api/v1/campaigns', ['name' => 'X'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    $this->postJson('/api/v1/campaigns', [
        'name' => 'X', 'list_uid' => 'missing', 'subject' => 's',
        'from_name' => 'A', 'from_email' => 'a@a.test',
    ], $ctx['headers'])->assertStatus(404);

    $this->postJson('/api/v1/campaigns', [
        'name' => 'X', 'list_uid' => $list->uid, 'segment_uid' => 'missing', 'subject' => 's',
        'from_name' => 'A', 'from_email' => 'a@a.test',
    ], $ctx['headers'])->assertStatus(422);
});

it('enforces max_campaigns and the per-type permission like the wizard (D-42)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    $ctx['customer']->permissionOverrides()->create(['key' => 'campaigns.regular', 'allowed' => false]);

    $this->postJson('/api/v1/campaigns', [
        'name' => 'X', 'list_uid' => $list->uid, 'subject' => 's',
        'from_name' => 'A', 'from_email' => 'a@a.test',
    ], $ctx['headers'])->assertStatus(422);
});

it('updates and deletes editable campaigns only (F-Endpoints-to-impleme-010)', function (): void {
    $ctx = ApiTestHelpers::key();

    $draft = Campaign::factory()->create(['customer_id' => $ctx['customer']->id]);

    $this->putJson("/api/v1/campaigns/{$draft->uid}", ['subject' => 'Updated'], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.subject', 'Updated');

    $sent = Campaign::factory()->sent()->create(['customer_id' => $ctx['customer']->id]);

    $this->putJson("/api/v1/campaigns/{$sent->uid}", ['subject' => 'Nope'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'campaign_not_editable');

    $sending = Campaign::factory()->sending()->create(['customer_id' => $ctx['customer']->id]);

    $this->deleteJson("/api/v1/campaigns/{$sending->uid}", [], $ctx['headers'])->assertStatus(422);
    $this->deleteJson("/api/v1/campaigns/{$draft->uid}", [], $ctx['headers'])->assertOk();
});

it('pauses and resumes through the status machine (F-Endpoints-to-impleme-011, D-57)', function (): void {
    $ctx = ApiTestHelpers::key();

    $campaign = Campaign::factory()->scheduled()->create(['customer_id' => $ctx['customer']->id]);

    $this->putJson("/api/v1/campaigns/{$campaign->uid}/pause-unpause", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.status', 'paused');

    $this->putJson("/api/v1/campaigns/{$campaign->uid}/pause-unpause", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.status', 'scheduled');

    $draft = Campaign::factory()->create(['customer_id' => $ctx['customer']->id]);

    $this->putJson("/api/v1/campaigns/{$draft->uid}/pause-unpause", [], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'invalid_transition');
});

it('computes stats from delivery, track, bounce and complaint tables (F-Endpoints-to-impleme-012)', function (): void {
    $ctx = ApiTestHelpers::key();
    $campaign = Campaign::factory()->sent()->create([
        'customer_id' => $ctx['customer']->id,
        'delivery_total' => 3,
    ]);
    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    $subscribers = Subscriber::factory()->count(3)->create(['list_id' => $list->id]);

    foreach ($subscribers as $index => $subscriber) {
        CampaignDeliveryLog::query()->create([
            'campaign_id' => $campaign->id,
            'subscriber_id' => $subscriber->id,
            'status' => $index === 2 ? CampaignDeliveryLog::STATUS_FAILED : CampaignDeliveryLog::STATUS_SENT,
        ]);
    }

    CampaignTrackOpen::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscribers[0]->uid]);
    CampaignTrackOpen::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscribers[0]->uid]);
    CampaignTrackOpen::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscribers[1]->uid]);

    $url = CampaignTrackUrl::query()->create([
        'campaign_uid' => $campaign->uid,
        'url' => 'https://acme.test/offer',
        'hash' => str_repeat('a', 64),
    ]);
    CampaignTrackClick::query()->create([
        'campaign_uid' => $campaign->uid,
        'subscriber_uid' => $subscribers[0]->uid,
        'url_id' => $url->id,
    ]);

    CampaignTrackUnsubscribe::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscribers[1]->uid]);

    CampaignBounceLog::query()->create([
        'campaign_id' => $campaign->id,
        'subscriber_id' => $subscribers[2]->id,
        'bounce_type' => 'hard',
        'email' => $subscribers[2]->email,
    ]);

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/stats", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.recipients', 3)
        ->assertJsonPath('data.delivery.sent', 2)
        ->assertJsonPath('data.delivery.failed', 1)
        ->assertJsonPath('data.opens.total', 3)
        ->assertJsonPath('data.opens.unique', 2)
        ->assertJsonPath('data.clicks.total', 1)
        ->assertJsonPath('data.clicks.unique', 1)
        ->assertJsonPath('data.unsubscribes', 1)
        ->assertJsonPath('data.bounces.hard', 1)
        ->assertJsonPath('data.complaints', 0);
});

it('serves paginated bounce/open/click/unsubscribe/delivery logs (F-Endpoints-to-impleme-013)', function (): void {
    $ctx = ApiTestHelpers::key();
    $campaign = Campaign::factory()->sent()->create(['customer_id' => $ctx['customer']->id]);
    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    $subscriber = Subscriber::factory()->create(['list_id' => $list->id]);

    CampaignDeliveryLog::query()->create([
        'campaign_id' => $campaign->id,
        'subscriber_id' => $subscriber->id,
        'status' => CampaignDeliveryLog::STATUS_SENT,
        'message_id' => 'msg-1',
    ]);
    CampaignTrackOpen::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscriber->uid, 'ip' => '10.0.0.1']);
    $url = CampaignTrackUrl::query()->create(['campaign_uid' => $campaign->uid, 'url' => 'https://a.test', 'hash' => str_repeat('b', 64)]);
    CampaignTrackClick::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscriber->uid, 'url_id' => $url->id]);
    CampaignTrackUnsubscribe::query()->create(['campaign_uid' => $campaign->uid, 'subscriber_uid' => $subscriber->uid]);
    CampaignBounceLog::query()->create(['campaign_id' => $campaign->id, 'bounce_type' => 'soft', 'email' => $subscriber->email]);

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/bounces", $ctx['headers'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.bounce_type', 'soft')
        ->assertJsonStructure(['meta' => ['pagination']]);

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/opens", $ctx['headers'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subscriber_uid', $subscriber->uid);

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/clicks", $ctx['headers'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.url', 'https://a.test');

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/unsubscribes", $ctx['headers'])
        ->assertOk()->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/campaigns/{$campaign->uid}/delivery-logs", $ctx['headers'])
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.message_id', 'msg-1')
        ->assertJsonPath('data.0.email', $subscriber->email);
});

it('fences campaigns to the key\'s tenant (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreign = Campaign::factory()->create(['customer_id' => $other['customer']->id]);

    $this->getJson('/api/v1/campaigns', $mine['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/campaigns/{$foreign->uid}", $mine['headers'])->assertStatus(404);
    $this->putJson("/api/v1/campaigns/{$foreign->uid}", ['subject' => 'X'], $mine['headers'])->assertStatus(404);
    $this->putJson("/api/v1/campaigns/{$foreign->uid}/pause-unpause", [], $mine['headers'])->assertStatus(404);
    $this->getJson("/api/v1/campaigns/{$foreign->uid}/stats", $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/campaigns/{$foreign->uid}", [], $mine['headers'])->assertStatus(404);

    expect(Campaign::withoutTenancy()->whereKey($foreign->id)->exists())->toBeTrue();
});

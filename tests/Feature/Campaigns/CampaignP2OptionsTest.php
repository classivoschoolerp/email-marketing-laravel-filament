<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Filament\Customer\Resources\CampaignResource\Pages\EditCampaign;
use App\Filament\Customer\Resources\CampaignResource\Pages\ListCampaigns;
use App\Jobs\Campaigns\DeliverCampaignWebhookJob;
use App\Jobs\Sending\FinishCampaignSendJob;
use App\Jobs\Sending\StartCampaignSendJob;
use App\Models\Campaign;
use App\Models\CampaignDeliveryLog;
use App\Models\CampaignFilter;
use App\Models\CampaignRevision;
use App\Models\CampaignTag;
use App\Models\CampaignTrackOpen;
use App\Models\Customer;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Sending\Pipeline\RecipientLocalTime;
use App\Services\Campaigns\CampaignLifecycle;
use App\Services\Campaigns\CampaignLinkValidator;
use App\Services\Campaigns\CampaignRecipients;
use App\Services\Campaigns\CampaignRevisions;
use App\Services\Campaigns\CampaignTagger;
use App\Services\Campaigns\CampaignWebhookNotifier;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
 * Remaining §2.3.2 / §2.3.3 / §2.3.4 / §2.3.5 / §2.3.9 / §2.3.10 P2 rows.
 */

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);

    $this->list = EmailList::factory()->create(['customer_id' => $this->customer->id]);

    $this->campaign = Campaign::factory()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
        'name' => 'Main campaign',
        'subject' => 'Main subject',
        'content_html' => '<html><body><p>Hi</p><a href="{UNSUBSCRIBE_URL}">bye</a></body></html>',
    ]);

    $this->recipients = app(CampaignRecipients::class);
});

function wp35_sub(int $listId, int $customerId, string $email, array $extra = []): Subscriber
{
    return Subscriber::factory()->create(array_merge([
        'customer_id' => $customerId,
        'list_id' => $listId,
        'email' => $email,
    ], $extra));
}

/* ==================================================================== *
 *  F-2.3.2-004 / F-2.3.10-002 — campaign tags
 * ==================================================================== */

it('creates, reuses and folds campaign tags', function (): void {
    $tagger = app(CampaignTagger::class);

    $tagger->sync($this->campaign, ['Newsletter', 'promo', 'newsletter']);

    expect(CampaignTag::query()->count())->toBe(2)
        ->and($tagger->namesFor($this->campaign->fresh()))->toBe(['Newsletter', 'promo']);

    // A second campaign reuses the same rows — that is what autocomplete needs.
    $second = Campaign::factory()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
    ]);

    $tagger->sync($second, ['Newsletter']);

    expect(CampaignTag::query()->count())->toBe(2)
        ->and(array_keys($tagger->options($this->customer->id)))->toBe(['Newsletter', 'promo']);
});

it('saves tags through the wizard and filters the index by them', function (): void {
    Livewire::test(EditCampaign::class, ['record' => $this->campaign->getRouteKey()])
        ->fillForm(['campaign_tags' => ['Autumn', 'VIP']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(CampaignTagger::class)->namesFor($this->campaign->fresh()))->toBe(['Autumn', 'VIP']);

    $other = Campaign::factory()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
        'name' => 'Untagged campaign',
    ]);

    $tagId = CampaignTag::query()->where('name', 'Autumn')->value('id');

    Livewire::test(ListCampaigns::class)
        ->filterTable('campaign_tag', $tagId)
        ->assertCanSeeTableRecords([$this->campaign])
        ->assertCanNotSeeTableRecords([$other]);
});

it('does not offer another tenant tags', function (): void {
    $other = Customer::factory()->create();

    app(CurrentCustomer::class)->runAs($other, function () use ($other): void {
        $list = EmailList::factory()->create(['customer_id' => $other->id]);
        $campaign = Campaign::factory()->create(['customer_id' => $other->id, 'email_list_id' => $list->id]);
        app(CampaignTagger::class)->sync($campaign, ['Foreign tag']);
    });

    expect(app(CampaignTagger::class)->options($this->customer->id))->toBe([]);
});

/* ==================================================================== *
 *  F-2.3.2-006 — multiple target lists
 * ==================================================================== */

it('targets multiple lists and de-duplicates by email', function (): void {
    $second = EmailList::factory()->create(['customer_id' => $this->customer->id]);

    wp35_sub($this->list->id, $this->customer->id, 'only-primary@x.test');
    wp35_sub($this->list->id, $this->customer->id, 'both@x.test');
    wp35_sub($second->id, $this->customer->id, 'only-second@x.test');
    wp35_sub($second->id, $this->customer->id, 'both@x.test');

    expect($this->recipients->count($this->campaign))->toBe(2);

    $this->campaign->targetLists()->sync([$second->id]);

    // 3 distinct addresses across the two lists, "both@" counted once.
    expect($this->recipients->count($this->campaign->fresh()))->toBe(3);
});

it('saves additional lists from the wizard', function (): void {
    $second = EmailList::factory()->create(['customer_id' => $this->customer->id]);

    Livewire::test(EditCampaign::class, ['record' => $this->campaign->getRouteKey()])
        ->fillForm(['extra_list_ids' => [$second->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->campaign->fresh()->targetListIds())
        ->toBe([$this->list->id, $second->id]);
});

/* ==================================================================== *
 *  F-2.3.4-014 — frequency cap
 * ==================================================================== */

it('skips subscribers emailed inside the frequency cap window', function (): void {
    $recent = wp35_sub($this->list->id, $this->customer->id, 'recent@x.test');
    $old = wp35_sub($this->list->id, $this->customer->id, 'old@x.test');
    wp35_sub($this->list->id, $this->customer->id, 'never@x.test');

    $earlier = Campaign::factory()->sent()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
    ]);

    CampaignDeliveryLog::query()->create([
        'campaign_id' => $earlier->id, 'subscriber_id' => $recent->id,
        'status' => CampaignDeliveryLog::STATUS_SENT, 'retries' => 0,
        'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);

    CampaignDeliveryLog::query()->create([
        'campaign_id' => $earlier->id, 'subscriber_id' => $old->id,
        'status' => CampaignDeliveryLog::STATUS_SENT, 'retries' => 0,
        'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30),
    ]);

    expect($this->recipients->count($this->campaign))->toBe(3);

    $this->campaign->update(['frequency_cap_days' => 7]);
    expect($this->recipients->count($this->campaign->fresh()))->toBe(2);

    $this->campaign->update(['frequency_cap_days' => 60]);
    expect($this->recipients->count($this->campaign->fresh()))->toBe(1);

    // D-23: 0 disables it.
    $this->campaign->update(['frequency_cap_days' => 0]);
    expect($this->recipients->count($this->campaign->fresh()))->toBe(3);
});

it('does not let a skipped or failed delivery suppress the next campaign', function (): void {
    $subscriber = wp35_sub($this->list->id, $this->customer->id, 'skipped@x.test');

    $earlier = Campaign::factory()->sent()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
    ]);

    CampaignDeliveryLog::query()->create([
        'campaign_id' => $earlier->id, 'subscriber_id' => $subscriber->id,
        'status' => CampaignDeliveryLog::STATUS_SKIPPED, 'retries' => 0,
    ]);

    $this->campaign->update(['frequency_cap_days' => 30]);

    expect($this->recipients->count($this->campaign->fresh()))->toBe(1);
});

/* ==================================================================== *
 *  F-2.3.4-010 — send at recipient's local time
 * ==================================================================== */

it('delays each recipient until the campaign clock time in their timezone', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-12 09:00:00', 'UTC'));

    $service = app(RecipientLocalTime::class);

    // 09:00 UTC target. Someone in UTC+2 is already at 11:00 local, so they
    // wait until tomorrow 09:00 local (22 hours).
    expect($service->delayFor(Carbon::now(), '09:00:00', 'UTC'))->toBe(86400)
        ->and($service->delayFor(Carbon::now(), '11:00:00', 'UTC'))->toBe(7200)
        ->and($service->delayFor(Carbon::now(), '09:00:00', 'Europe/Paris'))->toBe(79200)
        // An unknown timezone yields no delay rather than a guess.
        ->and($service->delayFor(Carbon::now(), '09:00:00', 'Not/AZone'))->toBe(0);
});

it('resolves the subscriber timezone from the column and from a TIMEZONE field', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-12 09:00:00', 'UTC'));

    $this->campaign->update([
        'send_at' => Carbon::parse('2026-08-12 12:00:00', 'UTC'),
        'timezone' => 'UTC',
        'send_at_recipient_local_time' => true,
    ]);

    $withColumn = wp35_sub($this->list->id, $this->customer->id, 'tz-column@x.test', ['timezone' => 'Europe/Paris']);
    $withField = wp35_sub($this->list->id, $this->customer->id, 'tz-field@x.test');
    $without = wp35_sub($this->list->id, $this->customer->id, 'tz-none@x.test');

    $field = \App\Models\ListField::factory()->create([
        'customer_id' => $this->customer->id,
        'list_id' => $this->list->id,
        'tag' => RecipientLocalTime::FIELD_TAG,
    ]);

    \App\Models\SubscriberFieldValue::query()->create([
        'customer_id' => $this->customer->id,
        'subscriber_id' => $withField->id,
        'list_field_id' => $field->id,
        'value' => 'Asia/Tokyo',
    ]);

    $delays = app(RecipientLocalTime::class)->delaysFor(
        $this->campaign->fresh(),
        collect([$withColumn, $withField, $without]),
    );

    // Target clock 12:00. Paris is 11:00 local ⇒ 1h. Tokyo is 18:00 local ⇒
    // tomorrow 12:00 ⇒ 18h. No timezone ⇒ absent from the map (no delay).
    expect($delays[$withColumn->id])->toBe(3600)
        ->and($delays[$withField->id])->toBe(64800)
        ->and($delays)->not->toHaveKey($without->id);
});

/* ==================================================================== *
 *  F-2.3.4-022 — per-campaign webhook
 * ==================================================================== */

it('queues a campaign webhook only for subscribed events', function (): void {
    Queue::fake();

    $this->campaign->update([
        'webhook_url' => 'https://hooks.example.test/campaign',
        'webhook_events' => [CampaignWebhookNotifier::EVENT_FINISHED],
        'webhook_secret' => str_repeat('s', 32),
    ]);

    $notifier = app(CampaignWebhookNotifier::class);

    expect($notifier->fire($this->campaign->fresh(), CampaignWebhookNotifier::EVENT_FINISHED))->toBeTrue()
        ->and($notifier->fire($this->campaign->fresh(), CampaignWebhookNotifier::EVENT_PAUSED))->toBeFalse();

    Queue::assertPushed(DeliverCampaignWebhookJob::class, 1);
});

it('does nothing when no webhook url is configured', function (): void {
    Queue::fake();

    expect(app(CampaignWebhookNotifier::class)
        ->fire($this->campaign, CampaignWebhookNotifier::EVENT_FINISHED))->toBeFalse();

    Queue::assertNothingPushed();
});

it('signs the delivered webhook with the campaign secret', function (): void {
    Http::fake(['*' => Http::response('', 200)]);

    $this->campaign->update([
        'webhook_url' => 'https://hooks.example.test/campaign',
        'webhook_events' => [CampaignWebhookNotifier::EVENT_FINISHED],
        'webhook_secret' => 'top-secret',
    ]);

    (new DeliverCampaignWebhookJob($this->campaign->id, CampaignWebhookNotifier::EVENT_FINISHED, ['x' => 1]))
        ->handle(app(\App\Services\Webhooks\WebhookSignature::class));

    Http::assertSent(function ($request): bool {
        $signer = app(\App\Services\Webhooks\WebhookSignature::class);
        $timestamp = (int) $request->header(\App\Services\Webhooks\WebhookSignature::TIMESTAMP_HEADER)[0];

        return $request->url() === 'https://hooks.example.test/campaign'
            && $request->header(\App\Services\Webhooks\WebhookSignature::EVENT_HEADER)[0] === CampaignWebhookNotifier::EVENT_FINISHED
            && $signer->verify(
                $request->body(),
                'top-secret',
                $timestamp,
                $request->header(\App\Services\Webhooks\WebhookSignature::HEADER)[0],
            );
    });
});

it('fires the finished webhook from the send epilogue', function (): void {
    Queue::fake();

    wp35_sub($this->list->id, $this->customer->id, 'one@x.test');

    $this->campaign->forceFill([
        'status' => CampaignStatus::Sending,
        'delivery_total' => 0,
        'webhook_url' => 'https://hooks.example.test/campaign',
        'webhook_events' => [CampaignWebhookNotifier::EVENT_FINISHED],
    ])->save();

    (new FinishCampaignSendJob($this->campaign->id))
        ->handle(app(\App\Services\Campaigns\CampaignStatusMachine::class));

    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Sent);
    Queue::assertPushed(DeliverCampaignWebhookJob::class);
});

/* ==================================================================== *
 *  F-2.3.9-006 archive · F-2.3.1-008 star
 * ==================================================================== */

it('archives and unarchives a campaign and hides it from the default index', function (): void {
    $lifecycle = app(CampaignLifecycle::class);

    $lifecycle->archive($this->campaign);

    expect($this->campaign->fresh()->isArchived())->toBeTrue();

    Livewire::test(ListCampaigns::class)
        ->assertCanNotSeeTableRecords([$this->campaign]);

    Livewire::test(ListCampaigns::class)
        ->set('activeTab', 'archived')
        ->assertCanSeeTableRecords([$this->campaign]);

    $lifecycle->unarchive($this->campaign->fresh());

    expect($this->campaign->fresh()->isArchived())->toBeFalse();
});

it('refuses to archive a campaign that is currently sending', function (): void {
    $this->campaign->forceFill(['status' => CampaignStatus::Sending])->save();

    expect(fn () => app(CampaignLifecycle::class)->archive($this->campaign->fresh()))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('stars and unstars a campaign', function (): void {
    $lifecycle = app(CampaignLifecycle::class);

    expect($lifecycle->toggleStar($this->campaign))->toBeTrue()
        ->and($this->campaign->fresh()->is_starred)->toBeTrue();

    Livewire::test(ListCampaigns::class)
        ->set('activeTab', 'starred')
        ->assertCanSeeTableRecords([$this->campaign]);

    expect($lifecycle->toggleStar($this->campaign->fresh()))->toBeFalse();
});

/* ==================================================================== *
 *  F-2.3.9-004 — resend to non-openers
 * ==================================================================== */

it('creates a follow-up campaign targeting only the non-openers', function (): void {
    $opener = wp35_sub($this->list->id, $this->customer->id, 'opened@x.test');
    wp35_sub($this->list->id, $this->customer->id, 'silent-a@x.test');
    wp35_sub($this->list->id, $this->customer->id, 'silent-b@x.test');

    $this->campaign->forceFill([
        'status' => CampaignStatus::Sent,
        'send_started_at' => now()->subDay(),
        'send_finished_at' => now()->subDay(),
    ])->save();

    CampaignTrackOpen::query()->create([
        'campaign_id' => $this->campaign->id,
        'campaign_uid' => $this->campaign->uid,
        'subscriber_uid' => $opener->uid,
        'created_at' => now()->subHours(12),
    ]);

    $lifecycle = app(CampaignLifecycle::class);

    expect($lifecycle->nonOpenerCount($this->campaign->fresh()))->toBe(2);

    $followUp = $lifecycle->resendToNonOpeners($this->campaign->fresh(), 'Second chance');

    expect($followUp->subject)->toBe('Second chance')
        ->and($followUp->status)->toBe(CampaignStatus::Draft)
        ->and((int) $followUp->resent_from_campaign_id)->toBe($this->campaign->id)
        ->and($followUp->delivery_total)->toBe(0)
        ->and($followUp->filters()->count())->toBe(1)
        ->and($followUp->filters()->first()->type)->toBe(CampaignFilter::TYPE_NOT_OPENED)
        // The follow-up's own audience resolves through the normal choke point.
        ->and($this->recipients->count($followUp))->toBe(2);
});

it('refuses to resend a campaign that has not finished sending', function (): void {
    expect(fn () => app(CampaignLifecycle::class)->resendToNonOpeners($this->campaign, 'x'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

/* ==================================================================== *
 *  F-2.3.3-019 — version history / autosave
 * ==================================================================== */

it('records a content revision on save and restores it', function (): void {
    $revisions = app(CampaignRevisions::class);

    $revisions->record($this->campaign);

    // An identical save writes nothing — history must stay meaningful.
    expect($revisions->record($this->campaign))->toBeNull()
        ->and(CampaignRevision::query()->count())->toBe(1);

    $original = (string) $this->campaign->content_html;

    $this->campaign->forceFill(['content_html' => '<p>rewritten</p>'])->save();
    $revisions->record($this->campaign);

    expect(CampaignRevision::query()->count())->toBe(2);

    $first = $this->campaign->revisions()->orderBy('id')->first();

    $revisions->restore($this->campaign->fresh(), $first);

    expect($this->campaign->fresh()->content_html)->toBe($original)
        // The pre-restore state is itself kept, so a restore is undoable.
        ->and(CampaignRevision::query()->where('origin', CampaignRevision::ORIGIN_RESTORE)->count())->toBe(1);
});

it('prunes the revision history to the configured depth', function (): void {
    config()->set('emp-campaigns.revisions_keep', 3);

    $revisions = app(CampaignRevisions::class);

    for ($i = 0; $i < 6; $i++) {
        $this->campaign->forceFill(['content_html' => '<p>v'.$i.'</p>'])->save();
        $revisions->record($this->campaign);
    }

    expect(CampaignRevision::query()->count())->toBe(3);
});

it('refuses to restore another campaign revision', function (): void {
    $other = Campaign::factory()->create([
        'customer_id' => $this->customer->id,
        'email_list_id' => $this->list->id,
        'content_html' => '<p>other</p>',
    ]);

    $revision = app(CampaignRevisions::class)->record($other);

    expect(fn () => app(CampaignRevisions::class)->restore($this->campaign, $revision))
        ->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
});

/* ==================================================================== *
 *  F-2.3.5-005 — link validator
 * ==================================================================== */

it('classifies every link honestly', function (): void {
    Http::fake([
        'ok.test/*' => Http::response('', 200),
        'redirect.test/*' => Http::response('', 302),
        'gone.test/*' => Http::response('', 404),
        'down.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('dns'),
    ]);

    $this->campaign->forceFill([
        'content_html' => '<a href="https://ok.test/a">ok</a>'
            .'<a href="https://redirect.test/b">redirect</a>'
            .'<a href="https://gone.test/c">gone</a>'
            .'<a href="https://down.test/d">down</a>'
            .'<a href="{UNSUBSCRIBE_URL}">tag</a>'
            .'<a href="mailto:x@y.test">mail</a>',
    ])->save();

    $result = app(CampaignLinkValidator::class)->validate($this->campaign);

    $byUrl = collect($result['links'])->keyBy('url');

    expect($result['total'])->toBe(6)
        ->and($result['ok'])->toBe(2)
        ->and($byUrl['https://ok.test/a']['status'])->toBe(CampaignLinkValidator::STATUS_OK)
        ->and($byUrl['https://redirect.test/b']['status'])->toBe(CampaignLinkValidator::STATUS_OK)
        ->and($byUrl['https://gone.test/c']['status'])->toBe(CampaignLinkValidator::STATUS_BROKEN)
        ->and($byUrl['https://gone.test/c']['code'])->toBe(404)
        ->and($byUrl['https://down.test/d']['status'])->toBe(CampaignLinkValidator::STATUS_UNREACHABLE)
        ->and($byUrl['{UNSUBSCRIBE_URL}']['status'])->toBe(CampaignLinkValidator::STATUS_SKIPPED)
        ->and($byUrl['mailto:x@y.test']['status'])->toBe(CampaignLinkValidator::STATUS_SKIPPED);
});

/* ==================================================================== *
 *  F-2.3.5-004 — spam score with rule breakdown
 * ==================================================================== */

it('reports the spam score and rule breakdown from the configured checker', function (): void {
    app()->bind(\App\Services\SpamCheck\SpamCheckerInterface::class, fn () => new class implements \App\Services\SpamCheck\SpamCheckerInterface
    {
        public string $seen = '';

        public function check(string $rawMessage): \App\Services\SpamCheck\SpamCheckResult
        {
            return new \App\Services\SpamCheck\SpamCheckResult(
                checked: true,
                score: 4.2,
                requiredScore: 5.0,
                isSpam: false,
                rules: [['points' => 2.1, 'rule' => 'FREE_MONEY', 'description' => 'Contains "free money"']],
                blocked: false,
            );
        }
    });

    $result = app(\App\Services\Campaigns\CampaignSpamScore::class)->check($this->campaign);

    expect($result->checked)->toBeTrue()
        ->and($result->score)->toBe(4.2)
        ->and($result->rules[0]['rule'])->toBe('FREE_MONEY');

    // The message handed to the checker is a real RFC 2822 message.
    $raw = app(\App\Services\Campaigns\CampaignSpamScore::class)->rawMessage($this->campaign);

    expect($raw)->toContain('Subject:')
        ->and($raw)->toContain('To:')
        ->and($raw)->toContain('From:');
});

it('says so honestly when no spam checker is configured', function (): void {
    app()->bind(
        \App\Services\SpamCheck\SpamCheckerInterface::class,
        fn () => new \App\Services\SpamCheck\NullChecker,
    );

    $result = app(\App\Services\Campaigns\CampaignSpamScore::class)->check($this->campaign);

    expect($result->score)->toBe(0.0)
        ->and($result->blocked)->toBeFalse();
});

/* ==================================================================== *
 *  A/B + the P2 options survive the send path unchanged for plain sends
 * ==================================================================== */

it('leaves a non-a/b campaign send path untouched', function (): void {
    Bus::fake();

    wp35_sub($this->list->id, $this->customer->id, 'a@x.test');
    wp35_sub($this->list->id, $this->customer->id, 'b@x.test');

    $this->campaign->forceFill(['status' => CampaignStatus::Sending])->save();

    (new StartCampaignSendJob($this->campaign->id))->handle($this->recipients);

    expect($this->campaign->fresh()->ab_phase)->toBeNull()
        ->and($this->campaign->fresh()->delivery_total)->toBe(2);

    Bus::assertBatched(fn ($batch): bool => $batch->jobs->count() === 2
        && $batch->jobs->every(fn ($job): bool => $job->variantId === null));
});

<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\ListFieldType;
use App\Enums\SubscriberStatus;
use App\Models\ListField;
use App\Models\SmsCampaign;
use App\Models\Subscriber;
use App\Services\Lists\FieldValueService;
use App\Services\Segments\SegmentQueryBuilder;
use App\Sms\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;

/**
 * Audience for an SMS campaign (spec §2.10 F-2.10-001), the SMS twin of
 * CampaignRecipients.
 *
 * The audience is confirmed subscribers of the target list, narrowed by the
 * optional segment through the SAME SegmentQueryBuilder the email side uses —
 * segments are channel-agnostic. The extra SMS constraint is a usable phone
 * number, which lives in a list custom field of type `phone`: the campaign
 * names it explicitly, or the list's first phone field is used.
 *
 * A subscriber whose number does not normalise to E.164 is skipped rather
 * than sent to, and the count reflects that — an SMS campaign's "recipients"
 * figure must be the number of messages that will actually be billed.
 */
class SmsRecipients
{
    public function __construct(
        private readonly SegmentQueryBuilder $segments,
        private readonly FieldValueService $fieldValues,
    ) {}

    /** @return Builder<Subscriber>|null */
    public function query(SmsCampaign $campaign): ?Builder
    {
        if ($campaign->list_id === null) {
            return null;
        }

        $segment = $campaign->segment_id !== null ? $campaign->segment : null;

        $query = $segment !== null && (int) $segment->list_id === (int) $campaign->list_id
            ? $this->segments->subscribers($segment)
            : Subscriber::query()->where('list_id', $campaign->list_id);

        return $query->where('status', SubscriberStatus::Confirmed);
    }

    /** The phone field this campaign reads, resolved once per send. */
    public function phoneField(SmsCampaign $campaign): ?ListField
    {
        if ($campaign->phone_field_id !== null) {
            $field = ListField::withoutTenancy()->find($campaign->phone_field_id);

            if ($field !== null && (int) $field->list_id === (int) $campaign->list_id) {
                return $field;
            }
        }

        return ListField::withoutTenancy()
            ->where('list_id', $campaign->list_id)
            ->where('type', ListFieldType::Phone)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    /** Normalised number for a subscriber, or null when unusable. */
    public function numberFor(Subscriber $subscriber, ?ListField $field): ?string
    {
        if ($field === null) {
            return null;
        }

        $raw = $this->fieldValues->raw($subscriber, $field);

        return PhoneNumber::normalize($raw === null ? null : (string) $raw);
    }

    /**
     * Sendable recipients: confirmed, with a valid number, not opted out.
     * Deliberately evaluated in PHP — phone values live in the EAV field
     * table and normalisation is not expressible in portable SQL (D-03).
     *
     * @return int number of sendable recipients
     */
    public function count(SmsCampaign $campaign, SmsOptOutService $optOuts): int
    {
        $query = $this->query($campaign);

        if ($query === null) {
            return 0;
        }

        $field = $this->phoneField($campaign);

        if ($field === null) {
            return 0;
        }

        $count = 0;

        $query->clone()->chunkById(500, function ($subscribers) use ($campaign, $field, $optOuts, &$count): void {
            foreach ($subscribers as $subscriber) {
                $number = $this->numberFor($subscriber, $field);

                if ($number !== null && ! $optOuts->isOptedOut((int) $campaign->customer_id, $number)) {
                    $count++;
                }
            }
        });

        return $count;
    }
}

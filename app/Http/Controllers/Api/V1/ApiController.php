<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/**
 * Base for API v1 controllers. Models are resolved by hand (never implicit
 * binding) so misses render the Part 5 error envelope, and every lookup runs
 * under the tenant scope ApiAuthenticate bound — a key from customer A cannot
 * see customer B's uids.
 */
abstract class ApiController extends Controller
{
    protected function findList(string $uid): EmailList
    {
        $list = EmailList::query()->where('uid', $uid)->first();

        return $list ?? $this->notFound();
    }

    protected function findCampaign(string $uid): Campaign
    {
        $campaign = Campaign::query()->where('uid', $uid)->first();

        return $campaign ?? $this->notFound();
    }

    protected function findAutomation(string $uid): Automation
    {
        /** @var Automation|null $automation */
        $automation = Automation::query()->where('uid', $uid)->first();

        return $automation ?? $this->notFound();
    }

    /**
     * Resolve the subscriber an enrollment / event refers to: by uid, or by
     * email optionally narrowed to one of the tenant's lists. Every lookup runs
     * under the bound tenant scope, so a foreign uid/email is a plain 404.
     */
    protected function findSubscriberByIdentity(?string $subscriberUid, ?string $email, ?string $listUid): Subscriber
    {
        if (is_string($subscriberUid) && $subscriberUid !== '') {
            /** @var Subscriber|null $subscriber */
            $subscriber = Subscriber::query()->where('uid', $subscriberUid)->first();

            return $subscriber ?? $this->notFound();
        }

        $email = mb_strtolower(trim((string) $email));

        if ($email === '') {
            $this->notFound();
        }

        $query = Subscriber::query()->where('email', $email);

        if (is_string($listUid) && $listUid !== '') {
            $query->where('list_id', $this->findList($listUid)->id);
        }

        /** @var Subscriber|null $subscriber */
        $subscriber = $query->orderBy('id')->first();

        return $subscriber ?? $this->notFound();
    }

    protected function notFound(): never
    {
        throw new HttpResponseException(ApiEnvelope::error(
            'not_found',
            __('api.errors.not_found'),
            404,
        ));
    }

    /**
     * Runs a service call that may raise a Laravel ValidationException and
     * re-renders it as the envelope 422 shape.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function guarded(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw new HttpResponseException(ApiEnvelope::error(
                'validation_failed',
                __('api.errors.validation'),
                422,
                $exception->errors(),
            ));
        }
    }
}

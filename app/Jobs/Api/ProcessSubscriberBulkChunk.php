<?php

declare(strict_types=1);

namespace App\Jobs\Api;

use App\Models\EmailList;
use App\Services\Api\ApiSubscriberWriter;
use App\Support\Queue\Queues;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One chunk of a large POST /lists/{uid}/subscribers/bulk payload
 * (F-Endpoints-to-impleme-004). Payloads over emp-api.bulk_sync_threshold are
 * split into chunks of emp-api.bulk_chunk_size and queued on the imports lane;
 * smaller payloads run synchronously in the controller. Each row goes through
 * the same ApiSubscriberWriter as single creates (blacklist guard, real-time
 * gate, duplicate strategy, field validation).
 */
final class ProcessSubscriberBulkChunk implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<array{email: string, status?: string|null, fields?: array<string, mixed>|null}>  $subscribers
     * @param  'update'|'skip'  $onDuplicate
     */
    public function __construct(
        public int $listId,
        public array $subscribers,
        public string $onDuplicate = 'update',
    ) {
        $this->onQueue(Queues::IMPORTS);
    }

    public function handle(ApiSubscriberWriter $writer): void
    {
        /** @var EmailList|null $list */
        $list = EmailList::withoutTenancy()->find($this->listId);

        if ($list === null) {
            return; // List deleted between enqueue and run.
        }

        app(CurrentCustomer::class)->runAs($list->customer, function () use ($writer, $list): void {
            foreach ($this->subscribers as $payload) {
                if (is_array($payload) && isset($payload['email'])) {
                    $writer->write($list, $payload, $this->onDuplicate);
                }
            }
        });
    }
}

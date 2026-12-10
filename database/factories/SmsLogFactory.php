<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\SmsLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsLog>
 */
class SmsLogFactory extends Factory
{
    protected $model = SmsLog::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'to_number' => '+1555'.fake()->numerify('#####'),
            'body' => 'Hello there',
            'status' => SmsLog::STATUS_SENT,
            'source' => SmsLog::SOURCE_TRANSACTIONAL,
            'segments' => 1,
            'encoding' => 'gsm7',
            'credits' => 1,
            'sent_at' => now(),
        ];
    }

    public function queued(): static
    {
        return $this->state(['status' => SmsLog::STATUS_QUEUED, 'sent_at' => null]);
    }
}

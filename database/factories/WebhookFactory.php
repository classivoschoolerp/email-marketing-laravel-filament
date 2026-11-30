<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Webhook;
use App\Services\Webhooks\WebhookEvents;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Webhook>
 */
class WebhookFactory extends Factory
{
    protected $model = Webhook::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'name' => fake()->words(2, true),
            'url' => 'https://hooks.example.test/'.fake()->uuid(),
            'secret' => WebhookEvents::newSecret(),
            'events' => [WebhookEvents::SUBSCRIBER_CREATED],
            'is_active' => true,
        ];
    }

    /** @param  list<string>  $events */
    public function subscribedTo(array $events): static
    {
        return $this->state(['events' => $events]);
    }

    public function disabled(): static
    {
        return $this->state(['is_active' => false]);
    }
}

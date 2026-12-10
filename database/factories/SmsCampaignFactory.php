<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\SmsCampaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsCampaign>
 */
class SmsCampaignFactory extends Factory
{
    protected $model = SmsCampaign::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'name' => fake()->words(3, true),
            'body' => 'Hi {FNAME|there}, our sale starts today.',
            'status' => SmsCampaign::STATUS_DRAFT,
            'shorten_links' => true,
        ];
    }

    public function scheduled(?\DateTimeInterface $at = null, string $timezone = 'UTC'): static
    {
        return $this->state([
            'status' => SmsCampaign::STATUS_SCHEDULED,
            'scheduled_at' => $at ?? now()->addHour(),
            'timezone' => $timezone,
        ]);
    }
}

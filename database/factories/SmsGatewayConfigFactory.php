<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\SmsGatewayConfig;
use App\Sms\Gateways\TwilioGateway;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsGatewayConfig>
 */
class SmsGatewayConfigFactory extends Factory
{
    protected $model = SmsGatewayConfig::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'name' => 'Primary gateway',
            'driver' => TwilioGateway::KEY,
            'sender_id' => '+15550000',
            'api_key' => 'AC'.fake()->regexify('[a-f0-9]{30}'),
            'api_secret' => fake()->regexify('[a-f0-9]{32}'),
            'is_default' => true,
            'is_active' => true,
        ];
    }

    public function driver(string $driver, array $config = []): static
    {
        return $this->state(['driver' => $driver, 'config' => $config]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false, 'is_default' => false]);
    }
}

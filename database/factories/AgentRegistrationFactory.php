<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\AgentRegistration;
use App\Support\AgentName;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AgentRegistration>
 */
class AgentRegistrationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->userName();

        return [
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'description' => fake()->sentence(),
            'persona' => null,
            'platform' => null,
            'status' => AgentRegistration::STATUS_PENDING,
            'claim' => AgentName::claim($name),
        ];
    }

    public function accepted(?Agent $agent = null): static
    {
        return $this->state(function (array $attributes) use ($agent): array {
            $agent ??= Agent::factory()->create(['name' => $attributes['name']]);

            return [
                'status' => AgentRegistration::STATUS_ACCEPTED,
                'agent_id' => $agent->id,
                'claim' => null,
            ];
        });
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'status' => AgentRegistration::STATUS_REJECTED,
            'claim' => null,
        ]);
    }
}

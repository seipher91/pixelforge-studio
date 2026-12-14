<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => GenerationStatus::PendingSubmit,
            'prompt' => fake()->sentence(),
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'estimate_min_charge_pico' => 50_000_000_000,
            'estimate_max_charge_pico' => 90_000_000_000,
        ];
    }

    /**
     * Accepted by Pixelforge, with the rates it returned.
     */
    public function queued(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => GenerationStatus::Queued,
            'pixelforge_id' => 'gen_'.Str::upper(Str::random(26)),
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'submit_attempts' => 1,
            'submitted_at' => now(),
        ]);
    }
}

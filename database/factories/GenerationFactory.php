<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\Quality;
use App\Enums\Size;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(), 'status' => GenerationStatus::Pending,
            'prompt' => 'An original space station', 'size' => Size::Landscape, 'quality' => Quality::High,
            'reference_images' => [], 'estimate_min_nano' => 286225000, 'estimate_max_nano' => 373875000,
            'estimate_min_cents' => 36, 'estimate_max_cents' => 47,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => GenerationStatus::Pending]);
    }

    public function submitting(): static
    {
        return $this->state(['status' => GenerationStatus::Submitting]);
    }

    public function queued(): static
    {
        return $this->state(['status' => GenerationStatus::Queued]);
    }

    public function processing(): static
    {
        return $this->state(['status' => GenerationStatus::Processing]);
    }

    public function succeeded(): static
    {
        return $this->state(['status' => GenerationStatus::Succeeded, 'provider_cost_nano' => 373875000, 'charged_cents' => 47, 'completed_at' => now()]);
    }

    public function failed(): static
    {
        return $this->state(['status' => GenerationStatus::Failed, 'provider_cost_nano' => 0, 'charged_cents' => 0, 'completed_at' => now()]);
    }
}

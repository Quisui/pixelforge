<?php

namespace Database\Factories;

use App\Enums\CreditKind;
use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditEntry> */
class CreditEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'kind' => CreditKind::Topup, 'cents' => 100, 'request_key' => fake()->uuid()];
    }
}

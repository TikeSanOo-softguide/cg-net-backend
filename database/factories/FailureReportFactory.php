<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\FailureReport;
use App\Models\FailureType;
use App\Models\User;
use Database\Factories\Support\MyanmarFake;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FailureReport>
 */
class FailureReportFactory extends Factory
{
    public function definition(): array
    {
        $accountNumber = 'CG' . fake()->unique()->numerify('########');

        return [
            'user_id' => User::factory()->state(['broadband_account_number' => $accountNumber]),
            'broadband_account_number' => $accountNumber,
            'failure_type' => FailureType::query()->inRandomOrder()->value('code') ?? 'no_internet',
            'description' => fake()->paragraph(),
            'contact_name' => MyanmarFake::name(),
            'contact_phone' => MyanmarFake::phone(),
            'ticket_number' =>
                'FLR' .
                now()->format('md') .
                str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'status' => fake()->randomElement(RequestStatus::cases()),
            'admin_id' => 1,
        ];
    }
}

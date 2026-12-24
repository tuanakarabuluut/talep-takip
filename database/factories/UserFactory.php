<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => fn () => Department::firstOrCreate(['name' => 'Satış'])->id,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'role' => Role::Employee,
            'annual_leave_days' => 14,
            'is_active' => true,
            'remember_token' => null,
        ];
    }

    public function manager(): static
    {
        return $this->state(['role' => Role::Manager]);
    }

    public function admin(): static
    {
        return $this->state(['role' => Role::Admin]);
    }
}

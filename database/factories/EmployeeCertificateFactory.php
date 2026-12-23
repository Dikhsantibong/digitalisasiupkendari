<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeCertificate>
 */
class EmployeeCertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'name' => fake()->randomElement(['Ahli K3 Umum', 'Operator Pembangkit Level 2', 'Welder 3G']),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'nip' => fake()->unique()->numerify('19################'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'position' => 'Statistisi Ahli Pertama',
            'grade' => 'III/a',
            'status' => 'pns',
            'phone' => fake()->numerify('08##########'),
            'is_active' => true,
        ];
    }
}

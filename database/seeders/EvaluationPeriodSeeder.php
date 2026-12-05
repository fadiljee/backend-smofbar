<?php

namespace Database\Seeders;

use App\Models\EvaluationPeriod;
use Illuminate\Database\Seeder;

class EvaluationPeriodSeeder extends Seeder
{
    public function run(): void
    {
        EvaluationPeriod::updateOrCreate(
            ['name' => 'Evaluasi Portal SMOFBAR TA 2026', 'year' => 2026],
            [
                'opened_at' => '2026-01-01',
                'closed_at' => '2026-12-31',
            ]
        );
    }
}

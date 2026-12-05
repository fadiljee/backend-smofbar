<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class PortalContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PageSeeder::class,
            LinkSeeder::class,
            ProductionSeeder::class,
            SektoralSeeder::class,
            ZiSeeder::class,
            SlideSeeder::class,
            NewsSeeder::class,
            EvaluationPeriodSeeder::class,
        ]);
    }
}

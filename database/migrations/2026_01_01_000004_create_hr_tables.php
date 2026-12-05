<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discipline_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('period');
            $t->enum('type', ['terlambat', 'tidak_hadir', 'pulang_cepat', 'lainnya']);
            $t->unsignedSmallInteger('minutes')->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'period']);
        });

        Schema::create('best_employee_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->year('year');
            $t->unsignedTinyInteger('quarter');
            $t->decimal('score', 5, 2)->nullable();
            $t->unsignedTinyInteger('rank')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'year', 'quarter']);
        });

        Schema::create('ppnpn_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $t->year('year');
            $t->unsignedTinyInteger('semester');
            $t->json('scores');
            $t->decimal('final_score', 5, 2)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppnpn_evaluations');
        Schema::dropIfExists('best_employee_awards');
        Schema::dropIfExists('discipline_records');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_surveys', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 180);
            $t->string('period', 80)->nullable();
            $t->string('mode', 20)->default('simple'); // simple | fasih
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('social_survey_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_survey_id')->constrained('social_surveys')->cascadeOnDelete();
            $t->string('row_key', 160)->nullable();
            $t->string('kecamatan', 100);
            $t->string('desa', 120)->nullable();
            $t->string('sls_code', 60)->nullable();
            $t->string('sls_name', 180)->nullable();
            $t->string('nks', 40)->nullable();
            $t->string('ppl_name', 140);
            $t->string('pml_name', 140)->nullable();
            $t->unsignedInteger('target')->default(0);
            $t->unsignedInteger('realisasi')->default(0);
            $t->unsignedInteger('open_count')->default(0);
            $t->unsignedInteger('draft_count')->default(0);
            $t->unsignedInteger('submitted_count')->default(0);
            $t->unsignedInteger('rejected_count')->default(0);
            $t->unsignedInteger('approved_count')->default(0);
            $t->string('notes', 300)->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();

            $t->index(['social_survey_id', 'kecamatan']);
            $t->index(['social_survey_id', 'row_key']);
            $t->index(['social_survey_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_survey_assignments');
        Schema::dropIfExists('social_surveys');
    }
};

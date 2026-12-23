<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sektoral_activities', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('batch_year')->default(2027);
            $t->unsignedInteger('row_number')->nullable();
            $t->string('kl_pemda', 200);
            $t->string('kl_category', 20)->default('pemda'); // pemda | vertikal
            $t->string('producer_unit', 240);
            $t->string('division', 200)->nullable();
            $t->string('title', 320);
            $t->string('period', 40)->nullable();
            $t->unsignedSmallInteger('last_activity_year')->nullable();
            $t->unsignedTinyInteger('collection_method')->nullable(); // 1..4
            $t->string('main_indicator', 300)->nullable();
            $t->boolean('is_priority')->nullable();
            $t->unsignedTinyInteger('data_utilization')->nullable(); // 1..3
            $t->string('active_2026', 20)->nullable(); // Ya | Tidak | Duplikat
            $t->unsignedSmallInteger('latest_year')->nullable();
            $t->boolean('planned_2027')->nullable();
            $t->boolean('romantik_pengajuan')->default(false);
            $t->boolean('romantik_rekomendasi')->default(false);
            $t->boolean('romantik_komitmen')->default(false);
            $t->boolean('metadata_input')->default(false);
            $t->boolean('metadata_perinda')->default(false);
            $t->boolean('metadata_sirusa')->default(false);
            $t->string('metadata_url', 1000)->nullable();
            $t->boolean('is_new_romantik')->default(false);
            $t->text('notes')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['batch_year', 'sort_order']);
            $t->index(['batch_year', 'producer_unit']);
            $t->index(['batch_year', 'kl_category']);
            $t->index(['batch_year', 'planned_2027']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sektoral_activities');
    }
};

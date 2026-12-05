<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_pillars', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('production_surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_pillar_id')->constrained()->cascadeOnDelete();
            $t->string('code', 30)->nullable();
            $t->string('name', 200);
            $t->string('url', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['production_pillar_id', 'name']);
        });

        Schema::create('sektoral_agendas', function (Blueprint $t) {
            $t->id();
            $t->year('year')->default(2026);
            $t->unsignedTinyInteger('series');
            $t->string('title', 200);
            $t->dateTime('scheduled_at')->nullable();
            $t->string('zoom_url', 1000)->nullable();
            $t->string('attendance_url', 1000)->nullable();
            $t->string('certificate_url', 1000)->nullable();
            $t->timestamps();
            $t->index(['year', 'series']);
        });

        Schema::create('sektoral_modules', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->string('url', 1000)->nullable();
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('bimtek_archives', function (Blueprint $t) {
            $t->id();
            $t->year('year');
            $t->string('title', 200);
            $t->string('url', 1000)->nullable();
            $t->date('held_at')->nullable();
            $t->timestamps();
            $t->index('year');
        });

        Schema::create('zi_pillars', function (Blueprint $t) {
            $t->id();
            $t->enum('type', ['pemenuhan', 'reform']);
            $t->string('name', 150);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('zi_evidences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('zi_pillar_id')->constrained()->cascadeOnDelete();
            $t->year('year')->default(2027);
            $t->string('title', 200);
            $t->string('url', 1000)->nullable();
            $t->enum('status', ['draft', 'review', 'final'])->default('draft');
            $t->timestamps();
            $t->index(['zi_pillar_id', 'year']);
        });

        Schema::create('slides', function (Blueprint $t) {
            $t->id();
            $t->enum('context', ['potret', 'distribusi_dokumentasi', 'distribusi_inflasi']);
            $t->string('title', 200);
            $t->string('caption', 500)->nullable();
            $t->string('image_url', 1000);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['context', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        foreach ([
            'slides', 'zi_evidences', 'zi_pillars', 'bimtek_archives', 'sektoral_modules',
            'sektoral_agendas', 'production_surveys', 'production_pillars',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};

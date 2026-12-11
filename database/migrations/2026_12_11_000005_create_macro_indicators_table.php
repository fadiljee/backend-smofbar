<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('macro_indicators', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16);
            $t->string('value', 40);
            $t->string('label', 120);
            $t->string('note', 80);
            $t->string('period', 40)->nullable();
            $t->string('source_url', 1000)->nullable();
            $t->string('tone', 16)->default('brand');
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('macro_indicators');
    }
};

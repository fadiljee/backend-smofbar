<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('innovations', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('code', 10);
            $t->string('name', 150);
            $t->string('category', 60);
            $t->text('description');
            $t->string('href', 1000);
            $t->string('internal_page_id', 20)->nullable();
            $t->string('logo_src', 1000)->nullable();
            $t->string('icon_key', 30)->default('globe');
            $t->boolean('is_flagship')->default(false);
            $t->string('flagship_style', 20)->nullable();
            $t->json('highlights')->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('innovations');
    }
};

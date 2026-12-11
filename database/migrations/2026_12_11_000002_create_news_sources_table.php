<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_sources', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('url', 1000);
            $t->char('url_hash', 64)->unique();
            $t->enum('type', ['rss', 'portal', 'social'])->default('portal');
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_fetched_at')->nullable();
            $t->string('last_status', 20)->nullable(); // ok | empty | failed
            $t->string('last_error', 255)->nullable();
            $t->unsignedInteger('last_items_count')->default(0);
            $t->timestamps();
            $t->index(['is_active', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_sources');
    }
};

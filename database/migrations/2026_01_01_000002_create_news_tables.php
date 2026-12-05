<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        $isMysqlFamily = in_array($driver, ['mysql', 'mariadb'], true);

        Schema::create('news_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 50)->unique();
            $t->string('name', 80);
            $t->timestamps();
        });

        Schema::create('news', function (Blueprint $t) use ($isMysqlFamily) {
            $t->id();
            $t->foreignId('news_category_id')->nullable()->constrained('news_categories')->nullOnDelete();
            $t->string('title', 300);
            $t->string('url', 1000);
            $t->char('url_hash', 64)->unique();
            $t->char('title_hash', 64)->index();
            $t->string('source', 100);
            $t->string('region', 60)->nullable();
            $t->text('summary')->nullable();
            $t->string('image_url', 1000)->nullable();
            $t->dateTime('published_at')->index();
            $t->dateTime('fetched_at')->useCurrent();
            $t->timestamps();

            $t->index(['news_category_id', 'published_at']);
            if ($isMysqlFamily) {
                $t->fullText('title');
            }
        });

        if ($isMysqlFamily) {
            // Struktur sama + penanda arsip. LIKE tidak menyalin foreign key (disengaja)
            DB::statement('CREATE TABLE news_archives LIKE news');
            Schema::table('news_archives', function (Blueprint $t) {
                $t->dateTime('archived_at')->useCurrent();
                $t->index('archived_at');
            });
        } else {
            Schema::create('news_archives', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('news_category_id')->nullable();
                $t->string('title', 300);
                $t->string('url', 1000);
                $t->char('url_hash', 64)->unique();
                $t->char('title_hash', 64)->index();
                $t->string('source', 100);
                $t->string('region', 60)->nullable();
                $t->text('summary')->nullable();
                $t->string('image_url', 1000)->nullable();
                $t->dateTime('published_at')->index();
                $t->dateTime('fetched_at')->useCurrent();
                $t->timestamps();
                $t->dateTime('archived_at')->useCurrent()->index();
            });
        }

        Schema::create('news_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->string('trigger', 20)->default('schedule');
            $t->unsignedInteger('fetched')->default(0);
            $t->unsignedInteger('inserted')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->enum('status', ['running', 'success', 'failed'])->default('running');
            $t->text('error')->nullable();
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_sync_logs');
        Schema::dropIfExists('news_archives');
        Schema::dropIfExists('news');
        Schema::dropIfExists('news_categories');
    }
};

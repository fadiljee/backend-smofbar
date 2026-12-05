<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_periods', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->year('year');
            $t->date('opened_at');
            $t->date('closed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('evaluation_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('access');
            $t->unsignedTinyInteger('display');
            $t->unsignedTinyInteger('ease');
            $t->unsignedTinyInteger('editing');
            $t->unsignedTinyInteger('features');
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['evaluation_period_id', 'user_id']);
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60);
            $t->string('subject_type', 80)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->json('properties')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
            $t->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('evaluation_responses');
        Schema::dropIfExists('evaluation_periods');
    }
};

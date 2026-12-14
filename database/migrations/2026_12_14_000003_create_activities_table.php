<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->enum('target_type', ['all', 'team', 'user'])->default('all');
            $table->foreignId('target_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('priority', ['normal', 'tinggi', 'mendesak'])->default('normal');
            $table->enum('status', ['open', 'in_progress', 'done'])->default('open');
            $table->date('due_date')->nullable();
            $table->text('progress_note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_date']);
            $table->index(['target_type', 'target_team_id']);
            $table->index(['target_type', 'target_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};

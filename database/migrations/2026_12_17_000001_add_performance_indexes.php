<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_recipients') && ! Schema::hasIndex('activity_recipients', 'idx_act_rec_activity_user_status')) {
            Schema::table('activity_recipients', function (Blueprint $table) {
                $table->index(['activity_id', 'user_id', 'status'], 'idx_act_rec_activity_user_status');
            });
        }

        if (Schema::hasTable('team_user') && ! Schema::hasIndex('team_user', 'idx_team_user_team_user')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->index(['team_id', 'user_id'], 'idx_team_user_team_user');
            });
        }

        if (Schema::hasTable('activity_logs') && ! Schema::hasIndex('activity_logs', 'idx_activity_logs_created_user')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->index(['created_at', 'user_id'], 'idx_activity_logs_created_user');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_recipients') && Schema::hasIndex('activity_recipients', 'idx_act_rec_activity_user_status')) {
            Schema::table('activity_recipients', function (Blueprint $table) {
                $table->dropIndex('idx_act_rec_activity_user_status');
            });
        }

        if (Schema::hasTable('team_user') && Schema::hasIndex('team_user', 'idx_team_user_team_user')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->dropIndex('idx_team_user_team_user');
            });
        }

        if (Schema::hasTable('activity_logs') && Schema::hasIndex('activity_logs', 'idx_activity_logs_created_user')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->dropIndex('idx_activity_logs_created_user');
            });
        }
    }
};

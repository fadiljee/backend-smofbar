<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'evidence_url')) {
                $table->string('evidence_url', 500)->nullable()->after('progress_note');
            }
            if (! Schema::hasColumn('activities', 'closed_manually')) {
                $table->boolean('closed_manually')->default(false)->after('completed_by');
            }
        });

        Schema::create('activity_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->string('recipient_type', 20); // user | team
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->string('status', 20)->default('open'); // open | in_progress | done
            $table->text('progress_note')->nullable();
            $table->string('evidence_url', 500)->nullable();
            $table->text('revision_note')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['activity_id', 'status']);
            $table->index(['activity_id', 'recipient_type']);
            $table->index(['user_id', 'status']);
            $table->index(['team_id', 'status']);
        });

        // Backfill existing activities so every existing task has matching recipient rows.
        $activities = DB::table('activities')->get();
        if ($activities->isEmpty()) {
            return;
        }

        $activeUserIds = DB::table('users')
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->where('is_head', false)
            ->pluck('id')
            ->all();

        $now = now();
        $rows = [];

        foreach ($activities as $activity) {
            if ($activity->target_type === 'team' && $activity->target_team_id) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'team',
                    'user_id' => null,
                    'team_id' => $activity->target_team_id,
                    'status' => $activity->status,
                    'progress_note' => $activity->progress_note,
                    'evidence_url' => null,
                    'revision_note' => null,
                    'completed_by' => $activity->completed_by,
                    'completed_at' => $activity->completed_at,
                    'created_at' => $activity->created_at ?? $now,
                    'updated_at' => $activity->updated_at ?? $now,
                ];
            } elseif ($activity->target_type === 'user' && $activity->target_user_id) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'user',
                    'user_id' => $activity->target_user_id,
                    'team_id' => null,
                    'status' => $activity->status,
                    'progress_note' => $activity->progress_note,
                    'evidence_url' => null,
                    'revision_note' => null,
                    'completed_by' => $activity->completed_by,
                    'completed_at' => $activity->completed_at,
                    'created_at' => $activity->created_at ?? $now,
                    'updated_at' => $activity->updated_at ?? $now,
                ];
            } else {
                // target_type = 'all' -> per-user recipients
                foreach ($activeUserIds as $uid) {
                    $isCompleter = $activity->status === 'done'
                        && $activity->completed_by !== null
                        && (int) $activity->completed_by === (int) $uid;

                    $rows[] = [
                        'activity_id' => $activity->id,
                        'recipient_type' => 'user',
                        'user_id' => $uid,
                        'team_id' => null,
                        'status' => $isCompleter ? 'done' : ($activity->status === 'done' ? 'done' : $activity->status),
                        'progress_note' => $isCompleter ? $activity->progress_note : null,
                        'evidence_url' => null,
                        'revision_note' => null,
                        'completed_by' => $isCompleter ? $activity->completed_by : null,
                        'completed_at' => $isCompleter ? $activity->completed_at : null,
                        'created_at' => $activity->created_at ?? $now,
                        'updated_at' => $activity->updated_at ?? $now,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('activity_recipients')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_recipients');

        Schema::table('activities', function (Blueprint $table) {
            if (Schema::hasColumn('activities', 'evidence_url')) {
                $table->dropColumn('evidence_url');
            }
            if (Schema::hasColumn('activities', 'closed_manually')) {
                $table->dropColumn('closed_manually');
            }
        });
    }
};

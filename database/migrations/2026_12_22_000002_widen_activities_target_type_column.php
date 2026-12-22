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

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE activities MODIFY COLUMN target_type VARCHAR(20) NOT NULL DEFAULT 'all'");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE activities DROP CONSTRAINT IF EXISTS activities_target_type_check');
            DB::statement('ALTER TABLE activities ALTER COLUMN target_type TYPE VARCHAR(20)');
            DB::statement("ALTER TABLE activities ALTER COLUMN target_type SET DEFAULT 'all'");
        } else {
            Schema::table('activities', function (Blueprint $table) {
                $table->string('target_type', 20)->default('all')->change();
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::table('activities')->where('target_type', 'all_teams')->update(['target_type' => 'all']);
            DB::statement("ALTER TABLE activities MODIFY COLUMN target_type ENUM('all', 'team', 'user') NOT NULL DEFAULT 'all'");
        }
    }
};

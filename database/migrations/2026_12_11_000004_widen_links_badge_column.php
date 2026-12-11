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
            DB::statement('ALTER TABLE links MODIFY COLUMN badge VARCHAR(80) NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE links ALTER COLUMN badge TYPE VARCHAR(80)');
        } else {
            Schema::table('links', function (Blueprint $t) {
                $t->string('badge', 80)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('UPDATE links SET badge = LEFT(badge, 30) WHERE CHAR_LENGTH(badge) > 30');
            DB::statement('ALTER TABLE links MODIFY COLUMN badge VARCHAR(30) NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('UPDATE links SET badge = LEFT(badge, 30) WHERE LENGTH(badge) > 30');
            DB::statement('ALTER TABLE links ALTER COLUMN badge TYPE VARCHAR(30)');
        } else {
            Schema::table('links', function (Blueprint $t) {
                $t->string('badge', 30)->nullable()->change();
            });
        }
    }
};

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
            DB::statement('ALTER TABLE slides MODIFY COLUMN context VARCHAR(40) NOT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE slides DROP CONSTRAINT IF EXISTS slides_context_check');
            DB::statement('ALTER TABLE slides ALTER COLUMN context TYPE VARCHAR(40)');
        } else {
            Schema::table('slides', function (Blueprint $t) {
                $t->string('context', 40)->change();
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::table('slides')->where('context', 'struktur_tim')->delete();
            DB::statement("ALTER TABLE slides MODIFY COLUMN context ENUM('potret', 'distribusi_dokumentasi', 'distribusi_inflasi') NOT NULL");
        }
    }
};

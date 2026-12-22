<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_cards', function (Blueprint $table) {
            $table->json('display_config')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('team_cards', function (Blueprint $table) {
            $table->dropColumn('display_config');
        });
    }
};

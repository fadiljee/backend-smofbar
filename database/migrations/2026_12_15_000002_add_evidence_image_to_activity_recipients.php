<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_recipients', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_recipients', 'evidence_image_path')) {
                $table->string('evidence_image_path', 500)->nullable()->after('evidence_url');
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'evidence_image_path')) {
                $table->string('evidence_image_path', 500)->nullable()->after('evidence_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activity_recipients', function (Blueprint $table) {
            if (Schema::hasColumn('activity_recipients', 'evidence_image_path')) {
                $table->dropColumn('evidence_image_path');
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (Schema::hasColumn('activities', 'evidence_image_path')) {
                $table->dropColumn('evidence_image_path');
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('nip_bps', 30)->nullable()->after('nip');
            $table->string('division', 120)->nullable()->after('position');
            $table->string('rank', 80)->nullable()->after('grade');
            $table->string('bank_name', 80)->nullable()->after('phone');
            $table->string('bank_account_number', 50)->nullable()->after('bank_name');
            $table->string('official_vehicle', 120)->nullable()->after('bank_account_number');
            $table->string('vehicle_plate', 30)->nullable()->after('official_vehicle');
            $table->string('npwp', 40)->nullable()->after('vehicle_plate');
            $table->string('personal_email', 150)->nullable()->after('email');
            $table->string('nik', 30)->nullable()->after('npwp');
            $table->date('tmt_bps_babar')->nullable()->after('nik');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'nip_bps',
                'division',
                'rank',
                'bank_name',
                'bank_account_number',
                'official_vehicle',
                'vehicle_plate',
                'npwp',
                'personal_email',
                'nik',
                'tmt_bps_babar',
            ]);
        });
    }
};

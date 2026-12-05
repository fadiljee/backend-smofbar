<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 100);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        // Master pegawai (ASN dan non-ASN)
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('nip', 30)->unique();
            $t->string('name', 150);
            $t->string('email', 150)->nullable()->unique();
            $t->string('position', 120)->nullable();
            $t->string('grade', 20)->nullable();
            $t->enum('status', ['pns', 'pppk', 'ppnpn', 'tenaga_ahli'])->default('pns');
            $t->string('phone', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $t->string('email', 150)->nullable()->unique();
            $t->string('password');
            $t->boolean('is_super_admin')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(true);
            $t->timestamp('password_changed_at')->nullable();
            $t->unsignedTinyInteger('failed_attempts')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('team_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->enum('role', ['admin', 'member'])->default('member');
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
            $t->unique(['user_id', 'team_id']);
            $t->index(['team_id', 'role']);
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('filename', 200);
            $t->string('file_path', 300);
            $t->char('file_hash', 64);
            $t->enum('status', ['previewed', 'applied', 'failed'])->default('previewed');
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('new_count')->default(0);
            $t->unsignedInteger('updated_count')->default(0);
            $t->unsignedInteger('error_count')->default(0);
            $t->unsignedInteger('missing_count')->default(0);
            $t->json('errors')->nullable();
            $t->json('missing')->nullable();
            $t->string('credentials_path', 300)->nullable();
            $t->timestamp('credentials_downloaded_at')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->timestamps();
        });

        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('sobat_id', 30)->unique();
            $t->string('name', 150);
            $t->string('district', 60)->nullable();
            $t->string('phone', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index('district');
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->char('code', 2)->unique();
            $t->string('slug', 60)->unique();
            $t->string('title', 120);
            $t->string('subtitle', 255)->nullable();
            $t->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $t->boolean('in_more_menu')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $t->string('section', 60);
            $t->string('title', 150);
            $t->string('description', 255)->nullable();
            $t->string('url', 1000);
            $t->string('icon', 40)->nullable();
            $t->string('badge', 30)->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['team_id', 'section', 'sort_order']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach ([
            'sessions', 'password_reset_tokens', 'links', 'pages', 'partners',
            'import_batches', 'team_user', 'users', 'employees', 'teams',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};

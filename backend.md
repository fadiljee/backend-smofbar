# SMOFBAR Backend: Laravel REST API + MySQL

Portal internal BPS Kabupaten Bangka Barat. Seluruh isi portal hanya dapat diakses setelah login. Dokumen ini memuat model akses (Super Admin, Admin Tim, Pegawai), inisiasi database, relasi, autentikasi, otorisasi per tim, impor pegawai via CSV, API Resource, strategi arsip, dan perkiraan konsumsi resource.

```
React SPA (Vercel, app.domainanda.go.id)
        |  cookie sesi HttpOnly (Sanctum SPA)
        v
Laravel API + Filament Admin (cPanel, api.domainanda.go.id)  ->  MySQL
```

> Asumsi yang dipakai di dokumen ini (bisa diubah):
> - `app.` dan `api.` berada di satu domain induk, sehingga memakai **Sanctum mode SPA (cookie)**.
> - Pegawai baru mendapat **password sementara acak** (tidak butuh SMTP). Mode **link aktivasi email** tersedia lewat `AUTH_ONBOARDING=email`.
> - Dashboard admin dibuat dengan **Filament**, halaman pegawai tetap di React.

---

## 1. Setup Awal

```bash
composer create-project laravel/laravel smofbar-api
cd smofbar-api

composer require laravel/sanctum league/csv
php artisan install:api

composer require filament/filament:"^3.3"
php artisan filament:install --panels      # path panel: admin
```

`.env`:

```env
APP_NAME=SMOFBAR-API
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.domainanda.go.id
APP_TIMEZONE=Asia/Jakarta
FRONTEND_URL=https://app.domainanda.go.id

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=cpuser_smofbar
DB_USERNAME=cpuser_smofbar
DB_PASSWORD=GANTI_PASSWORD_KUAT

# Sesi & cookie (Sanctum SPA)
SESSION_DRIVER=database
SESSION_LIFETIME=120               # menit tidak aktif
SESSION_DOMAIN=.domainanda.go.id   # titik di depan: dipakai bersama app. dan api.
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=app.domainanda.go.id

CACHE_STORE=file
QUEUE_CONNECTION=sync

# Onboarding akun baru: temp_password | email
AUTH_ONBOARDING=temp_password
SESSION_ABSOLUTE_HOURS=8

# Hanya jika AUTH_ONBOARDING=email
MAIL_MAILER=smtp
MAIL_HOST=mail.domainanda.go.id
MAIL_PORT=587
MAIL_USERNAME=noreply@domainanda.go.id
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=noreply@domainanda.go.id
```

Tambahkan di `config/smofbar.php`:

```php
return [
    'onboarding'      => env('AUTH_ONBOARDING', 'temp_password'),
    'absolute_hours'  => (int) env('SESSION_ABSOLUTE_HOURS', 8),
    'max_failed'      => 5,
    'lock_minutes'    => 15,
];
```

`config/cors.php`: `allowed_origins => [env('FRONTEND_URL')]` dan `supports_credentials => true`. Jangan pakai `*`.

`bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->statefulApi();     // sesi cookie untuk rute /api
    $middleware->alias([
        'usable' => \App\Http\Middleware\EnsureAccountUsable::class,
        'super'  => \App\Http\Middleware\EnsureSuperAdmin::class,
    ]);
})
```

---

## 2. Model Akses

Tiga peran. Yang membedakan Admin Tim dan Super Admin adalah **cakupan tim**.

| Aksi | Super Admin | Admin Tim | Pegawai |
|---|:-:|:-:|:-:|
| Login, melihat portal, mengisi angket | ya | ya | ya |
| Mengelola konten **tim sendiri** (tautan, agenda, survei, dst.) | ya | ya | tidak |
| Mengelola konten **tim lain** | ya | tidak | tidak |
| Melihat data pribadi pegawai (NIP, telepon) | ya | hanya Admin Tim SDM | tidak |
| Impor pegawai, nonaktifkan akun, reset password | ya | tidak | tidak |
| Menunjuk Admin Tim | ya | tidak | tidak |
| Kelola halaman/menu global, log aktivitas | ya | tidak | tidak |

Aturan akun:

- **Tidak ada pendaftaran mandiri.** Akun hanya lahir dari impor CSV atau dibuat Super Admin.
- Login memakai **NIP atau email dinas**.
- Satu orang bisa menjadi anggota atau admin di **lebih dari satu tim** (tabel pivot `team_user`).
- Wajib ganti password pada login pertama dan setelah reset.
- Akun **dinonaktifkan, tidak dihapus**, ketika pegawai mutasi atau pensiun.
- Kunci sementara 15 menit setelah 5 kali gagal login.
- Super Admin dianjurkan **2 orang** (utama dan cadangan). Sistem menolak menonaktifkan atau menurunkan Super Admin terakhir.
- Semua perubahan akun dan peran tercatat di `activity_logs`.

---

## 3. Diagram Relasi (ERD)

```mermaid
erDiagram
    employees ||--|| users : "1 pegawai = 1 akun"
    users }o--o{ teams : "team_user (role, is_primary)"
    teams ||--o{ links : "memiliki"
    teams ||--o{ pages : "mengelola"
    users ||--o{ import_batches : "mengimpor"
    users ||--o{ activity_logs : "aktivitas"
    users ||--o{ sessions : "sesi"
    employees ||--o{ discipline_records : "KJK"
    employees ||--o{ best_employee_awards : "teladan"
    employees ||--o{ ppnpn_evaluations : "dinilai"
    news_categories ||--o{ news : "mengelompokkan"
    news_categories ||--o{ news_archives : "mengelompokkan"
    production_pillars ||--o{ production_surveys : "35 survei"
    zi_pillars ||--o{ zi_evidences : "bukti dukung"
    evaluation_periods ||--o{ evaluation_responses : "angket"
    users ||--o{ evaluation_responses : "mengisi"
```

| Relasi | Tipe | Keterangan |
|---|---|---|
| `employees` -> `users` | 1 : 1 | Master pegawai. Setiap akun selalu terhubung ke satu pegawai |
| `users` <-> `teams` | N : M | Pivot `team_user`, kolom `role` (`admin` atau `member`) dan `is_primary` |
| `teams` -> `links` | 1 : N | Tautan layanan per tim |
| `import_batches` | log | Riwayat dan pratinjau impor CSV |
| `news` -> `news_archives` | dipindah | Berita lama dipindah, bukan direlasikan |

`employees` tidak lagi punya `team_id`. Keanggotaan tim hanya ada di `team_user`, supaya tidak ada dua sumber kebenaran.

---

## 4. Migrasi Database

```bash
php artisan make:migration create_core_tables
php artisan make:migration create_news_tables
php artisan make:migration create_content_tables
php artisan make:migration create_hr_tables
php artisan make:migration create_evaluation_and_log_tables
```

### 4.1 Inti: tim, pegawai, akun, keanggotaan, impor, sesi

```php
<?php
// database/migrations/2026_01_01_000001_create_core_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();          // umum, sdm, sosial, produksi, ...
            $t->string('name', 100);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        // Master pegawai (ASN dan non-ASN)
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('nip', 30)->unique();           // NIP; untuk non-ASN pakai ID internal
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
            $t->string('email', 150)->nullable()->unique();     // boleh kosong; login tetap bisa dengan NIP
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
            $t->unsignedInteger('missing_count')->default(0);   // ada di DB, tidak ada di CSV
            $t->json('errors')->nullable();
            $t->json('missing')->nullable();
            $t->string('credentials_path', 300)->nullable();    // file kredensial terenkripsi (mode temp_password)
            $t->timestamp('credentials_downloaded_at')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->timestamps();
        });

        Schema::create('partners', function (Blueprint $t) {    // Mitra lapangan (tanpa akun)
            $t->id();
            $t->string('sobat_id', 30)->unique();
            $t->string('name', 150);
            $t->string('district', 60)->nullable();
            $t->string('phone', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index('district');
        });

        Schema::create('pages', function (Blueprint $t) {      // PAGE_REGISTRY (00-13)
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

        // Dibutuhkan karena SESSION_DRIVER=database dan reset/aktivasi via email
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
        foreach (['sessions', 'password_reset_tokens', 'links', 'pages', 'partners',
                  'import_batches', 'team_user', 'users', 'employees', 'teams'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
```

### 4.2 Berita Nerwilis + tabel arsip

```php
<?php
// database/migrations/2026_01_01_000002_create_news_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('news_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 50)->unique();
            $t->string('name', 80);
            $t->timestamps();
        });

        Schema::create('news', function (Blueprint $t) {
            $t->id();
            $t->foreignId('news_category_id')->nullable()->constrained('news_categories')->nullOnDelete();
            $t->string('title', 300);
            $t->string('url', 1000);
            $t->char('url_hash', 64)->unique();       // sha256(url)
            $t->char('title_hash', 64)->index();      // sha256(judul ter-normalisasi)
            $t->string('source', 100);
            $t->string('region', 60)->nullable();
            $t->text('summary')->nullable();
            $t->string('image_url', 1000)->nullable();
            $t->dateTime('published_at')->index();
            $t->dateTime('fetched_at')->useCurrent();
            $t->timestamps();

            $t->index(['news_category_id', 'published_at']);
            $t->fullText('title');
        });

        // Struktur sama + penanda arsip. LIKE tidak menyalin foreign key (disengaja)
        DB::statement('CREATE TABLE news_archives LIKE news');
        Schema::table('news_archives', function (Blueprint $t) {
            $t->dateTime('archived_at')->useCurrent();
            $t->index('archived_at');
        });

        Schema::create('news_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->string('trigger', 20)->default('schedule');
            $t->unsignedInteger('fetched')->default(0);
            $t->unsignedInteger('inserted')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->enum('status', ['running', 'success', 'failed'])->default('running');
            $t->text('error')->nullable();
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_sync_logs');
        Schema::dropIfExists('news_archives');
        Schema::dropIfExists('news');
        Schema::dropIfExists('news_categories');
    }
};
```

### 4.3 Konten halaman: produksi, sektoral, ZI, slide

```php
<?php
// database/migrations/2026_01_01_000003_create_content_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('production_pillars', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('production_surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_pillar_id')->constrained()->cascadeOnDelete();
            $t->string('code', 30)->nullable();
            $t->string('name', 200);
            $t->string('url', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['production_pillar_id', 'name']);
        });

        Schema::create('sektoral_agendas', function (Blueprint $t) {
            $t->id();
            $t->year('year')->default(2026);
            $t->unsignedTinyInteger('series');
            $t->string('title', 200);
            $t->dateTime('scheduled_at')->nullable();
            $t->string('zoom_url', 1000)->nullable();
            $t->string('attendance_url', 1000)->nullable();
            $t->string('certificate_url', 1000)->nullable();
            $t->timestamps();
            $t->index(['year', 'series']);
        });
        Schema::create('sektoral_modules', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->string('url', 1000)->nullable();
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('bimtek_archives', function (Blueprint $t) {
            $t->id();
            $t->year('year');
            $t->string('title', 200);
            $t->string('url', 1000)->nullable();
            $t->date('held_at')->nullable();
            $t->timestamps();
            $t->index('year');
        });

        Schema::create('zi_pillars', function (Blueprint $t) {
            $t->id();
            $t->enum('type', ['pemenuhan', 'reform']);
            $t->string('name', 150);
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('zi_evidences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('zi_pillar_id')->constrained()->cascadeOnDelete();
            $t->year('year')->default(2027);
            $t->string('title', 200);
            $t->string('url', 1000)->nullable();
            $t->enum('status', ['draft', 'review', 'final'])->default('draft');
            $t->timestamps();
            $t->index(['zi_pillar_id', 'year']);
        });

        Schema::create('slides', function (Blueprint $t) {
            $t->id();
            $t->enum('context', ['potret', 'distribusi_dokumentasi', 'distribusi_inflasi']);
            $t->string('title', 200);
            $t->string('caption', 500)->nullable();
            $t->string('image_url', 1000);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['context', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        foreach (['slides', 'zi_evidences', 'zi_pillars', 'bimtek_archives', 'sektoral_modules',
                  'sektoral_agendas', 'production_surveys', 'production_pillars'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
```

### 4.4 SDM

```php
<?php
// database/migrations/2026_01_01_000004_create_hr_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discipline_records', function (Blueprint $t) {     // KJK
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('period');
            $t->enum('type', ['terlambat', 'tidak_hadir', 'pulang_cepat', 'lainnya']);
            $t->unsignedSmallInteger('minutes')->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'period']);
        });

        Schema::create('best_employee_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->year('year');
            $t->unsignedTinyInteger('quarter');
            $t->decimal('score', 5, 2)->nullable();
            $t->unsignedTinyInteger('rank')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'year', 'quarter']);
        });

        Schema::create('ppnpn_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $t->year('year');
            $t->unsignedTinyInteger('semester');
            $t->json('scores');
            $t->decimal('final_score', 5, 2)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppnpn_evaluations');
        Schema::dropIfExists('best_employee_awards');
        Schema::dropIfExists('discipline_records');
    }
};
```

### 4.5 Evaluasi SMOFBAR dan log aktivitas

```php
<?php
// database/migrations/2026_01_01_000005_create_evaluation_and_log_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('evaluation_periods', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->year('year');
            $t->date('opened_at');
            $t->date('closed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('evaluation_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('access');
            $t->unsignedTinyInteger('display');
            $t->unsignedTinyInteger('ease');
            $t->unsignedTinyInteger('editing');
            $t->unsignedTinyInteger('features');
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['evaluation_period_id', 'user_id']);
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60);          // login.success, login.failed, user.deactivate, import.apply, ...
            $t->string('subject_type', 80)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->json('properties')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
            $t->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('evaluation_responses');
        Schema::dropIfExists('evaluation_periods');
    }
};
```

Tabel `personal_access_tokens` dibuat Sanctum (`install:api`). Tabel ini tetap berguna untuk integrasi lain, meski login web memakai cookie.

### 4.6 Seeder (tanpa password bawaan)

Seeder **tidak** membuat akun admin dengan password tetap. Super Admin pertama dibuat lewat command (bagian 8.4).

```php
<?php
// database/seeders/DatabaseSeeder.php
use App\Models\{Team, NewsCategory};
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $teams = [
            'umum' => 'Subbagian Umum', 'sdm' => 'Manajemen SDM', 'sosial' => 'Statistik Sosial',
            'produksi' => 'Statistik Produksi', 'distribusi' => 'Statistik Distribusi',
            'nerwilis' => 'Nerwilis', 'pti' => 'PTI (IPDS)', 'lapangan' => 'Lapangan & Mitra',
            'pss' => 'Pembinaan Statistik Sektoral', 'rb' => 'Reformasi Birokrasi & ZI',
            'humas' => 'Humas', 'evaluasi' => 'Analisis Evaluasi',
        ];
        $i = 0;
        foreach ($teams as $code => $name) {
            Team::updateOrCreate(['code' => $code], ['name' => $name, 'sort_order' => ++$i]);
        }

        foreach (['ekonomi' => 'Ekonomi', 'pertambangan' => 'Pertambangan & Timah',
                  'pertanian' => 'Pertanian & Perkebunan', 'perikanan' => 'Perikanan',
                  'pemerintahan' => 'Pemerintahan', 'lingkungan' => 'Lingkungan',
                  'umum' => 'Umum'] as $slug => $name) {
            NewsCategory::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }
}
```

```bash
php artisan migrate --seed --force
php artisan smofbar:make-super-admin 199001012015011001 "Nama Super Admin" nama@bps.go.id
```

---

## 5. Model dan Relasi Eloquent

```php
// app/Models/User.php
class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $fillable = ['employee_id', 'email', 'password', 'is_super_admin', 'is_active',
        'must_change_password', 'password_changed_at', 'failed_attempts', 'locked_until',
        'last_login_at', 'last_login_ip'];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = [
        'password' => 'hashed', 'is_super_admin' => 'bool', 'is_active' => 'bool',
        'must_change_password' => 'bool', 'locked_until' => 'datetime',
        'last_login_at' => 'datetime', 'password_changed_at' => 'datetime',
    ];

    public function employee() { return $this->belongsTo(Employee::class); }
    public function teams()
    {
        return $this->belongsToMany(Team::class)->withPivot(['role', 'is_primary'])->withTimestamps();
    }

    public function getNameAttribute(): ?string { return $this->employee?->name; }
    public function isLocked(): bool { return $this->locked_until && $this->locked_until->isFuture(); }

    /** Kode tim yang diadministrasi user ini (di-cache per request) */
    public function adminTeamCodes(): Collection
    {
        return once(fn () => $this->teams()->wherePivot('role', 'admin')->pluck('teams.code'));
    }
    public function isAdminOfTeam(string $code): bool
    {
        return $this->is_super_admin || $this->adminTeamCodes()->contains($code);
    }
    public function canManageAnything(): bool
    {
        return $this->is_super_admin || $this->adminTeamCodes()->isNotEmpty();
    }

    // Filament: hanya Super Admin dan Admin Tim yang boleh masuk panel
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->canManageAnything();
    }
    public function getFilamentName(): string { return $this->name ?? $this->email ?? 'User'; }
}

// app/Models/Employee.php
class Employee extends Model
{
    use SoftDeletes;
    protected $fillable = ['nip', 'name', 'email', 'position', 'grade', 'status', 'phone', 'is_active'];
    public function user()       { return $this->hasOne(User::class); }
    public function discipline() { return $this->hasMany(DisciplineRecord::class); }
    public function awards()     { return $this->hasMany(BestEmployeeAward::class); }
    public function ppnpnEvals() { return $this->hasMany(PpnpnEvaluation::class); }
}

// app/Models/Team.php
class Team extends Model
{
    protected $fillable = ['code', 'name', 'sort_order'];
    public function users()   { return $this->belongsToMany(User::class)->withPivot(['role', 'is_primary']); }
    public function admins()  { return $this->users()->wherePivot('role', 'admin'); }
    public function links()   { return $this->hasMany(Link::class)->orderBy('sort_order'); }
    public function pages()   { return $this->hasMany(Page::class); }
}

// app/Models/News.php
class News extends Model
{
    use OwnedByTeam;
    public static string $ownerTeam = 'nerwilis';
    protected $fillable = ['news_category_id', 'title', 'url', 'url_hash', 'title_hash',
                           'source', 'region', 'summary', 'image_url', 'published_at', 'fetched_at'];
    protected $casts = ['published_at' => 'datetime', 'fetched_at' => 'datetime'];
    public function category() { return $this->belongsTo(NewsCategory::class, 'news_category_id'); }
}

// app/Models/NewsArchive.php
class NewsArchive extends Model
{
    use OwnedByTeam;
    public static string $ownerTeam = 'nerwilis';
    protected $table = 'news_archives';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['published_at' => 'datetime', 'archived_at' => 'datetime'];
}

// app/Models/Link.php
class Link extends Model implements TeamOwned
{
    protected $fillable = ['team_id', 'section', 'title', 'description', 'url', 'icon', 'badge', 'sort_order', 'is_active'];
    public function team() { return $this->belongsTo(Team::class); }
    public function ownerTeamCode(): string { return $this->team?->code ?? '*'; }
}

// Relasi lain
// ProductionPillar::surveys(), ZiPillar::evidences(), EvaluationPeriod::responses(): hasMany
```

---

## 6. Autentikasi

### 6.1 Alur

1. React memanggil `GET /api/me`. Respons 401 berarti tampilkan **LoginPage**.
2. LoginPage memanggil `GET /sanctum/csrf-cookie`, lalu `POST /api/login` dengan `{ login, password }` (`login` = NIP atau email).
3. Server memeriksa kunci akun, status aktif, dan password. Jika benar, sesi dibuat dan ID sesi diganti (`regenerate`).
4. Jika `must_change_password = true`, semua endpoint selain `/me`, `/password`, dan `/logout` menjawab `423` sampai password diganti.
5. Setelah itu React menampilkan Beranda. Menu **Dashboard Admin** muncul bila `can_access_admin = true`.

### 6.2 Controller

```php
// app/Http/Controllers/Api/AuthController.php
class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'login'    => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('email', $data['login'])
            ->orWhereHas('employee', fn ($q) => $q->where('nip', $data['login']))
            ->first();

        if ($user?->isLocked()) {
            $minutes = (int) ceil(now()->diffInMinutes($user->locked_until, false));
            return response()->json(['message' => "Akun terkunci sementara. Coba lagi dalam {$minutes} menit."], 423);
        }

        $valid = $user && $user->is_active && Hash::check($data['password'], $user->password);

        if (! $valid) {
            if ($user) {
                $user->increment('failed_attempts');
                if ($user->failed_attempts >= config('smofbar.max_failed')) {
                    $user->forceFill([
                        'failed_attempts' => 0,
                        'locked_until'    => now()->addMinutes(config('smofbar.lock_minutes')),
                    ])->save();
                }
            }
            ActivityLogger::log('login.failed', null, ['login' => $data['login']], $user?->id);
            // Pesan sama untuk semua kegagalan agar tidak membocorkan keberadaan akun
            return response()->json(['message' => 'NIP/email atau password salah.'], 422);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('login_at', now()->timestamp);

        $user->forceFill([
            'failed_attempts' => 0, 'locked_until' => null,
            'last_login_at' => now(), 'last_login_ip' => $request->ip(),
        ])->save();

        ActivityLogger::log('login.success', $user);
        return new MeResource($user->load('employee', 'teams'));
    }

    public function me(Request $request)
    {
        return new MeResource($request->user()->load('employee', 'teams'));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password',
                           \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers()],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $data['password'],        // di-hash otomatis oleh cast
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        // Akhiri sesi lain milik user ini
        DB::table('sessions')->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())->delete();

        ActivityLogger::log('password.changed', $user);
        return response()->noContent();
    }
}
```

### 6.3 Middleware

```php
// app/Http/Middleware/EnsureAccountUsable.php
class EnsureAccountUsable
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // Batas sesi mutlak (mis. 8 jam), terlepas dari aktivitas
        $loginAt = $request->session()->get('login_at');
        if (! $loginAt || now()->timestamp - $loginAt > config('smofbar.absolute_hours') * 3600) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            return response()->json(['message' => 'Sesi berakhir. Silakan login kembali.'], 401);
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            return response()->json(['message' => 'Akun dinonaktifkan.'], 403);
        }

        if ($user->must_change_password && ! $request->routeIs('me', 'password.change', 'logout')) {
            return response()->json(['code' => 'password_change_required',
                                     'message' => 'Silakan ganti password terlebih dahulu.'], 423);
        }
        return $next($request);
    }
}

// app/Http/Middleware/EnsureSuperAdmin.php
public function handle($request, Closure $next)
{
    abort_unless($request->user()?->is_super_admin, 403);
    return $next($request);
}
```

Rate limiter (di `AppServiceProvider::boot`):

```php
RateLimiter::for('login', fn (Request $r) => [
    Limit::perMinute(10)->by($r->ip()),
    Limit::perMinute(5)->by(strtolower((string) $r->input('login'))),
]);
```

### 6.4 Pencatat aktivitas

```php
// app/Support/ActivityLogger.php
class ActivityLogger
{
    public static function log(string $action, ?Model $subject = null, array $props = [], ?int $userId = null): void
    {
        ActivityLog::create([
            'user_id'      => $userId ?? auth()->id(),
            'action'       => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id'   => $subject?->getKey(),
            'ip'           => request()->ip(),
            'user_agent'   => mb_substr((string) request()->userAgent(), 0, 255),
            'properties'   => $props ?: null,
        ]);
    }
}
```

Jangan pernah memasukkan password atau token ke `properties`.

---

## 7. Otorisasi Per Tim

Pemeriksaan dilakukan di server lewat Policy. Menyembunyikan tombol di React saja tidak cukup.

Setiap model konten berada di bawah **satu tim pemilik**:

| Model | Tim pemilik |
|---|---|
| `Link` | `team->code` (sesuai kolom `team_id`) |
| `News`, `NewsArchive` | `nerwilis` |
| `ProductionPillar`, `ProductionSurvey` | `produksi` |
| `SektoralAgenda`, `SektoralModule`, `BimtekArchive` | `pss` |
| `ZiPillar`, `ZiEvidence` | `rb` |
| `Slide` | `potret` -> `humas`; `distribusi_*` -> `distribusi` |
| `Employee`, `DisciplineRecord`, `BestEmployeeAward`, `PpnpnEvaluation` | `sdm` |
| `EvaluationPeriod`, `EvaluationResponse` | `evaluasi` |
| `Page`, `Team`, `User`, `ImportBatch`, `ActivityLog` | khusus Super Admin (`*`) |

```php
// app/Contracts/TeamOwned.php
interface TeamOwned { public function ownerTeamCode(): string; }

// app/Models/Concerns/OwnedByTeam.php  (untuk model dengan tim pemilik tetap)
trait OwnedByTeam
{
    public function ownerTeamCode(): string { return static::$ownerTeam; }
}

// app/Policies/TeamContentPolicy.php  (satu policy dipakai semua model konten)
class TeamContentPolicy
{
    public function viewAny(User $u): bool { return true; }
    public function view(User $u, TeamOwned $m): bool { return true; }
    public function create(User $u, TeamOwned $m): bool { return $u->isAdminOfTeam($m->ownerTeamCode()); }
    public function update(User $u, TeamOwned $m): bool { return $u->isAdminOfTeam($m->ownerTeamCode()); }
    public function delete(User $u, TeamOwned $m): bool { return $u->isAdminOfTeam($m->ownerTeamCode()); }
}
```

```php
// AppServiceProvider::boot
foreach ([Link::class, News::class, NewsArchive::class, ProductionPillar::class, ProductionSurvey::class,
          SektoralAgenda::class, SektoralModule::class, BimtekArchive::class, ZiPillar::class,
          ZiEvidence::class, Slide::class, DisciplineRecord::class, BestEmployeeAward::class,
          PpnpnEvaluation::class, EvaluationPeriod::class] as $model) {
    Gate::policy($model, TeamContentPolicy::class);
}
```

Contoh pemakaian di controller. Untuk `create`, buat instance model terlebih dahulu agar tim pemiliknya dapat dibaca:

```php
public function store(Request $request)
{
    $data = $request->validate([... 'team_id' => 'required|exists:teams,id']);
    $link = new Link($data);
    $this->authorize('create', $link);          // 403 jika bukan admin tim tersebut
    $link->save();
    ActivityLogger::log('link.create', $link);
    return new LinkResource($link);
}

public function update(Request $request, Link $link)
{
    $this->authorize('update', $link);
    $data = $request->validate([...]);
    unset($data['team_id']);                    // tim pemilik tidak boleh dipindah lewat update biasa
    $link->update($data);
    return new LinkResource($link);
}
```

Catatan: `team_id` tidak boleh diubah oleh Admin Tim. Jika tautan perlu dipindah antar tim, itu tugas Super Admin.

---

## 8. Impor Pegawai (CSV)

Super Admin mengunggah CSV, melihat **pratinjau**, lalu menyetujui. Tidak ada data yang ditulis sebelum disetujui.

### 8.1 Format CSV

```csv
nip,nama,email,jabatan,golongan,status,tim,telepon
199001012015011001,Budi Santoso,budi@bps.go.id,Statistisi Ahli Pertama,III/a,pns,umum;sdm,08123456789
199203052018012002,Siti Aminah,siti@bps.go.id,Pranata Komputer,III/b,pns,pti,
PPNPN-014,Andi Saputra,,Pengemudi,,ppnpn,umum,
```

- `tim` berisi kode tim. Beberapa tim dipisah `;`, tim pertama menjadi tim utama.
- `status`: `pns`, `pppk`, `ppnpn`, `tenaga_ahli`.
- `email` boleh kosong (login tetap bisa dengan NIP).
- Kolom peran admin **tidak ada**. Admin Tim ditunjuk terpisah oleh Super Admin.

### 8.2 Service impor

```php
// app/Services/EmployeeImporter.php
use League\Csv\Reader;

class EmployeeImporter
{
    private const STATUSES = ['pns', 'pppk', 'ppnpn', 'tenaga_ahli'];

    /** Tahap 1: baca dan validasi, TANPA menulis data pegawai */
    public function preview(ImportBatch $batch): array
    {
        $teams    = Team::pluck('id', 'code');
        $existing = Employee::withTrashed()->get()->keyBy('nip');
        $seen = [];
        $r = ['new' => 0, 'update' => 0, 'unchanged' => 0, 'total' => 0, 'errors' => [], 'missing' => []];

        foreach ($this->rows($batch) as $line => $raw) {
            $row = $this->normalize($raw);
            $r['total']++;
            $errors = $this->validateRow($row, $teams, $seen);

            if ($errors) {
                $r['errors'][] = ['line' => $line + 1, 'nip' => $row['nip'], 'messages' => $errors];
                continue;
            }
            $seen[$row['nip']] = true;

            $emp = $existing->get($row['nip']);
            if (! $emp)                          $r['new']++;
            elseif ($this->differs($emp, $row))  $r['update']++;
            else                                 $r['unchanged']++;
        }

        // Aktif di DB tetapi tidak ada di CSV: hanya ditandai, TIDAK dihapus
        $r['missing'] = $existing->filter(fn ($e) => $e->is_active && ! isset($seen[$e->nip]))
            ->map(fn ($e) => ['nip' => $e->nip, 'name' => $e->name])->values()->all();

        $batch->update([
            'total_rows' => $r['total'], 'new_count' => $r['new'], 'updated_count' => $r['update'],
            'error_count' => count($r['errors']), 'missing_count' => count($r['missing']),
            'errors' => $r['errors'] ?: null, 'missing' => $r['missing'] ?: null,
            'status' => 'previewed',
        ]);
        return $r;
    }

    /** Tahap 2: tulis ke database. Diblokir jika masih ada baris error */
    public function apply(ImportBatch $batch): void
    {
        abort_if($batch->error_count > 0, 422, 'Perbaiki baris error pada CSV terlebih dahulu.');
        abort_if($batch->status === 'applied', 409, 'Batch ini sudah diterapkan.');

        $teams = Team::pluck('id', 'code');
        $credentials = [];

        foreach (collect($this->rows($batch))->map(fn ($r) => $this->normalize($r))->chunk(100) as $chunk) {
            DB::transaction(function () use ($chunk, $teams, &$credentials) {
                foreach ($chunk as $row) {
                    $emp = Employee::withTrashed()->updateOrCreate(['nip' => $row['nip']], [
                        'name' => $row['nama'], 'email' => $row['email'], 'position' => $row['jabatan'],
                        'grade' => $row['golongan'], 'status' => $row['status'],
                        'phone' => $row['telepon'], 'is_active' => true, 'deleted_at' => null,
                    ]);

                    $user = User::withTrashed()->firstOrNew(['employee_id' => $emp->id]);
                    if (! $user->exists) {
                        $plain = Str::password(12, symbols: false);
                        $user->fill(['email' => $row['email'], 'password' => $plain,
                                     'must_change_password' => true, 'is_active' => true])->save();

                        if (config('smofbar.onboarding') === 'email' && $row['email']) {
                            Password::sendResetLink(['email' => $row['email']]);    // link aktivasi
                        } else {
                            $credentials[] = [$row['nip'], $row['nama'], $plain];
                        }
                    } elseif ($user->trashed()) {
                        $user->restore();
                    }

                    $this->syncTeams($user, $row['tim'], $teams);
                }
            });
        }

        $batch->update([
            'status' => 'applied', 'applied_at' => now(),
            'credentials_path' => $credentials ? $this->storeCredentials($batch, $credentials) : null,
        ]);
        ActivityLogger::log('import.apply', $batch, ['new' => $batch->new_count, 'updated' => $batch->updated_count]);
    }

    /** Keanggotaan mengikuti CSV, tetapi peran admin TIDAK pernah dicabut oleh impor */
    private function syncTeams(User $user, array $codes, Collection $teams): void
    {
        $current = $user->teams()->get()->keyBy('code');
        foreach ($codes as $i => $code) {
            $id = $teams[$code];
            $current->has($code)
                ? $user->teams()->updateExistingPivot($id, ['is_primary' => $i === 0])
                : $user->teams()->attach($id, ['role' => 'member', 'is_primary' => $i === 0]);
        }
        $stale = $current->filter(fn ($t) => $t->pivot->role === 'member' && ! in_array($t->code, $codes))
            ->pluck('id');
        if ($stale->isNotEmpty()) $user->teams()->detach($stale);
    }

    private function storeCredentials(ImportBatch $batch, array $rows): string
    {
        $csv = "nip,nama,password_sementara\n" . collect($rows)->map(fn ($r) => implode(',', $r))->implode("\n");
        $path = "private/credentials/batch-{$batch->id}.enc";
        Storage::put($path, Crypt::encryptString($csv));       // password asli tidak disimpan di DB
        return $path;
    }

    private function rows(ImportBatch $batch): iterable
    {
        $csv = Reader::createFromPath(Storage::path($batch->file_path), 'r');
        $csv->setHeaderOffset(0);
        return $csv->getRecords();
    }

    private function normalize(array $r): array
    {
        $r = array_map(fn ($v) => trim((string) $v), $r);
        return [
            'nip' => $r['nip'] ?? '', 'nama' => $r['nama'] ?? '',
            'email' => ($r['email'] ?? '') !== '' ? strtolower($r['email']) : null,
            'jabatan' => $r['jabatan'] ?: null, 'golongan' => $r['golongan'] ?: null,
            'status' => strtolower($r['status'] ?? 'pns'), 'telepon' => $r['telepon'] ?: null,
            'tim' => array_values(array_filter(array_map('strtolower', explode(';', $r['tim'] ?? '')))),
        ];
    }

    private function validateRow(array $row, Collection $teams, array $seen): array
    {
        $e = [];
        if (! preg_match('/^[0-9A-Za-z\-]{5,30}$/', $row['nip'])) $e[] = 'NIP tidak valid';
        if (isset($seen[$row['nip']]))                             $e[] = 'NIP duplikat di file';
        if ($row['nama'] === '')                                   $e[] = 'Nama kosong';
        if (! in_array($row['status'], self::STATUSES, true))      $e[] = 'Status tidak dikenal';
        if ($row['email'] && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Email tidak valid';
        if ($row['email'] && Employee::where('email', $row['email'])->where('nip', '!=', $row['nip'])->exists())
            $e[] = 'Email sudah dipakai pegawai lain';
        if (! $row['tim'])                                         $e[] = 'Tim kosong';
        foreach ($row['tim'] as $code) if (! $teams->has($code))   $e[] = "Tim tidak dikenal: {$code}";
        return $e;
    }

    private function differs(Employee $e, array $r): bool
    {
        return $e->name !== $r['nama'] || $e->email !== $r['email'] || $e->position !== $r['jabatan']
            || $e->grade !== $r['golongan'] || $e->status !== $r['status'] || $e->phone !== $r['telepon']
            || ! $e->is_active;
    }
}
```

Unduh kredensial hanya sekali (dipanggil dari aksi Filament):

```php
public function downloadCredentials(ImportBatch $batch)
{
    abort_if(! $batch->credentials_path || $batch->credentials_downloaded_at, 410);
    $csv = Crypt::decryptString(Storage::get($batch->credentials_path));
    Storage::delete($batch->credentials_path);
    $batch->update(['credentials_downloaded_at' => now(), 'credentials_path' => null]);
    ActivityLogger::log('import.credentials_downloaded', $batch);
    return response($csv, 200, ['Content-Type' => 'text/csv',
        'Content-Disposition' => 'attachment; filename="kredensial-batch-'.$batch->id.'.csv"']);
}
```

### 8.3 Pengelolaan akun

```php
// app/Services/AccountService.php
class AccountService
{
    public function deactivate(User $user): void
    {
        $this->guardLastSuperAdmin($user);
        $user->update(['is_active' => false]);
        $user->employee?->update(['is_active' => false]);
        DB::table('sessions')->where('user_id', $user->id)->delete();   // keluarkan paksa
        $user->tokens()->delete();
        ActivityLogger::log('user.deactivate', $user);
    }

    public function resetPassword(User $user): string
    {
        $plain = Str::password(12, symbols: false);
        $user->update(['password' => $plain, 'must_change_password' => true,
                       'failed_attempts' => 0, 'locked_until' => null]);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        ActivityLogger::log('user.reset_password', $user);
        return $plain;                          // ditampilkan sekali ke Super Admin, tidak disimpan
    }

    public function setTeamAdmin(User $user, Team $team, bool $isAdmin): void
    {
        $user->teams()->syncWithoutDetaching([$team->id => ['role' => $isAdmin ? 'admin' : 'member']]);
        ActivityLogger::log($isAdmin ? 'team.admin_grant' : 'team.admin_revoke', $user, ['team' => $team->code]);
    }

    public function setSuperAdmin(User $user, bool $value): void
    {
        if (! $value) $this->guardLastSuperAdmin($user);
        $user->update(['is_super_admin' => $value]);
        ActivityLogger::log($value ? 'super.grant' : 'super.revoke', $user);
    }

    private function guardLastSuperAdmin(User $user): void
    {
        if ($user->is_super_admin && User::where('is_super_admin', true)->where('is_active', true)->count() <= 1) {
            abort(422, 'Tidak dapat menonaktifkan atau menurunkan Super Admin terakhir.');
        }
    }
}
```

Peninjauan pegawai yang tidak ada di CSV terbaru (`missing`): Super Admin memilih satu per satu mana yang dinonaktifkan lewat `deactivate()`.

### 8.4 Command darurat

```bash
php artisan make:command MakeSuperAdmin     # smofbar:make-super-admin {nip} {name} {email?}
php artisan make:command UnlockUser         # smofbar:unlock {nip}
php artisan make:command ResetUserPassword  # smofbar:reset-password {nip}
```

Ketiganya dijalankan lewat terminal server/cron cPanel dan **menjadi jalur pemulihan** bila Super Admin terkunci atau tidak ada lagi Super Admin aktif. `make-super-admin` membuat `employees` + `users` dengan password acak yang dicetak sekali di terminal dan wajib diganti saat login.

---

## 9. API Resource

```php
// app/Http/Resources/MeResource.php
class MeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'name'                 => $this->employee?->name,
            'nip'                  => $this->employee?->nip,
            'email'                => $this->email,
            'is_super_admin'       => $this->is_super_admin,
            'must_change_password' => $this->must_change_password,
            'can_access_admin'     => $this->canManageAnything(),
            'teams'                => $this->teams->map(fn ($t) => [
                'code' => $t->code, 'name' => $t->name,
                'role' => $t->pivot->role, 'is_primary' => (bool) $t->pivot->is_primary,
            ]),
        ];
    }
}

// app/Http/Resources/NewsResource.php   (LIST: ringan, tanpa summary)
class NewsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'url' => $this->url,
            'source' => $this->source, 'region' => $this->region,
            'category' => $this->whenLoaded('category', fn () => [
                'slug' => $this->category->slug, 'name' => $this->category->name]),
            'image_url' => $this->image_url,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}

// app/Http/Resources/NewsDetailResource.php
class NewsDetailResource extends NewsResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + ['summary' => $this->summary];
    }
}

// app/Http/Resources/EmployeeResource.php   (data pribadi hanya untuk Super Admin / Admin Tim SDM)
class EmployeeResource extends JsonResource
{
    public function toArray($request): array
    {
        $viewer = $request->user();
        $private = $viewer?->isAdminOfTeam('sdm');
        return [
            'id' => $this->id, 'name' => $this->name, 'position' => $this->position,
            'status' => $this->status,
            'teams' => $this->whenLoaded('user', fn () => $this->user?->teams->pluck('name')),
            'nip'   => $this->when($private, $this->nip),
            'email' => $this->when($private, $this->email),
            'phone' => $this->when($private, $this->phone),
        ];
    }
}

// app/Http/Resources/LinkResource.php
class LinkResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->only(['id', 'section', 'title', 'description', 'url', 'icon', 'badge']);
    }
}
```

---

## 10. Routes dan Controller

**Semua** rute konten membutuhkan login. Tidak ada endpoint konten yang publik.

```php
// routes/api.php
use App\Http\Controllers\Api\{AuthController, NewsController, LinkController,
                              PageController, EmployeeController, EvaluationController};

// Tanpa login
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Hanya jika AUTH_ONBOARDING=email
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1');
Route::post('/reset-password',  [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

// Wajib login
Route::middleware(['auth:sanctum', 'usable'])->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::put('/password', [AuthController::class, 'changePassword'])->name('password.change');

    // Konten (baca)
    Route::get('/pages', [PageController::class, 'index']);
    Route::get('/pages/{slug}', [PageController::class, 'show']);
    Route::get('/news', [NewsController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/news/archive', [NewsController::class, 'archive'])->middleware('throttle:30,1');
    Route::get('/news/{news}', [NewsController::class, 'show']);
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::post('/evaluations', [EvaluationController::class, 'store']);

    // Konten (tulis): dicek Policy per tim di dalam controller
    Route::apiResource('links', LinkController::class)->except(['index', 'show']);
});
```

Manajemen akun, impor, penunjukan Admin Tim, dan log aktivitas **tidak** dibuat sebagai REST. Semuanya ada di dashboard Filament (bagian 11) supaya permukaan API tetap kecil.

`NewsController` (disesuaikan agar memakai kolom ringan dan FULLTEXT):

```php
public function index(Request $request)
{
    $perPage = min((int) $request->integer('per_page', 9), 30);

    $query = News::query()
        ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
        ->with('category:id,slug,name')
        ->when($request->category, fn ($q, $c) => $q->whereHas('category', fn ($x) => $x->where('slug', $c)))
        ->when($request->q, fn ($q, $s) => $q->whereFullText('title', $s))
        ->orderByDesc('published_at');

    return NewsResource::collection($query->paginate($perPage));   // pagination bernomor seperti UI sekarang
}

public function archive(Request $request)
{
    $rows = NewsArchive::query()
        ->when($request->year, fn ($q, $y) => $q->whereYear('published_at', $y))
        ->when($request->q, fn ($q, $s) => $q->whereFullText('title', $s))
        ->orderByDesc('published_at')
        ->simplePaginate(min((int) $request->integer('per_page', 20), 50));
    return NewsResource::collection($rows);
}
```

`PageController@show` mengembalikan halaman beserta tautan per `section`, di-cache 10 menit dan di-invalidate saat konten diubah:

```php
public function show(string $slug)
{
    return Cache::remember("page:$slug", 600, function () use ($slug) {
        $page = Page::where('slug', $slug)->where('is_active', true)->with('team')->firstOrFail();
        $links = $page->team
            ? Link::where('team_id', $page->team_id)->where('is_active', true)->orderBy('sort_order')->get()
            : collect();
        return [
            'page'  => $page->only(['code', 'slug', 'title', 'subtitle']),
            'links' => LinkResource::collection($links)->groupBy('section'),
        ];
    });
}
```

---

## 11. Dashboard Admin (Filament)

Panel di `https://api.domainanda.go.id/admin`. Karena `SESSION_DOMAIN=.domainanda.go.id`, sesi login dari React ikut berlaku di panel (tidak perlu login dua kali).

| Resource / halaman | Siapa yang melihat | Pembatasan data |
|---|---|---|
| Pengguna (`UserResource`) | Super Admin | Semua. Aksi: nonaktifkan, aktifkan, reset password, buka kunci, tunjuk Admin Tim, jadikan Super Admin |
| Impor Pegawai (halaman khusus) | Super Admin | Unggah CSV, pratinjau, setujui, unduh kredensial sekali |
| Tim, Halaman | Super Admin | Semua |
| Log Aktivitas | Super Admin | Hanya baca |
| Tautan, Berita, Survei, Agenda, ZI, Slide, dst. | Admin Tim dan Super Admin | **Hanya data tim yang diadministrasi** |
| Pegawai, KJK, Teladan, PPNPN | Admin Tim SDM dan Super Admin | Tim `sdm` |

Pembatasan data di Filament memakai dua lapis: Policy (aksi) dan `getEloquentQuery()` (daftar yang tampil):

```php
// app/Filament/Concerns/ScopedToAdminTeams.php  (untuk resource yang punya kolom team_id, mis. Link)
trait ScopedToAdminTeams
{
    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();
        $user = auth()->user();
        if ($user->is_super_admin) return $q;
        return $q->whereIn('team_id', Team::whereIn('code', $user->adminTeamCodes())->pluck('id'));
    }
}

// Resource khusus Super Admin
public static function canViewAny(): bool { return auth()->user()?->is_super_admin ?? false; }

// Pilihan tim pada form dibatasi
Forms\Components\Select::make('team_id')
    ->options(fn () => auth()->user()->is_super_admin
        ? Team::pluck('name', 'id')
        : Team::whereIn('code', auth()->user()->adminTeamCodes())->pluck('name', 'id'))
    ->required();
```

Untuk model dengan tim pemilik tetap (mis. `News` milik `nerwilis`), cukup tampilkan resource-nya hanya bila `auth()->user()->isAdminOfTeam('nerwilis')`:

```php
public static function canViewAny(): bool { return auth()->user()->isAdminOfTeam('nerwilis'); }
```

Setiap Create, Update, dan Delete dari Filament juga memanggil `ActivityLogger` (lewat Observer model atau hook `afterSave`).

---

## 12. Sinkronisasi Berita (Pengganti `fetch-nerwilis-news.mjs`)

```bash
php artisan make:command SyncNerwilisNews     # news:sync
php artisan make:command ImportNerwilisJson   # impor sekali dari public/data/nerwilis-news.json
```

```php
// app/Console/Commands/SyncNerwilisNews.php
protected $signature = 'news:sync';

public function handle(NewsFetcher $fetcher): int
{
    $log = NewsSyncLog::create(['started_at' => now(), 'trigger' => 'schedule']);
    try {
        $items = $fetcher->fetch();     // Google News RSS + portal regional + Mongabay, difilter wilayah Bangka Barat
        $inserted = 0;

        foreach (array_chunk($items, 100) as $chunk) {
            $rows = array_map(fn ($i) => [
                'news_category_id' => $i['category_id'] ?? null,
                'title'        => mb_substr($i['title'], 0, 300),
                'url'          => $i['url'],
                'url_hash'     => hash('sha256', $i['url']),
                'title_hash'   => hash('sha256', Str::of($i['title'])->lower()->squish()),
                'source'       => $i['source'],
                'region'       => $i['region'] ?? null,
                'summary'      => $i['summary'] ?? null,
                'published_at' => $i['published_at'],
                'fetched_at'   => now(), 'created_at' => now(), 'updated_at' => now(),
            ], $chunk);
            $inserted += News::insertOrIgnore($rows);        // dedup lewat UNIQUE(url_hash)
        }

        $log->update(['fetched' => count($items), 'inserted' => $inserted,
                      'skipped' => count($items) - $inserted, 'status' => 'success', 'finished_at' => now()]);
    } catch (\Throwable $e) {
        $log->update(['status' => 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
        return self::FAILURE;
    }
    return self::SUCCESS;
}
```

Kata kunci wilayah (Mentok/Muntok, Parittiga, Simpang Teritip, Jebus, Kelapa, Tempilang, Tanjungkalian, Tanjungular) dipindahkan ke class `NewsFetcher` dengan logika yang sama seperti skrip Node.

---

## 13. Strategi Arsip dan Retensi

Arsip bertujuan menjaga tabel utama **kecil dan cepat**, bukan menghemat disk (lihat bagian 14).

| Data | Aktif | Arsip | Hapus permanen |
|---|---|---|---|
| `news` | 12 bulan terakhir | pindah ke `news_archives` | > 5 tahun (opsional) |
| `news_sync_logs` | 90 hari | tidak | > 90 hari |
| `activity_logs` | 6 bulan | ekspor `.jsonl.gz` ke storage | > 24 bulan |
| `import_batches` | 24 bulan | tidak | > 24 bulan (file CSV dihapus lebih cepat, lihat di bawah) |
| File CSV impor dan kredensial | hingga diunduh | tidak | kredensial 24 jam, CSV 30 hari |
| `sessions` | sesi aktif | tidak | dibersihkan otomatis oleh Laravel |
| `employees`, `users` | `is_active = 1` | nonaktif + soft delete | sesuai kebijakan kepegawaian |
| `discipline_records`, `ppnpn_evaluations`, `evaluation_responses` | tetap di tabel | tidak perlu | sesuai kebijakan |

### 13.1 Command arsip berita

```php
// app/Console/Commands/ArchiveOldNews.php
protected $signature = 'news:archive {--months=12} {--chunk=500}';

public function handle(): int
{
    $cutoff = now()->subMonths((int) $this->option('months'));
    $chunk  = (int) $this->option('chunk');
    $moved  = 0;

    do {
        $ids = News::where('published_at', '<', $cutoff)->orderBy('id')->limit($chunk)->pluck('id');
        if ($ids->isEmpty()) break;

        DB::transaction(function () use ($ids, &$moved) {
            DB::statement(
                'INSERT IGNORE INTO news_archives
                   (id, news_category_id, title, url, url_hash, title_hash, source, region,
                    summary, image_url, published_at, fetched_at, created_at, updated_at, archived_at)
                 SELECT id, news_category_id, title, url, url_hash, title_hash, source, region,
                        summary, image_url, published_at, fetched_at, created_at, updated_at, NOW()
                 FROM news WHERE id IN (' . $ids->implode(',') . ')'
            );
            $moved += News::whereIn('id', $ids)->delete();
        });
        usleep(200_000);        // jeda agar CPU shared hosting tidak terbebani
    } while (true);

    $this->info("Diarsipkan: {$moved} berita");
    return self::SUCCESS;
}
```

### 13.2 Ekspor ke file (opsional, untuk data sangat lama)

```php
// storage/app/archives/news-2025.jsonl.gz
NewsArchive::whereYear('published_at', 2025)->cursor()->each(
    fn ($row) => gzwrite($gz, json_encode($row->toArray(), JSON_UNESCAPED_UNICODE) . "\n")
);
```

Gunakan `cursor()` atau `chunkById()`, jangan `get()`.

### 13.3 Penjadwalan

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('news:sync')->dailyAt('07:00')->withoutOverlapping();        // 07:00 WIB
Schedule::command('news:archive --months=12')->monthlyOn(1, '02:00')->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->daily();

Schedule::call(function () {
    DB::table('news_sync_logs')->where('started_at', '<', now()->subDays(90))->delete();
    // file kredensial yang tidak pernah diunduh: hapus setelah 24 jam
    ImportBatch::whereNotNull('credentials_path')->where('applied_at', '<', now()->subDay())
        ->each(fn ($b) => tap($b->credentials_path, fn ($p) => Storage::delete($p)) && $b->update(['credentials_path' => null]));
})->daily();

Schedule::call(fn () => DB::table('activity_logs')->where('created_at', '<', now()->subMonths(24))->delete())->monthly();
```

Satu cron cPanel cukup:

```
* * * * * /usr/local/bin/php /home/cpuser/smofbar-api/artisan schedule:run >> /dev/null 2>&1
```

---

## 14. Perkiraan Konsumsi Resource

Angka di bawah adalah estimasi kasar untuk perencanaan, bukan hasil pengukuran. Ukur ulang setelah data nyata masuk:

```sql
SELECT table_name, ROUND((data_length+index_length)/1024/1024, 2) AS mb
FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY mb DESC;
```

### 14.1 Penyimpanan database

Asumsi: 1 baris berita sekitar 1,5 KB termasuk indeks, 20 sampai 40 berita baru per hari setelah filter wilayah. Jumlah pegawai satu satker kabupaten umumnya puluhan sampai ratusan orang.

| Data | Volume | Perkiraan ukuran |
|---|---|---|
| `news` (12 bulan aktif) | ~7.000 sampai 15.000 baris | 10 sampai 25 MB |
| `news_archives` (tambahan per tahun) | ~7.000 sampai 15.000 baris | 10 sampai 25 MB/tahun |
| `activity_logs` (termasuk log login) | ~200 sampai 1.000 baris/hari | 5 sampai 30 MB/tahun |
| `employees`, `users`, `team_user`, `import_batches` | puluhan sampai ratusan baris | di bawah 1 MB |
| `sessions` | satu baris per sesi aktif | di bawah 1 MB |
| Konten (tautan, survei, slide, ZI, agenda) | ratusan baris | di bawah 2 MB |
| SDM (KJK, teladan, PPNPN) | ratusan sampai ribuan baris | di bawah 5 MB |
| **Total tahun pertama** | | **sekitar 30 sampai 100 MB** |

Kesimpulan: kuota MySQL hosting biasa lebih dari cukup. Pindah ke storage file bila nanti menyimpan gambar berita sendiri.

### 14.2 CPU, RAM, dan request

| Pekerjaan | Frekuensi | Beban | Mitigasi |
|---|---|---|---|
| `news:sync` | 1x/hari | Sedang sesaat | `withoutOverlapping`, timeout per sumber 10 detik |
| `news:archive` | 1x/bulan | Rendah sampai sedang | Chunk 500 + jeda + transaksi |
| Impor CSV pegawai | Jarang | Sedang sesaat (hash password) | Chunk 100; `Hash` bcrypt cost default cukup, jangan dinaikkan di shared hosting |
| `POST /api/login` | Pagi hari | Sedang (bcrypt) | Rate limit; beban kecil karena pengguna terbatas |
| `GET /api/news` | Paling sering | Rendah | Index komposit, FULLTEXT, kolom seperlunya |
| `GET /api/pages/{slug}` | Sering | Sangat rendah | Cache 10 menit |
| `schedule:run` | Tiap menit | Sangat rendah | Hanya mengecek jadwal |

Praktik penghematan:

```bash
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan filament:optimize                  # cache komponen Filament
composer install --no-dev --optimize-autoloader
```

- Batasi `per_page` dan jangan `->get()` seluruh tabel besar.
- Gunakan `chunkById()` atau `cursor()` untuk proses massal.
- Hapus cache halaman terkait setiap konten diubah: `Cache::forget("page:$slug")`.
- `CACHE_STORE=file` (Redis biasanya tidak ada di cPanel).
- `LOG_CHANNEL=daily` dengan `LOG_DAILY_DAYS=14`.

### 14.3 Backup

- Aktifkan cPanel Backup atau jadwalkan `mysqldump` harian ke luar server:
  `0 1 * * * mysqldump -u cpuser_smofbar -p'***' cpuser_smofbar | gzip > ~/backups/smofbar-$(date +\%F).sql.gz`
- Simpan 14 sampai 30 backup terakhir (`find ~/backups -mtime +30 -delete`).
- Backup berisi data pegawai: simpan dengan akses terbatas.

---

## 15. Perubahan di Frontend (React)

### 15.1 Helper API (cookie + CSRF)

```ts
// src/lib/api.ts
const API = import.meta.env.VITE_API_URL;
let csrfReady = false;

function xsrf(): string {
  const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : '';
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase();
  if (method !== 'GET' && !csrfReady) {
    await fetch(`${API}/sanctum/csrf-cookie`, { credentials: 'include' });
    csrfReady = true;
  }
  const res = await fetch(`${API}${path}`, {
    ...init,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': xsrf(),
      ...(init.headers ?? {}),
    },
  });
  if (res.status === 401) window.dispatchEvent(new Event('smofbar:unauthenticated'));
  if (res.status === 423) window.dispatchEvent(new Event('smofbar:password-required'));
  if (!res.ok) throw await res.json().catch(() => ({ message: res.statusText }));
  return res.status === 204 ? (undefined as T) : res.json();
}
```

### 15.2 Gerbang login

1. Tambah `PageId`: `login` dan `ganti-password` ke `src/types/smofbar.ts` dan `PAGE_REGISTRY`.
2. Buat hook `useAuth` yang memanggil `GET /api/me` saat aplikasi dimuat dan menyimpan `user`.
3. Di `App.tsx`:
   - `loading`: tampilkan layar pemuatan (jangan sempat menampilkan Beranda).
   - `user == null`: render **LoginPage** saja, tanpa Navbar.
   - `user.must_change_password`: render halaman ganti password.
   - selain itu: render portal seperti sekarang.
4. Navbar: tampilkan nama pengguna, tombol Keluar, dan menu **Dashboard Admin** (tautan ke `${VITE_API_URL}/admin`) bila `user.can_access_admin`.
5. Dengarkan event `smofbar:unauthenticated` untuk kembali ke LoginPage saat sesi habis.

### 15.3 Catatan keamanan penting

**Gerbang login di React saja tidak melindungi data.** Isi `portalData.ts`, `sektoralData.ts`, `reformasiBirokrasiData.ts`, `produksiData.ts`, `ptiData.ts`, dan `public/data/nerwilis-news.json` ikut terbundel ke file JS atau diunduh publik, sehingga siapa pun bisa membacanya tanpa login. Agar portal benar-benar internal:

- Pindahkan data tautan dan konten ke database dan layani lewat API yang wajib login.
- Hapus `public/data/nerwilis-news.json` dari repo publik setelah berita pindah ke API.
- Bundle React hanya berisi kerangka UI, tanpa URL internal.
- Tautan Google Drive atau spreadsheet yang di-embed tetap bisa dibuka siapa pun yang tahu URL-nya bila izin berbagi di Google tidak dibatasi. Atur izin di sisi Google (hanya akun `@bps.go.id`), bukan hanya mengandalkan login portal.

Selama migrasi data belum selesai, login hanya berfungsi sebagai tampilan.

`.env` frontend:

```env
VITE_API_URL=https://api.domainanda.go.id
```

---

## 16. Checklist Deploy di cPanel

- [ ] PHP 8.2+ aktif (Select PHP Version), ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `xml`, `intl`, `zip`, `gd`
- [ ] Buat database dan user lewat **MySQL Databases**, beri semua privilege
- [ ] Subdomain `api.` mengarah ke folder `public` milik Laravel (bukan project penuh di `public_html`)
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] Isi `.env` produksi, `php artisan key:generate`, `php artisan migrate --seed --force`
- [ ] Buat Super Admin pertama (`smofbar:make-super-admin`), buat satu lagi sebagai cadangan
- [ ] `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE=true`, `SANCTUM_STATEFUL_DOMAINS`, CORS dengan `supports_credentials` sudah sesuai
- [ ] HTTPS aktif di `app.` dan `api.` (AutoSSL). Cookie sesi tidak akan terkirim tanpa HTTPS
- [ ] Jika `AUTH_ONBOARDING=email`: SMTP diuji, endpoint reset password dan halaman reset di React tersedia
- [ ] Izin folder `storage` dan `bootstrap/cache` dapat ditulis (775); folder `storage/app/private` tidak terbuka dari web
- [ ] Cron `schedule:run` tiap menit
- [ ] Backup database harian dan uji pemulihan
- [ ] `php artisan filament:optimize`, `config:cache`, `route:cache`
- [ ] Masukkan folder backend ke daftar file terproteksi di `sync-upstream-prod.yml` bila satu repo

---

## 17. Urutan Implementasi

1. Migrasi inti + seeder + command `make-super-admin`.
2. Login (cookie), ganti password, middleware `usable`, LoginPage dan gerbang di React.
3. Panel Filament: Pengguna, Impor Pegawai (pratinjau + setujui + kredensial sekali), Log Aktivitas.
4. Penunjukan Admin Tim + `TeamContentPolicy` + scope per tim.
5. Berita: tabel `news`, `news:sync`, `ImportNerwilisJson`, sambungkan ke `HarianEkonomiNeracaSection`, lalu hapus JSON publik.
6. Tabel `pages` + `links` untuk Subbagian Umum, lalu halaman lain bertahap (sambil menghapus data statis dari bundle).
7. Arsip berita (`news_archives` + `news:archive` + jadwal).
8. SDM (KJK, teladan, PPNPN) dengan pembatasan Admin Tim SDM.
9. Evaluasi SMOFBAR dan pengayaan log aktivitas.
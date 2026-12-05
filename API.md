# SMOFBAR REST API Documentation

Dokumentasi kontrak API backend SMOFBAR (BPS Kabupaten Bangka Barat) untuk integrasi ke frontend **React SPA** (portal pegawai & dashboard admin).

---

## 1. Gambaran Umum & Autentikasi (Sanctum SPA Cookie)

- **Base URL (Lokal)**: `http://localhost:8000`
- **Base URL (Produksi)**: `https://api.domainanda.go.id`
- **Prefix API**: `/api`
- **Mekanisme Auth**: Cookie sesi `HttpOnly` (Laravel Sanctum SPA) — **bukan** Bearer token di `localStorage`.
- **Semua endpoint konten wajib login** (`auth:sanctum` + `usable`), kecuali `/api/login`, `/api/forgot-password`, dan `/api/reset-password`.

### Alur Login & CSRF (Wajib di React)

1. Saat aplikasi dimuat, panggil `GET /api/me` dengan `credentials: 'include'`.
   - `401` → arahkan ke halaman **Login**.
   - `200` dengan `data.must_change_password === true` → arahkan paksa ke halaman **Ganti Password**.
   - `200` dengan `data.must_change_password === false` → masuk portal. Tampilkan menu **Dashboard Admin** jika `data.can_access_admin === true`.
2. Sebelum request mutasi pertama (`POST`, `PUT`, `PATCH`, `DELETE`), panggil `GET /sanctum/csrf-cookie` dengan `credentials: 'include'`.
3. Kirim header `X-XSRF-TOKEN` (nilai cookie `XSRF-TOKEN` yang sudah di-`decodeURIComponent`) pada setiap request mutasi.

### Kode Status Penting

| HTTP | Arti | Aksi di Frontend |
|---|---|---|
| `200` / `201` / `204` | Berhasil | Proses data / selesai |
| `401` | Belum login atau sesi mutlak (8 jam) habis | Redirect ke halaman Login |
| `403` | Tidak punya izin tim / akun dinonaktifkan | Tampilkan pesan akses ditolak |
| `409` | Konflik (mis. angket sudah diisi / batch CSV sudah diterapkan) | Tampilkan pesan dari `message` |
| `410` | File kredensial CSV sudah pernah diunduh atau kedaluwarsa | Nonaktifkan tombol unduh |
| `422` | Validasi gagal / kredensial salah / tidak boleh hapus Super Admin terakhir | Tampilkan `message` & `errors` |
| `423` | Akun terkunci sementara (saat login) **atau** wajib ganti password (`code: "password_change_required"`) | Jika sedang login: tampilkan pesan; jika sudah login: redirect ke halaman Ganti Password |
| `429` | Terlalu banyak percobaan (rate limit) | Tampilkan pesan tunggu sebentar |

### Helper Fetch React (`src/lib/api.ts`)

```ts
const API = import.meta.env.VITE_API_URL; // contoh: http://localhost:8000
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

  const isFormData = init.body instanceof FormData;
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-XSRF-TOKEN': xsrf(),
    ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
    ...((init.headers as Record<string, string>) ?? {}),
  };

  const res = await fetch(`${API}${path}`, {
    ...init,
    credentials: 'include',
    headers,
  });

  if (res.status === 401) window.dispatchEvent(new Event('smofbar:unauthenticated'));
  if (res.status === 423) {
    const body = await res.clone().json().catch(() => ({}));
    if (body?.code === 'password_change_required') {
      window.dispatchEvent(new Event('smofbar:password-required'));
    }
  }

  if (!res.ok) throw await res.json().catch(() => ({ message: res.statusText }));
  return res.status === 204 ? (undefined as T) : res.json();
}
```

---

## 2. Autentikasi & Password

### `POST /api/login`
Login menggunakan **NIP atau email dinas**. Rate limit: 5/menit per login, 10/menit per IP.

**Request Body:**
```json
{
  "login": "199001012015011001",
  "password": "Password1234"
}
```

**Response `200 OK`:**
```json
{
  "data": {
    "id": 1,
    "name": "Budi Santoso",
    "nip": "199001012015011001",
    "email": "budi@bps.go.id",
    "is_super_admin": true,
    "must_change_password": false,
    "can_access_admin": true,
    "teams": [
      { "code": "umum", "name": "Subbagian Umum", "role": "admin", "is_primary": true }
    ]
  }
}
```

### `GET /api/me`
Mengambil profil pengguna yang sedang login (format sama seperti response `/api/login`).

### `POST /api/logout`
Mengakhiri sesi aktif. Response: `204 No Content`.

### `PUT /api/password`
Mengganti password (wajib saat `must_change_password = true`). Menghapus sesi lain milik akun ini.

**Request Body:**
```json
{
  "current_password": "TempPassword123",
  "password": "NewPassword2026",
  "password_confirmation": "NewPassword2026"
}
```
Aturan password baru: minimal 10 karakter, mengandung huruf dan angka, berbeda dari password lama. Response: `204 No Content`.

### `POST /api/forgot-password` & `POST /api/reset-password`
Hanya aktif jika `AUTH_ONBOARDING=email` di `.env` (mengembalikan `404` pada mode `temp_password`).
- `POST /api/forgot-password`: `{ "email": "budi@bps.go.id" }`
- `POST /api/reset-password`: `{ "token": "...", "email": "...", "password": "...", "password_confirmation": "..." }`

---

## 3. Portal Pegawai (Baca & Isi Angket)

Semua endpoint di bawah memerlukan login dan `must_change_password = false`.

| Method | Endpoint | Query Params / Body | Keterangan |
|---|---|---|---|
| `GET` | `/api/pages` | — | Daftar halaman aktif terurut (`code`, `slug`, `title`, `subtitle`, `in_more_menu`, `sort_order`) |
| `GET` | `/api/pages/{slug}` | — | Detail halaman + tautan aktif dikelompokkan per `section` (di-cache 10 menit) |
| `GET` | `/api/news` | `category` (slug), `q`, `per_page` (max 30), `page` | Daftar berita Nerwilis aktif (paginasi bernomor) |
| `GET` | `/api/news/archive` | `year`, `q`, `per_page` (max 50), `page` | Arsip berita lama (`simplePaginate`) |
| `GET` | `/api/news/{news}` | — | Detail berita lengkap termasuk `summary` |
| `GET` | `/api/employees` | `team` (code), `status`, `q`, `per_page` (max 100) | Direktori pegawai aktif. Field `nip`, `email`, `phone` **hanya muncul** untuk Super Admin & Admin Tim `sdm` |
| `GET` | `/api/slides` | `context` (`potret`, `distribusi_dokumentasi`, `distribusi_inflasi`), `all=1` | Daftar slide aktif |
| `GET` | `/api/production/pillars` | — | Daftar pilar produksi beserta `surveys` |
| `GET` | `/api/sektoral` | — | Gabungan `{ agendas, modules, bimtek_archives }` |
| `GET` | `/api/zi/pillars` | `year` | Daftar pilar ZI beserta `evidences` |
| `GET` | `/api/partners` | `district`, `q`, `per_page` (max 100) | Daftar mitra lapangan (paginasi) |
| `GET` | `/api/hr/awards` | — | Daftar pegawai teladan |
| `GET` | `/api/evaluations/periods` | — | Daftar periode evaluasi SMOFBAR |
| `POST` | `/api/evaluations` | `{ evaluation_period_id, access, display, ease, editing, features, comment? }` | Kirim angket evaluasi (nilai 1–5, 1x per periode per user) |

### Contoh Response `GET /api/pages/{slug}`
```json
{
  "page": {
    "code": "01",
    "slug": "subbagian-umum",
    "title": "Subbagian Umum",
    "subtitle": "Layanan administrasi dan persuratan"
  },
  "links": {
    "layanan": [
      {
        "id": 1,
        "section": "layanan",
        "title": "Srikandi",
        "description": "Tata naskah dinas elektronik",
        "url": "https://srikandi.arsip.go.id",
        "icon": "mail",
        "badge": "Utama"
      }
    ]
  }
}
```

---

## 4. Dashboard Admin Tim (CRUD Konten Per Tim)

Hak akses dicek di server melalui `TeamContentPolicy`. Di frontend React, gunakan `user.is_super_admin` dan daftar tim dengan `role === 'admin'` pada `user.teams` untuk menentukan menu apa saja yang ditampilkan.

| Modul | Tim Pemilik | Endpoint |
|---|---|---|
| **Tautan** | Sesuai `team_id` | `GET /api/links?team_id=`, `POST /api/links`, `PUT /api/links/{link}`, `DELETE /api/links/{link}` |
| **Berita Nerwilis** | `nerwilis` | `POST /api/news`, `PUT /api/news/{news}`, `DELETE /api/news/{news}` |
| **Slide** | `potret` → `humas`; `distribusi_*` → `distribusi` | `POST /api/slides`, `PUT /api/slides/{slide}`, `DELETE /api/slides/{slide}` |
| **Produksi** | `produksi` | `POST/PUT/DELETE /api/production/pillars/{pillar?}`, `POST/PUT/DELETE /api/production/surveys/{survey?}` |
| **Sektoral (PSS)** | `pss` | `POST/PUT/DELETE /api/sektoral/agendas/{agenda?}`, `POST/PUT/DELETE /api/sektoral/modules/{module?}`, `POST/DELETE /api/sektoral/bimtek/{bimtek?}` |
| **RB & ZI** | `rb` | `POST/DELETE /api/zi/pillars/{pillar?}`, `POST/PUT/DELETE /api/zi/evidences/{evidence?}` |
| **Mitra Lapangan** | `lapangan` | `POST /api/partners`, `PUT /api/partners/{partner}`, `DELETE /api/partners/{partner}` |
| **SDM (KJK, Teladan, PPNPN)** | `sdm` | `GET/POST/DELETE /api/hr/discipline/{record?}`, `POST/DELETE /api/hr/awards/{award?}`, `GET/POST/DELETE /api/hr/ppnpn/{evaluation?}` |
| **Evaluasi SMOFBAR** | `evaluasi` | `POST/PUT/DELETE /api/evaluations/periods/{period?}`, `GET /api/evaluations/responses?evaluation_period_id=` |

### Payload Penting Konten Tim

- **`POST /api/links`**:
  ```json
  {
    "team_id": 1,
    "section": "layanan",
    "title": "Portal Keuangan",
    "description": "Opsional",
    "url": "https://example.go.id",
    "icon": "banknotes",
    "badge": "Baru",
    "sort_order": 1,
    "is_active": true
  }
  ```
  *(Catatan: `team_id` tidak dapat diubah lewat `PUT /api/links/{link}`.)*

- **`POST /api/news`**:
  ```json
  {
    "news_category_id": 1,
    "title": "Inflasi Bangka Barat Terkendali",
    "url": "https://contoh.id/berita-1",
    "source": "Bangka Pos",
    "region": "Mentok",
    "summary": "Ringkasan berita...",
    "image_url": "https://contoh.id/img.jpg",
    "published_at": "2026-12-05T08:00:00+07:00"
  }
  ```

- **`POST /api/hr/discipline`**:
  ```json
  {
    "employee_id": 12,
    "period": "2026-12-01",
    "type": "terlambat",
    "minutes": 15,
    "notes": "Terlambat apel pagi"
  }
  ```
  Nilai `type`: `terlambat` | `tidak_hadir` | `pulang_cepat` | `lainnya`.

- **`POST /api/hr/ppnpn`**:
  ```json
  {
    "employee_id": 15,
    "year": 2026,
    "semester": 2,
    "scores": { "disiplin": 90, "kinerja": 88, "kerjasama": 92 },
    "final_score": 90.0,
    "notes": "Sangat baik"
  }
  ```

---

## 5. Dashboard Super Admin (`/api/admin/*`)

Hanya dapat diakses jika `user.is_super_admin === true` (selain itu `403`).

### 5.1 Manajemen Pengguna (Ketua Tim & Anggota Tim)

| Method | Endpoint | Body | Keterangan |
|---|---|---|---|
| `GET` | `/api/admin/users` | Query: `q`, `is_active` (`0`/`1`), `team` (code), `role` (`admin`/`member`), `per_page` | Daftar seluruh pengguna beserta `employee` dan `teams` |
| `POST` | `/api/admin/users` | `{ nip, name, email?, position?, grade?, status?, phone?, is_super_admin?, teams?: [{ team_id, role, is_primary? }] }` | Buat akun pegawai (Ketua Tim `role: "admin"` atau Anggota `role: "member"`) satuan + kembalikan `temporary_password` sekali |
| `GET` | `/api/admin/users/{user}` | — | Detail satu akun |
| `PUT` | `/api/admin/users/{user}` | `{ nip?, name?, email?, position?, grade?, status?, phone?, teams?: [...] }` | Ubah profil pegawai dan/atau keanggotaan tim |
| `POST` | `/api/admin/users/{user}/deactivate` | — | Nonaktifkan akun & pegawai, cabut semua sesi/token (ditolak `422` jika Super Admin terakhir) |
| `POST` | `/api/admin/users/{user}/activate` | — | Aktifkan kembali akun & buka kunci |
| `POST` | `/api/admin/users/{user}/unlock` | — | Buka kunci sementara akibat salah password |
| `POST` | `/api/admin/users/{user}/reset-password` | — | Reset password ke acak (12 karakter), keluarkan semua sesi, kembalikan `temporary_password` **sekali** |
| `PUT` | `/api/admin/users/{user}/team-admin` | `{ "team_id": 2, "is_admin": true }` | Tunjuk atau cabut peran Ketua Tim / Admin Tim |
| `PUT` | `/api/admin/users/{user}/super-admin` | `{ "is_super_admin": true }` | Promosikan atau turunkan Super Admin (ditolak `422` jika Super Admin terakhir) |

**Contoh Response `POST /api/admin/users/{user}/reset-password`:**
```json
{
  "message": "Password berhasil direset. Catat password sementara berikut (hanya ditampilkan sekali).",
  "temporary_password": "aB3dE6gH9jK2"
}
```

### 5.2 Impor Pegawai (CSV 2 Tahap)

Header CSV wajib: `nip,nama,email,jabatan,golongan,status,tim,telepon`
(`tim` dipisah `;`, tim pertama jadi tim utama; `status`: `pns`, `pppk`, `ppnpn`, `tenaga_ahli`).

| Method | Endpoint | Body / Response | Keterangan |
|---|---|---|---|
| `GET` | `/api/admin/imports` | Paginated JSON | Riwayat batch impor |
| `POST` | `/api/admin/imports` | `multipart/form-data` field `file` (`.csv`, max 5MB) | **Tahap 1**: Unggah CSV & pratinjau validasi tanpa menulis data pegawai |
| `GET` | `/api/admin/imports/{batch}` | JSON detail (`errors`, `missing`, `has_credentials`) | Lihat detail pratinjau / hasil batch |
| `POST` | `/api/admin/imports/{batch}/apply` | — | **Tahap 2**: Terapkan ke database (diblokir `422` jika `error_count > 0`) |
| `GET` | `/api/admin/imports/{batch}/credentials` | `text/csv` download | Unduh file `kredensial-batch-{id}.csv` **hanya 1 kali**, lalu file dihapus dari server |

**Contoh Unggah CSV dari React:**
```ts
const form = new FormData();
form.append('file', csvFile);
const { batch, summary } = await api('/api/admin/imports', {
  method: 'POST',
  body: form,
});
```

**Contoh Unduh Kredensial (1x):**
```ts
window.location.href = `${import.meta.env.VITE_API_URL}/api/admin/imports/${batchId}/credentials`;
```

### 5.3 Manajemen Tim Kerja (Ketua & Anggota), Halaman, dan Log Aktivitas

| Method | Endpoint | Keterangan |
|---|---|---|
| `GET` | `/api/admin/teams` | Daftar semua tim beserta `users_count` dan `admins_count` |
| `POST` | `/api/admin/teams` | Tambah tim (`code`, `name`, `sort_order`) |
| `PUT` | `/api/admin/teams/{team}` | Ubah tim |
| `DELETE` | `/api/admin/teams/{team}` | Hapus tim |
| `GET` | `/api/admin/teams/{team}/members` | Daftar **Ketua Tim** (`role: "admin"`) dan **Anggota Tim** (`role: "member"`) pada tim tersebut |
| `POST` | `/api/admin/teams/{team}/members` | Tambah / ubah peran anggota tim (`{ user_id, role: "admin"\|"member", is_primary?: bool }`) |
| `DELETE` | `/api/admin/teams/{team}/members/{user}` | Keluarkan user dari tim kerja |
| `GET` | `/api/admin/pages` | Daftar semua halaman (termasuk nonaktif) + relasi `team` |
| `POST` | `/api/admin/pages` | Tambah halaman (`code` 2 char, `slug`, `title`, `subtitle`, `team_id`, `in_more_menu`, `is_active`, `sort_order`) |
| `PUT` | `/api/admin/pages/{page}` | Ubah halaman (cache `page:{slug}` otomatis dihapus) |
| `DELETE` | `/api/admin/pages/{page}` | Hapus halaman |
| `GET` | `/api/admin/activity-logs` | Log aktivitas read-only (query: `action`, `user_id`, `per_page`, `page`) |

---

## 6. Matriks Visibilitas Menu di React

Gunakan data dari `GET /api/me`:

```ts
const isSuperAdmin = user.is_super_admin;
const isTeamAdmin = (code: string) =>
  isSuperAdmin || user.teams.some((t) => t.code === code && t.role === 'admin');
```

- **Menu Administrasi (Pengguna, Impor CSV, Tim, Halaman, Log Aktivitas)**: tampilkan jika `isSuperAdmin`.
- **Menu Kelola Tautan**: tampilkan jika `user.can_access_admin`.
- **Menu Kelola Berita**: `isTeamAdmin('nerwilis')`.
- **Menu Kelola Slide**: `isTeamAdmin('humas') || isTeamAdmin('distribusi')`.
- **Menu Kelola Produksi**: `isTeamAdmin('produksi')`.
- **Menu Kelola Sektoral (PSS)**: `isTeamAdmin('pss')`.
- **Menu Kelola RB & ZI**: `isTeamAdmin('rb')`.
- **Menu Kelola Mitra**: `isTeamAdmin('lapangan')`.
- **Menu Kelola SDM (KJK, Teladan, PPNPN) + Data Pribadi Pegawai**: `isTeamAdmin('sdm')`.
- **Menu Kelola Evaluasi & Responden**: `isTeamAdmin('evaluasi')`.

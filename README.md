# Mixasian Social Media

Aplikasi manajemen, penjadwalan, dan otomatisasi publikasi konten media sosial berbasis agency untuk **Facebook Page** dan **Instagram** melalui **Meta Graph API**.

Dibangun menggunakan **Laravel 13**, **Inertia.js v3**, **React 19**, **TypeScript**, dan **Tailwind CSS v4**.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tech Stack](#tech-stack)
- [Struktur Proyek](#struktur-proyek)
- [Prasyarat](#prasyarat)
- [Instalasi & Menjalankan Lokal](#instalasi--menjalankan-lokal)
    - [Opsi A: Lokal (PHP / Laragon + pnpm)](#opsi-a-lokal-php--laragon--pnpm)
    - [Opsi B: Docker Compose (PostgreSQL + Worker)](#opsi-b-docker-compose-postgresql--worker)
- [Membuat Akun Admin](#membuat-akun-admin)
- [Konfigurasi Environment (`.env`)](#konfigurasi-environment-env)
- [Format & Batas Upload Media](#format--batas-upload-media)
- [Queue Worker & Scheduler](#queue-worker--scheduler)
- [Integrasi Meta & Akses Media Publik](#integrasi-meta--akses-media-publik)
- [Perintah Artisan & Route Utama](#perintah-artisan--route-utama)
- [Pengujian & Quality Check](#pengujian--quality-check)
- [Deployment & Catatan Keamanan](#deployment--catatan-keamanan)
- [Dokumentasi Terkait](#dokumentasi-terkait)

---

## Fitur Utama

### Manajemen Klien & Workspace

- Daftar klien dengan pencarian, filter status (`active` / `inactive`), dan ringkasan koneksi Meta (`/clients`).
- Workspace per klien (`/clients/{client}`) dengan 5 tab utama:
    - **Publish** — agenda jadwal mingguan/bulanan (tampilan `list` atau `schedule`), daftar draft belum terjadwal, dan penjadwalan slot waktu.
    - **Content** — manajemen draft konten, upload media, preview detail konten, hapus konten, bersihkan semua konten (Admin), dan generator konten uji (khusus `local`).
    - **Detail** — informasi klien, status aktif/nonaktif, serta pengaturan slot jadwal mingguan per hari (maksimal 22 jam/hari).
    - **Meta** (Admin) — koneksi OAuth Facebook Login for Business, pemilihan pasangan Facebook Page & Instagram Account, pengecekan validitas token, dan disconnect akun.
    - **Insight** — ringkasan performa publikasi tersimpan dengan filter rentang waktu (`7`, `30`, `90`, `all` hari) dan platform (`all`, `instagram`, `facebook`).

### Manajemen Tim & Hak Akses (RBAC)

- Dua peran pengguna (`App\UserRole`): **`admin`** dan **`team`**.
- **Admin** memiliki akses penuh ke seluruh workspace (`manage-workspace`): manajemen klien, koneksi Meta, manajemen pengguna (`/users`), penugasan klien ke anggota tim, dan penghapusan konten.
- **Team** hanya dapat melihat dan mengelola konten klien yang ditugaskan kepadanya (`view-client`).
- Flag `DEV_UNRESTRICTED_WORKSPACE=true` (hanya aktif saat `APP_ENV=local`) memberi akses `manage-workspace` sementara untuk kebutuhan development lokal.

### Draft, Media & Penjadwalan

- Mendukung tiga format konten: **Feed** (1–10 gambar/carousel), **Reels** (video MP4 + cover & musik opsional), dan **Story** (gambar/video + `link_label` & musik opsional).
- Penggabungan otomatis media (foto atau video) dengan file audio (`mp3`/`wav`) menjadi video MP4 siap publikasi menggunakan **FFmpeg** (`App\Services\MusicVideoRenderer`).
- Kalender jadwal global lintas klien (`/schedule`) dengan filter klien dan platform.
- Riwayat aktivitas upload video per tanggal WITA (`/upload-activity`) dengan filter klien dan uploader.
- Seluruh penjadwalan konten dan pencatatan harian menggunakan zona waktu **`Asia/Makassar` (WITA)** (`ClientContentItem::TIMEZONE`).

### Otomatisasi Publikasi & Sinkronisasi Insights

- Publikasi terjadwal dijalankan secara asinkron melalui queue khusus **`content-publishing`** (`App\Jobs\PublishClientContent`).
- Status publikasi per platform: `pending`, `processing`, `waiting`, `sending`, `published`, `review`, `failed`.
- Status agregat item konten: `draft`, `scheduled`, `publishing`, `published`, `partially_published`, `needs_review`, `failed`.
- Konfirmasi otomatis untuk publikasi Instagram yang hasilnya tidak pasti (`App\Jobs\ConfirmInstagramPublication`).
- Penyegaran berkala data insight Instagram & Facebook (`content:sync-insights`).

### Autentikasi & Keamanan Akun

- Ditenagai **Laravel Fortify** dengan dukungan:
    - Login, registrasi, dan reset password.
    - **Two-Factor Authentication (2FA / TOTP)** dengan kode pemulihan.
    - **Passkeys (WebAuthn)** melalui `@laravel/passkeys`.
    - Halaman pengaturan profil, keamanan, dan tampilan (`/settings/*`).
- Pada environment `production`: HTTPS dipaksakan (`URL::forceHttps()`), perintah database destruktif diblokir (`DB::prohibitDestructiveCommands()`), dan kebijakan password kuat aktif (`min 12`, huruf besar/kecil, angka, simbol, uncompromised).

---

## Tech Stack

| Lapisan              | Teknologi                                                                                                                                                      |
| -------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Backend**          | PHP `^8.3` (Docker memakai PHP 8.4), Laravel `^13.17`, Laravel Fortify `^1.37`, Laravel Wayfinder `^0.1.14`, Inertia Laravel `^3.0`                            |
| **Frontend**         | React `^19.3`, Inertia React `^3.12`, TypeScript `^5.9`, Tailwind CSS `^4.3`, Radix UI, Lucide React, Sonner                                                   |
| **Media Processing** | FFmpeg (render video + musik dan konversi foto + musik ke MP4 `720x1280`)                                                                                      |
| **Database**         | MySQL (default `.env.example`), PostgreSQL 17 (Docker Compose), atau SQLite (`phpunit.xml` & test)                                                             |
| **Integrasi**        | Meta Graph API (default `v27.0`), Facebook Login for Business, opsional AWS S3 / Cloudflare R2 (`aws/aws-sdk-php`)                                             |
| **Build & Tooling**  | Vite Plus (`vp`), `@laravel/vite-plugin-wayfinder`, Laravel Pint `^1.27`, Larastan / PHPStan `^3.9` (level 7), PHPUnit `^12.5`, Node test runner (`node:test`) |

---

## Struktur Proyek

```text
app/
├── Actions/Fortify/            # CreateNewUser, ResetUserPassword
├── Console/Commands/           # users:make-admin
├── Http/
│   ├── Controllers/            # Client, Content, Publication, Meta, Schedule, UploadActivity, User, Settings
│   ├── Middleware/             # HandleAppearance, HandleInertiaRequests
│   └── Requests/               # Validasi form (termasuk batas media & jadwal mingguan)
├── Jobs/                       # PublishClientContent, ConfirmInstagramPublication
├── Models/                     # User, Client, ClientMetaConnection, ClientContentItem, ClientContentPublication, VideoUpload
├── Providers/                  # AppServiceProvider (Gates & defaults), FortifyServiceProvider
├── Services/                   # MetaGraph, MetaContentPublisher, MetaPublicationInsights, ClientInsights,
│                               # ClientMetaSession, ClientContentFiles, MusicVideoRenderer,
│                               # ScheduleClientContentPublication, TestContentBatch
└── UserRole.php                # Enum role: admin | team

config/                         # Konfigurasi Laravel, Fortify, dan services.meta
database/migrations/            # Skema users, passkeys, clients, meta connections, content, publications, video_uploads
docker/development/             # Dockerfile (PHP 8.4 + Node 24 + FFmpeg) & ngrok-media-policy.yml
docs/                           # PRD, panduan instalasi awal, prototipe HTML, desain FigCraft
resources/js/
├── components/                 # Komponen UI (Radix/shadcn), kalender, agenda, draft dialog, Meta & passkey UI
├── hooks/                      # Appearance, clipboard, flash toast, mobile, 2FA hooks
├── lib/                        # Utilitas kalender, waktu WITA, weekly-schedule
└── pages/                      # dashboard, schedule, upload-activity, clients/*, users/*, auth/*, settings/*
routes/
├── web.php                     # Route utama, signed publication-media, dan /_deploy/{command}
├── settings.php                # Route profil, keamanan, appearance, dan .well-known/passkey-endpoints
└── console.php                 # Command & schedule publikasi/konfirmasi/insights
tests/
├── Feature/                    # Feature tests PHPUnit
└── Unit/                       # Unit tests PHPUnit & weekly-schedule.test.mjs
```

---

## Prasyarat

- **PHP 8.3+** (disarankan 8.4 atau 8.5) dengan ekstensi database yang dipakai (`pdo_sqlite`, `pdo_pgsql`, atau `pdo_mysql`) serta `pcntl` (untuk worker Linux/Docker).
- **Composer 2**
- **Node.js 24+** dan **pnpm** (atau gunakan container `frontend` via Docker Compose).
- **FFmpeg** di `PATH` jika menggunakan fitur penambahan musik pada Reels atau Story.
- **Database**: SQLite, MySQL, atau PostgreSQL 17.
- _(Opsional)_ **Docker Desktop** untuk menjalankan stack PostgreSQL + Vite + Scheduler + Worker dalam container.
- _(Opsional)_ **ngrok** (atau tunnel HTTPS publik) untuk menguji publikasi media ke Meta dari lokal.

---

## Instalasi & Menjalankan Lokal

### Opsi A: Lokal (PHP / Laragon + pnpm)

1. **Instal dependensi dan siapkan `.env`:**

    ```bash
    composer install
    cp .env.example .env
    php artisan key:generate
    ```

2. **Sesuaikan koneksi database di `.env`:**
    - Untuk **SQLite** (paling cepat): biarkan `DB_CONNECTION=sqlite` (pastikan file `database/database.sqlite` ada).
    - Untuk **MySQL** (misalnya Laragon): ubah `DB_CONNECTION=mysql` dan isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
    - Untuk **PostgreSQL**: ubah `DB_CONNECTION=pgsql` dan sesuaikan kredensialnya.

3. **Jalankan migrasi dan build/install frontend:**

    ```bash
    php artisan migrate
    pnpm install
    pnpm run build
    ```

4. **Jalankan server development lengkap (HTTP, Queue Worker, Vite, Scheduler):**

    ```bash
    composer run dev
    ```

    Skrip `composer run dev` menjalankan empat proses sekaligus via `concurrently`:
    - `php artisan serve`
    - `php artisan queue:listen --queue=content-publishing,default --tries=1 --timeout=80`
    - `npm run dev`
    - `php artisan schedule:work`

    Akses aplikasi di `http://localhost:8000`.

### Opsi B: Docker Compose (PostgreSQL + Worker)

`compose.yaml` menyediakan layanan `db` (PostgreSQL 17), `frontend` (Vite di port `5173`), `scheduler`, dan `publishing-worker` (dengan PHP 8.4, Node.js 24, `pdo_pgsql`, `pcntl`, dan FFmpeg).

1. **Isi variabel database PostgreSQL di `.env`:**

    ```env
    DB_CONNECTION=pgsql
    DB_HOST=127.0.0.1
    DB_PORT=5433
    DB_DATABASE=mixasian_publish
    DB_USERNAME=mixasian
    DB_PASSWORD=change-this-local-password
    ```

2. **Bangun dan jalankan container:**

    ```bash
    composer install
    docker compose build frontend
    docker compose run --rm --no-deps frontend npm ci
    docker compose up -d --wait db
    docker compose up -d frontend scheduler publishing-worker
    ```

3. **Jalankan migrasi dan server Laravel:**

    ```bash
    php artisan migrate
    php artisan serve --host=127.0.0.1 --port=8000
    ```

Untuk menghentikan container tanpa menghapus data volume:

```bash
docker compose stop
```

---

## Membuat Akun Admin

Setelah mendaftar melalui halaman `/register`, promosikan akun tersebut menjadi **Admin** menggunakan command Artisan:

```bash
php artisan users:make-admin email@example.com
```

Argumen email boleh dikosongkan hanya jika terdapat tepat satu akun di database.

---

## Konfigurasi Environment (`.env`)

| Variabel                      | Default (`.env.example`)  | Keterangan                                                                              |
| ----------------------------- | ------------------------- | --------------------------------------------------------------------------------------- |
| `APP_NAME`                    | `"Mixasian Social Media"` | Nama aplikasi                                                                           |
| `APP_ENV`                     | `local`                   | Environment (`local`, `production`, dll.)                                               |
| `APP_URL`                     | `http://localhost:8000`   | URL dasar aplikasi (juga dipakai untuk Passkeys `relying_party_id` & `allowed_origins`) |
| `DEV_UNRESTRICTED_WORKSPACE`  | `false`                   | Jika `true` dan `APP_ENV=local`, semua user login mendapat izin `manage-workspace`      |
| `DB_CONNECTION`               | `mysql`                   | Driver database (`mysql`, `pgsql`, `sqlite`)                                            |
| `QUEUE_CONNECTION`            | `database`                | Driver queue untuk job publikasi                                                        |
| `FILESYSTEM_DISK`             | `local`                   | Penyimpanan file media & hasil render musik                                             |
| `CACHE_STORE`                 | `database`                | Penyimpanan cache & lock unik job                                                       |
| `SESSION_DRIVER`              | `database`                | Penyimpanan session                                                                     |
| `META_APP_ID`                 | _(kosong)_                | App ID dari Meta for Developers                                                         |
| `META_APP_SECRET`             | _(kosong)_                | App Secret dari Meta for Developers                                                     |
| `META_CONFIG_ID`              | _(kosong)_                | Configuration ID Facebook Login for Business                                            |
| `META_REDIRECT_URI`           | _(kosong)_                | Redirect URI HTTPS yang mengarah ke `/meta/callback`                                    |
| `META_GRAPH_VERSION`          | `v27.0`                   | Versi Meta Graph API                                                                    |
| `META_MEDIA_BASE_URL`         | _(kosong)_                | Base URL HTTPS publik untuk menyajikan signed URL media ke server Meta                  |
| `PASSKEYS_USER_HANDLE_SECRET` | `APP_KEY`                 | Secret opsional untuk WebAuthn user handle                                              |
| `DEPLOY_TOKEN`                | _(kosong)_                | Token rahasia untuk mengakses endpoint `/_deploy/{command}`                             |
| `AWS_*`                       | _(kosong)_                | Konfigurasi opsional penyimpanan S3 / Cloudflare R2                                     |

---

## Format & Batas Upload Media

Berdasarkan `App\Http\Requests\StoreClientContentRequest`:

| Format    | Media Utama                         | Jumlah    | Ukuran Maks. per File              | Ekstensi Tambahan                                                                                            |
| --------- | ----------------------------------- | --------- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| **Feed**  | `jpg`, `jpeg`, `png`, `webp`        | 1–10 file | 8 MB                               | Caption maks. 2.200 karakter                                                                                 |
| **Reels** | `mp4`                               | 1 file    | 48 MB (`49152` KB)                 | Cover (`jpg`/`jpeg`/`png`/`webp`, maks. 8 MB), Musik (`mp3`/`wav`, maks. 8 MB), Caption maks. 2.200 karakter |
| **Story** | `jpg`, `jpeg`, `png`, `webp`, `mp4` | 1 file    | Foto maks. 8 MB, Video maks. 48 MB | `link_label` (maks. 120 karakter), Musik (`mp3`/`wav`, maks. 8 MB)                                           |

- **Total ukuran upload gabungan** (media + cover + musik) maksimal **48 MB** per request.
- Platform tujuan yang didukung: `instagram`, `facebook` (maks. 2 platform per konten, tanpa duplikasi).
- Draft tidak lengkap (khusus `feed` dan `reels` dengan caption terisi) dapat disimpan tanpa media terlebih dahulu melalui opsi `save_incomplete`.

---

## Queue Worker & Scheduler

Publikasi otomatis dan sinkronisasi insights membutuhkan **queue worker** dan **scheduler** aktif:

```bash
# Worker publikasi (wajib menggunakan queue content-publishing)
php artisan queue:work --queue=content-publishing --timeout=80

# Scheduler lokal
php artisan schedule:work

# Lihat daftar jadwal aktif
php artisan schedule:list
```

Daftar jadwal yang teregistrasi di `routes/console.php`:

| Command                     | Frekuensi       | Fungsi                                                                                                                                                                                                   |
| --------------------------- | --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `content:publish-due`       | Setiap menit    | Mengantrekan publikasi yang sudah jatuh tempo ke queue `content-publishing`                                                                                                                              |
| `content:confirm-instagram` | Setiap 2 menit  | Memverifikasi publikasi Instagram berstatus `review` yang hasilnya belum pasti                                                                                                                           |
| `content:sync-insights`     | Setiap 15 menit | Memperbarui snapshot insight maks. 5 publikasi/run (Story IG 24 jam diperbarui per jam; postingan lain hingga 90 hari diperbarui tiap 6 jam; retry tiap 30 menit jika `reconnect`/`error`/`unavailable`) |

---

## Integrasi Meta & Akses Media Publik

Saat memublikasikan media ke Instagram/Facebook, server Meta perlu mengunduh file media melalui URL HTTPS publik:

- Endpoint publik media: `GET /publication-media/{contentItem}/{asset}` (dengan `asset` berupa `cover` atau indeks angka `0`–`9`), dilindungi middleware `signed:relative`.
- Atur `META_MEDIA_BASE_URL` di `.env` ke domain HTTPS publik aplikasi (atau URL tunnel saat development).
- Untuk development lokal dengan **ngrok**, gunakan kebijakan trafik [`docker/development/ngrok-media-policy.yml`](docker/development/ngrok-media-policy.yml) agar hanya request `GET`/`HEAD` ke path `/publication-media/...` dengan content-type gambar/video valid yang diteruskan.

---

## Perintah Artisan & Route Utama

### Route Aplikasi

| Method & Path                                                                    | Akses              | Deskripsi                                                        |
| -------------------------------------------------------------------------------- | ------------------ | ---------------------------------------------------------------- |
| `GET /dashboard`                                                                 | Auth               | Dashboard utama                                                  |
| `GET /schedule`                                                                  | Auth               | Kalender jadwal global lintas klien                              |
| `GET /upload-activity`                                                           | Auth               | Log aktivitas upload video harian (WITA)                         |
| `GET /clients`                                                                   | Auth               | Daftar klien                                                     |
| `GET /clients/{client}`                                                          | `view-client`      | Workspace klien (`?tab=publish\|content\|detail\|meta\|insight`) |
| `GET /clients/{client}/meta`, `POST .../connect`, `POST .../check`, `DELETE ...` | `manage-workspace` | Pengelolaan koneksi Meta per klien                               |
| `GET /clients/meta/add`                                                          | `manage-workspace` | Alur tambah klien baru langsung dari Meta OAuth                  |
| `GET /users`, `POST /users`, `PUT /users/{user}/clients`                         | `manage-workspace` | Manajemen akun tim & penugasan klien                             |
| `GET /publication-media/{contentItem}/{asset}`                                   | Signed URL         | Akses publik sementara file media untuk Meta Graph API           |
| `GET /settings/profile`, `/settings/security`, `/settings/appearance`            | Auth               | Pengaturan profil, password, 2FA, passkey, dan tema              |
| `GET /_deploy/{command}?token=...`                                               | `DEPLOY_TOKEN`     | Endpoint deployment whitelist (`migrate`, `clear`, `optimize`)   |

### Perintah Artisan Custom

- `php artisan users:make-admin {email?}` — memberikan role `admin` ke akun yang sudah ada.
- `php artisan content:publish-due` — menjalankan dispatch manual konten jatuh tempo.
- `php artisan content:confirm-instagram` — menjalankan konfirmasi manual publikasi Instagram yang menggantung.
- `php artisan content:sync-insights` — menjalankan sinkronisasi manual insight konten yang sudah terbit.

---

## Pengujian & Quality Check

Jalankan seluruh rangkaian pemeriksaan CI dengan satu perintah:

```bash
composer ci:check
```

Atau jalankan masing-masing pemeriksaan secara terpisah:

```bash
# Formatting & lint frontend (Vite Plus)
pnpm run check
pnpm run check:fix

# Type check TypeScript
pnpm run types:check

# Unit test JS (weekly schedule helper)
node --test tests/Unit/weekly-schedule.test.mjs

# Formatting PHP (Laravel Pint)
vendor/bin/pint --test
vendor/bin/pint

# Static analysis PHP (PHPStan / Larastan level 7)
vendor/bin/phpstan analyse

# Test suite PHPUnit (SQLite in-memory)
php artisan test --compact
```

---

## Deployment & Catatan Keamanan

- **Endpoint `/_deploy/{command}`** mendukung perintah whitelist `migrate`, `clear` (`optimize:clear`), dan `optimize`. Endpoint selalu menolak request dengan `403` jika `DEPLOY_TOKEN` kosong atau tidak cocok menggunakan `hash_equals`.
- **HTTPS wajib** di produksi karena dibutuhkan oleh Meta OAuth redirect URI dan WebAuthn Passkeys.
- **Registrasi publik** saat ini aktif di `config/fortify.php`. Nonaktifkan `Features::registration()` bila deployment produksi tidak mengizinkan pendaftaran bebas.
- **Queue worker & cron** harus selalu berjalan di server produksi (misalnya via Supervisor untuk `queue:work --queue=content-publishing --timeout=80` dan cron `* * * * * php artisan schedule:run`).
- **Kompatibilitas MySQL**: nama indeks unik pada migrasi `client_content_publications` sudah disesuaikan agar tetap di bawah batas 64 karakter identifier MySQL.
- **Generator test content** (`/clients/{client}/test-content`) hanya diizinkan saat `APP_ENV=local` dan user memiliki izin `manage-workspace`.

---

## Dokumentasi Terkait

- [`docs/PANDUAN-INSTALASI-MIXASIAN.md`](docs/PANDUAN-INSTALASI-MIXASIAN.md) — panduan setup development awal & troubleshooting.
- [`docs/Analisis-PRD-Sistem-Manajemen-dan-Automatisasi-Upload-Konten-untuk-Agency`](docs/Analisis%20PRD%20Sistem%20Manajemen%20dan%20Automatisasi%20Upload%20Konten%20untuk%20Agency.md) — analisis PRD.
- [`docs/Mixasian-Publish-Prototype.html`](docs/Mixasian%20Publish%20Prototype.html) — prototipe UI HTML.
- [`docs/Content-Schedule.figcraft`](docs/Content%20Schedule.figcraft) — referensi desain.

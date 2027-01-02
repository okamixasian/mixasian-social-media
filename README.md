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
- [Queue Worker, Scheduler & External Cron](#queue-worker-scheduler--external-cron)
- [Integrasi Meta, Cloudflare R2 & Akses Media Publik](#integrasi-meta-cloudflare-r2--akses-media-publik)
- [Perintah Artisan & Route Utama](#perintah-artisan--route-utama)
- [Pengujian & Quality Check](#pengujian--quality-check)
- [Deployment & Catatan Keamanan](#deployment--catatan-keamanan)
- [Dokumentasi Terkait](#dokumentasi-terkait)

---

## Fitur Utama

### Home, Navigasi & Workspace Klien

- Halaman utama `/` ([`HomeController`](app/Http/Controllers/HomeController.php)) mengarahkan pengguna ke pemilihan akun melalui sidebar; URL lama `/dashboard` dan `/clients` tetap diarahkan ke `/`.
- Sidebar klien dilengkapi **pencarian akun** (debounce 300 ms), pengingat klien terakhir (`localStorage`), dan tombol **Add Account** yang selalu melalui alur pemilihan akun Facebook/Instagram (`Choose accounts to connect`).
- Workspace per klien (`/clients/{client}`) terbagi dalam 4 menu utama:
    - **Home** (`?tab=detail`) — kartu akun Meta yang terhubung (dengan foto profil) dan tombol koneksi cepat bila terputus.
    - **Schedule** (`?tab=publish` / `?tab=content`) — sub-navigasi kalender/agenda (`list` atau `schedule`), tombol **Bulk Schedule** & **Share Schedule**, serta manajemen daftar draft/konten.
    - **Insight** (`?tab=insight`) — ringkasan performa publikasi tersimpan dengan filter rentang waktu (`7`, `30`, `90`, `all` hari) dan platform (`all`, `instagram`, `facebook`).
    - **Setting Account** (`?tab=settings`, Admin) — gabungan detail akun klien, status aktif/nonaktif, pengelolaan koneksi OAuth Meta (connect/check/disconnect), dan aksi bersihkan semua konten.

### Manajemen Tim & Hak Akses (RBAC)

- Dua peran pengguna (`App\UserRole`): **`admin`** dan **`team`**.
- **Admin** memiliki akses penuh ke seluruh workspace (`manage-workspace`): manajemen klien, koneksi Meta, **Share Schedule**, manajemen pengguna (`/users`), penugasan klien ke anggota tim (panel `UserClientAssignments`), dan penghapusan konten.
- **Team** hanya dapat melihat dan mengelola konten klien yang ditugaskan kepadanya (`view-client`).
- Flag `DEV_UNRESTRICTED_WORKSPACE=true` (hanya aktif saat `APP_ENV=local`) memberi akses `manage-workspace` sementara untuk kebutuhan development lokal.

### Bulk Schedule, Bulk Draft & Share Schedule

- **Bulk Schedule** (`/clients/{client}/bulk-schedule`) — penjadwalan banyak konten sekaligus dalam rentang tanggal (maks. 30 hari, default 7 hari) dan slot waktu **WITA**, mendukung direct upload R2 (`POST .../bulk-schedule/presign`), validasi per baris, dan penyimpanan transaksional agar tidak ada batch parsial.
- **Bulk Draft** (`bulk_schedule_drafts`) — menyimpan batch yang belum lengkap (terikat ke pasangan `client_id` + `user_id`) dengan media privat, mempertahankan urutan konten, tanpa memesan slot publikasi, serta proteksi konflik versi berbasis UUID.
- **Share Schedule** (`/schedule/shared/{client}/{token}`) — tautan kalender publik read-only untuk klien tanpa akun login. Hanya Admin yang dapat membuat/mencabut tautan; token 64 karakter disimpan terenkripsi, dilindungi throttle, header `no-store`/`no-referrer`/`noindex`, dan shared props Inertia internal diisolasi. Hanya menampilkan konten `scheduled`, `publishing`, `published`, dan `partially_published`.

### Draft, Editor Bersama, Media & Penjadwalan

- **Shared Content Editor** — menyatukan pembuatan draft tunggal, **Bulk Schedule**, dan pengeditan konten `scheduled` selama proses publikasi belum dimulai.
- Mendukung tiga format konten: **Feed** (1–10 gambar/carousel), **Reels** (video MP4 + **Reel Frame Picker** cover & musik opsional), dan **Story** (gambar/video + `link_label` & musik opsional).
- Penggabungan otomatis media (foto atau video) dengan file audio (`mp3`/`wav`) menjadi video MP4 siap publikasi menggunakan **FFmpeg** — dijalankan via [`App\Services\MusicVideoRenderer`](app/Services/MusicVideoRenderer.php) pada environment lokal/Docker yang memiliki FFmpeg + `proc_open`, atau secara otomatis di **GitHub Actions** (`scripts/cron-runner.mjs`) saat `MEDIA_DISK=r2` dan `proc_open` dinonaktifkan di hosting.
- Modul **Browser Music Rendering** berbasis FFmpeg WebAssembly (`@ffmpeg/core@0.13.0`, `@ffmpeg/ffmpeg@0.13.0`) sudah tersedia di `resources/js/lib/music-{encoder,renderer,preparation}.ts` (dengan CSP-Report-Only di produksi) dan siap dihubungkan ke handler submit editor dengan fallback server/cron.
- Mendukung penyimpanan media lokal (`MEDIA_DISK=local`) maupun **Cloudflare R2** (`MEDIA_DISK=r2`) dengan direct upload **Presigned PUT** dari browser (melewati batas `upload_max_filesize`/`post_max_size` PHP) dan akses URL HTTPS publik langsung untuk Meta Graph API serta preview UI.
- Konversi otomatis **PNG/WebP → JPEG** di sisi klien saat platform **Instagram** dipilih ([`resources/js/lib/direct-upload.ts`](resources/js/lib/direct-upload.ts)).
- Edit draft mendukung hapus media tersimpan per gambar (`remove_media_indexes`) dengan opsi restore; input 1 file (**Reels**, **Cover**, **Story**) memakai ikon ganti di dalam thumbnail tanpa kotak `+`.
- **Direct Scheduling** di zona waktu **`Asia/Makassar` (WITA)** (`ClientContentItem::TIMEZONE`), menolak waktu lewat atau bentrok; kolom `weekly_schedule` lama dipertahankan sementara di database untuk kompatibilitas migrasi bertahap.
- Kalender jadwal global lintas klien (`/schedule`) dengan filter klien dan platform.
- Riwayat aktivitas upload video per tanggal WITA (`/upload-activity`) dengan filter klien dan uploader.

### Otomatisasi Publikasi & Sinkronisasi Insights

- Publikasi terjadwal dijalankan secara asinkron melalui queue khusus **`content-publishing`** (`App\Jobs\PublishClientContent`) pada environment dengan worker aktif, **atau** secara sinkron melalui endpoint HTTP `POST /_cron/run` untuk shared hosting tanpa daemon.
- Kedua mode berbagi service yang sama: `App\Services\ProcessClientContentPublication`, `App\Services\InstagramCarousel`, `App\Services\ConfirmInstagramPublicationAction`, dan `App\Services\SyncDuePublicationInsights`.
- **Instagram Carousel Recovery** (`App\Services\InstagramCarousel`) mencatat progres tiap child container agar proses dapat dilanjutkan secara aman saat timeout tanpa mengirim ulang publikasi Facebook atau child yang sudah berhasil.
- Status publikasi per platform: `pending`, `processing`, `waiting`, `sending`, `published`, `review`, `failed`.
- Status agregat item konten: `draft`, `scheduled`, `publishing`, `published`, `partially_published`, `needs_review`, `failed`.
- Konfirmasi otomatis untuk publikasi Instagram yang hasilnya tidak pasti (`App\Jobs\ConfirmInstagramPublication` / `ConfirmInstagramPublicationAction`).
- Penyegaran berkala data insight Instagram & Facebook (`content:sync-insights` / `SyncDuePublicationInsights`).

### Autentikasi & Keamanan Akun

- Ditenagai **Laravel Fortify** dengan dukungan:
    - Login dan reset password (registrasi publik hanya aktif saat `APP_ENV=local` di `config/fortify.php`, dinonaktifkan di `testing` dan `production`).
    - **Two-Factor Authentication (2FA / TOTP)** dengan kode pemulihan.
    - **Passkeys (WebAuthn)** melalui `@laravel/passkeys`.
    - Halaman pengaturan profil, keamanan, dan tampilan (`/settings/*`).
- Halaman dokumen legal publik tanpa login untuk kebutuhan Meta App Dashboard: `/privacy-policy`, `/terms-of-service`, dan `/data-deletion`.
- Pesan validasi, autentikasi, reset password, dan status konten telah dilokalisasi ke **Bahasa Indonesia** (`lang/id/`, `lang/id.json`) dengan fallback `lang/en/`.
- Pada environment `production`: HTTPS dipaksakan (`URL::forceHttps()`), perintah database destruktif diblokir (`DB::prohibitDestructiveCommands()`), dan kebijakan password kuat aktif (`min 12`, huruf besar/kecil, angka, simbol, uncompromised).
- Pada environment `local`, [`AppServiceProvider`](app/Providers/AppServiceProvider.php) hanya memaksa `APP_URL`/HTTPS saat request berasal dari tunnel (`cf-connecting-ip`, `x-forwarded-proto: https`, atau host cocok dengan `APP_URL`), sementara Wayfinder memakai path relatif sehingga akses lewat Laragon (`http://mixasian-social-media.test/`) maupun tunnel HTTPS sama-sama berjalan mulus.
- Trust proxy (`$middleware->trustProxies(at: '*')`) dikonfigurasi di `bootstrap/app.php` agar redirect/session tetap HTTPS di belakang reverse proxy atau tunnel.
- Middleware [`App\Http\Middleware\SecurityHeaders`](app/Http/Middleware/SecurityHeaders.php) aktif secara global (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `CSP`, serta `HSTS` & `CSP-Report-Only` pada production — termasuk `'wasm-unsafe-eval'` dan `worker-src 'self' blob:` untuk FFmpeg WebAssembly).
- Guard `Model::preventLazyLoading(! app()->isProduction())` aktif di non-production untuk mendeteksi N+1 query lebih awal.

---

## Tech Stack

| Lapisan              | Teknologi                                                                                                                                                                                                                                                                                                                                                                                            |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Backend**          | PHP `^8.3` (lokal/CI `8.5`, Docker `8.4`), Laravel `^13.17` (`13.49.0`), Laravel Fortify `^1.37.2` (`1.45.0`), Laravel Wayfinder `^0.1.14` (`0.1.23`), Inertia Laravel `^3.0` (`3.8.0`)                                                                                                                                                                                                              |
| **Frontend**         | React `^19.3.1`, Inertia React `^3.12.0` (`@inertiajs/vite` `^3.12.0`), TypeScript `^5.9.3`, Tailwind CSS `^4.3.5` (`@tailwindcss/vite`), Radix UI, Lucide React `^0.577.0`, Sonner `^2.0.8`, `@laravel/passkeys` `^0.4.2`, `input-otp` `^1.5.0`, `cva`/`clsx`/`tailwind-merge`                                                                                                                      |
| **Media Processing** | FFmpeg (server/cron `MusicVideoRenderer`: render video + musik dan foto + musik ke MP4 `720x1280`), `@ffmpeg/core` `0.13.0` & `@ffmpeg/ffmpeg` `0.13.0` (modul browser WebAssembly), konversi otomatis PNG/WebP ke JPEG di sisi klien                                                                                                                                                                |
| **Database**         | MySQL (default `.env.example`, MySQL `8.4` di CI), PostgreSQL `17` (`postgres:17-alpine` di Docker Compose), atau SQLite                                                                                                                                                                                                                                                                             |
| **Integrasi & CI**   | Meta Graph API (default `v27.0`), Facebook Login for Business, Cloudflare R2 / AWS S3 (`aws/aws-sdk-php` `~3.0` / `3.413.0`, `league/flysystem-aws-s3-v3` `^3.35`), GitHub Actions (CI, FTPS deploy, external cron dengan Puppeteer `26.3.0` + FFmpeg), Node.js `26` (Docker `24`), `pnpm` `12.31.0`                                                                                                 |
| **Build & Tooling**  | Vite Plus (`vite-plus` `1.12.0`, `vite-plus-core` `8.4.5000`), `@vitejs/plugin-react` `^6.4.0` (React Compiler), `laravel-vite-plugin` `^3.2.2`, `@laravel/vite-plugin-wayfinder` `^0.1.15`, Laravel Pint `^1.27` (`1.32.3`), Larastan / PHPStan `^3.9` (level 7, `3.16.0`), PHPUnit `^12.5.23` (`12.5.47`), Node test runner (`node:test`), `concurrently` `^10.1.0`, Laravel Debugbar `^4.4` (dev) |

---

## Struktur Proyek

```text
app/
├── Actions/Fortify/            # CreateNewUser, ResetUserPassword
├── Console/Commands/           # users:create-admin, users:make-admin, SyncR2Media
├── Http/
│   ├── Controllers/            # Home, Client, BulkSchedule, ScheduleShare, Content, Publication, Cron, Deploy,
│   │                           # Meta, Schedule, UploadActivity, User, Legal, Settings
│   ├── Middleware/             # HandleAppearance, HandleInertiaRequests, SecurityHeaders
│   └── Requests/               # Validasi form (single/bulk schedule, bulk draft, media & remote metadata)
├── Jobs/                       # PublishClientContent, ConfirmInstagramPublication (wrapper queue)
├── Models/                     # User, Client, ClientMetaConnection, ClientContentItem, ClientContentPublication, VideoUpload
├── Providers/                  # AppServiceProvider (Gates, URL tunnel guard & defaults), FortifyServiceProvider
├── Services/                   # MetaGraph, MetaContentPublisher, InstagramCarousel, MetaPublicationInsights,
│                               # ClientInsights, ClientAgenda, BulkScheduleDrafts, CreateClientContent,
│                               # ScheduleContentBatch, ProcessClientContentPublication, ConfirmInstagramPublicationAction,
│                               # SyncDuePublicationInsights, ClientMetaSession, ClientContentFiles, MusicVideoRenderer,
│                               # ScheduleClientContentPublication, TestContentBatch, VisibleClients
└── UserRole.php                # Enum role: admin | team

.github/workflows/
├── deploy.yml                  # CI & auto deploy Laravel via FTP (workaround file > 980KB)
└── cron-publish.yml            # External cron GitHub Actions (Puppeteer + FFmpeg on-demand)
scripts/
└── cron-runner.mjs             # Runner Puppeteer: challenge aes.js, render FFmpeg R2, panggil /_cron/run
config/                         # Konfigurasi Laravel, filesystems (local/public/s3/r2), Fortify, dan services.meta
database/migrations/            # Skema users, passkeys, clients, meta connections, content, publications, video_uploads
docker/development/             # Dockerfile (PHP 8.4 + Node 24 + FFmpeg) & ngrok-media-policy.yml
docs/                           # PRD, panduan instalasi awal, prototipe HTML, desain FigCraft
k6/                             # Skrip benchmark performa (browser-up-bench.js, local-up-bench.js, run-bench.ps1)
lang/                           # Terjemahan Indonesia (`id/`, `id.json`) & fallback Inggris (`en/`)
resources/js/
├── components/                 # Komponen UI (Radix/shadcn), sidebar akun, bulk schedule/draft, content editor,
│                               # reel frame picker, kalender, agenda, draft dialog, user assignments, Meta & passkey UI
├── hooks/                      # Appearance, bulk-schedule-submit, clipboard, flash toast, mobile, 2FA hooks
├── layouts/                    # AppLayout, AuthLayout, SettingsLayout, LegalLayout
├── lib/                        # direct-upload (R2 + JPEG), bulk-schedule, content-editor, sidebar-client,
│                               # music-{encoder,renderer,preparation}, waktu WITA, weekly-schedule
└── pages/                      # home, dashboard, schedule, shared-schedule, upload-activity, clients/* (show,
                                # bulk-schedule, connect-meta), users/*, auth/*, settings/*, legal/*
routes/
├── web.php                     # Route utama, shared schedule, bulk schedule/draft, signed media, /_cron/*, /_deploy/{command}
├── settings.php                # Route profil, keamanan, appearance, dan .well-known/passkey-endpoints
└── console.php                 # Command & schedule publikasi/konfirmasi/insights
tests/
├── Feature/                    # Feature tests PHPUnit
└── Unit/                       # Unit tests PHPUnit & *.test.mjs (bulk-draft, bulk-schedule, content-editor,
                                # client-content-time, music-preparation, sidebar-client, weekly-schedule)
```

---

## Prasyarat

- **PHP 8.3+** (disarankan 8.4 atau 8.5) dengan ekstensi database yang dipakai (`pdo_sqlite`, `pdo_pgsql`, atau `pdo_mysql`) serta `pcntl` (untuk worker Linux/Docker).
- **Composer 2**
- **Node.js 24+** dan **pnpm** (atau gunakan container `frontend` via Docker Compose).
- **FFmpeg** di `PATH` jika menggunakan fitur penambahan musik pada Reels atau Story.
- **Database**: SQLite, MySQL, atau PostgreSQL 17.
- **cloudflared** di `PATH` (disarankan sebagai default untuk menjalankan `composer dev:tunnel`, diperlukan saat menguji OAuth, Passkeys, & publikasi media ke Meta dari lokal).
- _(Opsional)_ **Docker Desktop** untuk menjalankan stack PostgreSQL + Vite + Scheduler + Worker dalam container.
- _(Opsional)_ **ngrok** sebagai alternatif tunnel HTTPS publik (`pnpm run tunnel-ngrok`).

### Instalasi `cloudflared`

Pilih salah satu cara berikut agar `cloudflared` tersedia di `PATH`:

```bash
# Via pnpm (global, lintas OS)
pnpm add -g cloudflared

# Windows (winget)
winget install --id Cloudflare.cloudflared

# macOS (Homebrew)
brew install cloudflared
```

Untuk Linux dan panduan instalasi resmi lainnya, lihat [dokumentasi unduhan Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/downloads/).

Verifikasi instalasi:

```bash
cloudflared --version
```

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
    - Default `.env.example` menggunakan **MySQL** (`DB_CONNECTION=mysql`, `DB_DATABASE=mixasian_sosmed`). Sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` dengan konfigurasi Laragon/lokal.
    - Untuk **SQLite** (paling cepat tanpa server DB): ubah `DB_CONNECTION=sqlite` (pastikan file `database/database.sqlite` ada).
    - Untuk **PostgreSQL**: ubah `DB_CONNECTION=pgsql` dan sesuaikan kredensialnya.

3. **Jalankan migrasi dan build/install frontend:**

    ```bash
    php artisan migrate
    pnpm install
    pnpm run build
    ```

4. **Jalankan server development lengkap dengan tunnel HTTPS (default):**

    Pastikan Apache/Nginx Laragon aktif di port `80` untuk host `mixasian-social-media.test` dan `cloudflared` sudah terpasang, lalu jalankan:

    ```bash
    composer dev:tunnel
    ```

    Skrip `composer dev:tunnel` menjalankan dua grup proses sekaligus via `concurrently`:
    - **`app` (`composer run dev`):**
        - `php artisan serve`
        - `php artisan queue:listen --queue=content-publishing,default --tries=1 --timeout=80`
        - `pnpm run dev`
        - `php artisan schedule:work`
    - **`tunnel` (`composer run tunnel` → `node scripts/tunnel.mjs`):**
        - Menjalankan `cloudflared tunnel --url http://127.0.0.1:80 --http-host-header mixasian-social-media.test` (dapat dioverride dengan env `TUNNEL_TARGET_URL` dan `TUNNEL_HOST_HEADER`).
        - Menangkap URL publik `https://*.trycloudflare.com` dari output `cloudflared`.
        - Otomatis memperbarui `APP_URL=` di `.env` dan menjalankan `php artisan config:clear`.
        - Otomatis mengembalikan `APP_URL` asli di `.env` saat proses dihentikan (`Ctrl+C`).

    Akses aplikasi melalui URL `https://*.trycloudflare.com` yang tampil di terminal supaya semua fitur (OAuth Meta, callback, akses media oleh Instagram/Facebook, dan Passkeys) dapat diuji penuh saat development.

    > **Catatan Meta OAuth:** Karena URL quick tunnel Cloudflare berubah setiap dijalankan ulang, buka [Meta for Developers](https://developers.facebook.com/) dan perbarui keduanya setiap kali menguji koneksi akun:
    >
    > - **Facebook Login for Business → Settings → Valid OAuth Redirect URIs**: `<URL_TUNNEL>/meta/callback`
    > - **App Settings → Basic → App Domains**: `<host>.trycloudflare.com` (tanpa `https://` dan tanpa path)

    **Alternatif Laragon (tanpa `php artisan serve`):** jika web server Laragon (Apache/Nginx) sudah melayani aplikasi, jalankan:

    ```bash
    composer run dev-laragon
    ```

    Skrip ini hanya menjalankan `queue:listen`, `pnpm run dev`, dan `schedule:work` (tanpa `php artisan serve`) sehingga lebih stabil di Windows dan menghindari error intermiten pembacaan `.env` (`MissingAppKeyException`).

    **Alternatif tanpa tunnel:** jika hanya menguji UI/fitur lokal tanpa integrasi Meta atau HTTPS publik, jalankan:

    ```bash
    composer run dev
    ```

    Akses aplikasi di `http://localhost:8000` (atau jalankan tunnel secara terpisah kapan saja dengan `composer run tunnel` / `pnpm tunnel`).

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

Registrasi publik hanya aktif saat `APP_ENV=local` di `config/fortify.php` (dinonaktifkan di `testing` dan `production`). Untuk membuat **admin pertama** secara interaktif di luar `local`, gunakan command Artisan:

```bash
php artisan users:create-admin
```

Command menolak pembuatan jika sudah ada akun admin di database dan memvalidasi email serta password dengan aturan keamanan aplikasi.

Jika akun sudah ada (mis. dibuat lewat `php artisan tinker` atau seeder), promosikan ke `admin` dengan:

```bash
php artisan users:make-admin email@example.com
```

Argumen email boleh dikosongkan hanya jika terdapat tepat satu akun di database. Setelah ada admin, pengguna tim baru dapat ditambahkan dari halaman `/users`.

---

## Konfigurasi Environment (`.env`)

| Variabel                      | Default (`.env.example`)          | Keterangan                                                                                        |
| ----------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------- |
| `APP_NAME`                    | `"Mixasian Publish"`              | Nama aplikasi                                                                                     |
| `APP_ENV`                     | `local`                           | Environment (`local`, `production`, dll.)                                                         |
| `APP_URL`                     | `http://localhost:8000`           | URL dasar aplikasi (juga dipakai untuk Passkeys `relying_party_id` & `allowed_origins`)           |
| `DEV_UNRESTRICTED_WORKSPACE`  | `false`                           | Jika `true` dan `APP_ENV=local`, semua user login mendapat izin `manage-workspace`                |
| `DB_CONNECTION`               | `mysql`                           | Driver database (`mysql`, `pgsql`, `sqlite`)                                                      |
| `QUEUE_CONNECTION`            | `database`                        | Driver queue untuk job publikasi                                                                  |
| `FILESYSTEM_DISK`             | `local`                           | Disk filesystem default Laravel                                                                   |
| `MEDIA_DISK`                  | `local`                           | Disk khusus media konten (`local` untuk lokal/test, `r2` untuk Cloudflare R2 produksi)            |
| `CACHE_STORE`                 | `database`                        | Penyimpanan cache, mutex cron (`cron.run`), & lock unik job                                       |
| `SESSION_DRIVER`              | `database`                        | Penyimpanan session                                                                               |
| `META_APP_ID`                 | _(kosong)_                        | App ID dari Meta for Developers                                                                   |
| `META_APP_SECRET`             | _(kosong)_                        | App Secret dari Meta for Developers                                                               |
| `META_CONFIG_ID`              | _(kosong)_                        | Configuration ID Facebook Login for Business                                                      |
| `META_REDIRECT_URI`           | `"${APP_URL}/meta/callback"`      | Redirect URI HTTPS yang mengarah ke `/meta/callback` (mengikuti `APP_URL`)                        |
| `META_GRAPH_VERSION`          | `v27.0`                           | Versi Meta Graph API                                                                              |
| `META_MEDIA_BASE_URL`         | `"${APP_URL}"`                    | Base URL HTTPS publik untuk media Meta (lokal tunnel atau samakan dengan `R2_PUBLIC_URL`)         |
| `R2_ACCESS_KEY_ID`            | _(kosong)_                        | Access Key ID API Token Cloudflare R2                                                             |
| `R2_SECRET_ACCESS_KEY`        | _(kosong)_                        | Secret Access Key API Token Cloudflare R2                                                         |
| `R2_REGION`                   | `auto`                            | Region S3 client untuk Cloudflare R2                                                              |
| `R2_BUCKET`                   | _(kosong)_                        | Nama bucket Cloudflare R2                                                                         |
| `R2_ENDPOINT`                 | _(kosong)_                        | Endpoint S3 R2 (`https://<ACCOUNT_ID>.r2.cloudflarestorage.com`)                                  |
| `R2_PUBLIC_URL`               | _(kosong)_                        | URL HTTPS publik bucket R2 (Custom Domain atau `https://pub-*.r2.dev`)                            |
| `PASSKEYS_USER_HANDLE_SECRET` | `APP_KEY`                         | Secret opsional untuk WebAuthn user handle                                                        |
| `CRON_TOKEN`                  | _(kosong)_                        | Token rahasia tunggal untuk `/_deploy/*` dan header `X-Cron-Token` endpoint `/_cron/*`            |
| `PUBLISH_TASK_DRIVER`         | `database`                        | Driver tugas publikasi (`database` default / HTTP cron; `qstash` opsional)                        |
| `QSTASH_ENABLED`              | `false`                           | Aktifkan integrasi QStash (opsional; default nonaktif, endpoint `/api/qstash/*` return `404`)     |
| `QSTASH_PRODUCTION_ENABLED`   | `false`                           | Safety opt-in wajib `true` jika QStash diaktifkan saat `APP_ENV=production`                       |
| `QSTASH_OUTBOX_ENABLED`       | `false`                           | Aktifkan endpoint webhook `POST /api/qstash/tasks`                                                |
| `QSTASH_RECOVERY_ENABLED`     | `false`                           | Aktifkan endpoint recovery `POST /api/qstash/recovery`                                            |
| `QSTASH_INSIGHTS_ENABLED`     | `false`                           | Aktifkan endpoint sinkronisasi insight `POST /api/qstash/insights`                                |
| `QSTASH_URL`                  | _(kosong)_                        | Endpoint resmi Upstash QStash (`qstash.upstash.io`, `qstash-eu-central-1`, `qstash-us-east-1`)    |
| `QSTASH_TOKEN`                | _(kosong)_                        | Token API Upstash QStash                                                                          |
| `QSTASH_CURRENT_SIGNING_KEY`  | _(kosong)_                        | Signing key aktif dari Upstash (≥ 32 karakter, berbeda dari `NEXT` dan `QSTASH_TOKEN`)            |
| `QSTASH_NEXT_SIGNING_KEY`     | _(kosong)_                        | Signing key rotasi dari Upstash (≥ 32 karakter, wajib berbeda di production)                      |
| `QSTASH_CALLBACK_URL`         | `"${APP_URL}/api/qstash/tasks"`   | URL callback HTTPS publik (tanpa hardcode domain, wajib berakhir `/api/qstash/tasks`)             |
| `DEBUGBAR_ENABLED`            | _(unset / mengikuti `APP_DEBUG`)_ | Set `false` bila `fruitcake/laravel-debugbar` memperbesar header respons di belakang proxy/tunnel |
| `AWS_*`                       | _(kosong)_                        | Konfigurasi opsional penyimpanan AWS S3                                                           |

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

## Queue Worker, Scheduler & External Cron

### Mode Lokal / VPS (Dengan Worker & Scheduler)

Publikasi otomatis dan sinkronisasi insights dapat dijalankan dengan **queue worker** dan **scheduler**:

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

### Mode Shared Hosting Tanpa Cron/Daemon (`cron-job.org` → GitHub Actions + Puppeteer)

Untuk hosting seperti `dashboard.free-hosting.org` (tanpa cron/queue daemon, `proc_open` nonaktif, dan tantangan JS anti-bot `aes.js`), aplikasi menyediakan alur external cron otomatis:

1. **Endpoint HTTP cron** (`App\Http\Controllers\CronController`, `withoutMiddleware('web')`):
    - `GET /_cron/health` — ringan, dipakai Puppeteer melewati tantangan browser (`__test` cookie).
    - `POST /_cron/pending-renders` — mengembalikan maks. 3 item `scheduled`/`publishing` bermusik yang hasil rendernya belum ada di R2 beserta URL R2 & **presigned `PUT` URL** (10 menit). Tidak memerlukan kredensial R2 di GitHub Secrets.
    - `POST /_cron/run` — dilindungi header **`X-Cron-Token`** (`hash_equals`) + mutex `Cache::lock('cron.run', 55)` + time budget 25 detik (maks. 2 publish, 2 confirm IG, 1 sync insight per run). Item bermusik yang belum dirender saat `MEDIA_DISK=r2` dan `proc_open` nonaktif otomatis ditunda (`needs_render`) agar tidak gagal prematur.
2. **GitHub Actions** ([`.github/workflows/cron-publish.yml`](.github/workflows/cron-publish.yml) + [`scripts/cron-runner.mjs`](scripts/cron-runner.mjs)):
    - Trigger `workflow_dispatch` menggunakan **Puppeteer (`26.3.0`)** dengan cache Chrome `~/.cache/puppeteer`.
    - Otomatis memasang `ffmpeg` dan merender video bermusik ke R2 **hanya bila** `/_cron/pending-renders` mengembalikan antrean render.
    - Melakukan loop otomatis saat `has_more: true` (maks. 4 iterasi) dan menunggu sekali bila `retry_after_seconds > 0` agar container Instagram dapat selesai dalam satu run.
    - **GitHub Secrets yang dibutuhkan:** `CRON_APP_URL` dan `CRON_TOKEN`.
3. **Trigger terjadwal (`cron-job.org`):**
    - `POST https://api.github.com/repos/<OWNER>/<REPO>/actions/workflows/cron-publish.yml/dispatches`
    - Header: `Accept: application/vnd.github+json`, `Authorization: Bearer <FINE_GRAINED_PAT_ACTIONS_WRITE>`, `X-GitHub-Api-Version: 2022-11-28`, `Content-Type: application/json`
    - Body: `{"ref":"main"}`
    - _(Perhatikan kuota 2.000 menit/bulan pada repo private GitHub Actions; hindari interval 1 menit — gunakan mis. tiap 15–20 menit atau jam aktif agency.)_

---

## Integrasi Meta, Cloudflare R2 & Akses Media Publik

### Mode Produksi (`MEDIA_DISK=r2`)

- Browser mengunggah media, cover, dan musik **langsung ke Cloudflare R2** melalui presigned `PUT` URL (`POST /clients/{client}/media/presign`, helper [`resources/js/lib/direct-upload.ts`](resources/js/lib/direct-upload.ts)), lalu mengirim metadata JSON yang diverifikasi server (`exists`, prefix `client-content/{client_id}/`, ukuran, MIME, dan ekstensi).
- Preview UI (`media`, `coverUrl`, `music`) mengarah langsung ke `R2_PUBLIC_URL`.
- **Instagram** menerima URL HTTPS publik R2 langsung (tanpa melewati `/publication-media/...`).
- **Facebook** menggunakan parameter `url` untuk `/photos` dan header `file_url` untuk video/Reels/Story (`rupload.facebook.com`) sehingga PHP tidak perlu streaming file besar.
- Route `content.publication-media` dinonaktifkan (`404`) saat disk remote aktif, dan `clients.content.media` melakukan redirect ke URL publik R2.
- **CORS R2** wajib mengizinkan `GET`, `HEAD`, `PUT` dari domain aplikasi (dan `http://localhost:8000` bila diuji lokal) dengan header `Content-Type` dan `ExposeHeaders: ["ETag"]`.
- **Catatan ISP Indonesia (`*.r2.dev`):** beberapa ISP di Indonesia memblokir DNS `*.r2.dev` (muncul halaman _Aduankonten_ atau `ERR_CERT_AUTHORITY_INVALID`). Solusi permanen adalah menghubungkan **Custom Domain** ke bucket R2. Jika tidak memiliki domain sendiri, Anda dapat memasang **Cloudflare Worker gratis (`*.workers.dev`)** dengan R2 binding sebagai proxy baca (`GET`, `HEAD`, dan `Range` request) lalu mengarahkan `R2_PUBLIC_URL` (dan `META_MEDIA_BASE_URL` bila diset) ke URL Worker tersebut.

### Mode Lokal (`MEDIA_DISK=local`) & Tunnel HTTPS (`cloudflared` + Laragon)

- Endpoint publik sementara: `GET /publication-media/{contentItem}/{asset}` (dengan `asset` berupa `cover` atau indeks angka `0`–`9`), dilindungi middleware `signed:relative`.
- Pastikan Apache Laragon aktif di port `80` untuk virtual host `mixasian-social-media.test`, lalu jalankan tunnel:
    - **Sekaligus dengan dev server** (tanpa filter agar tidak ter-buffer `concurrently`):
        ```bash
        composer run dev
        ```
    - **Terpisah (hanya mencetak baris URL `trycloudflare.com` via `findstr` di Windows):**
        ```bash
        composer run tunnel
        # atau
        pnpm run tunnel
        ```
- Perbarui **`APP_URL`** di `.env` (tanpa trailing slash) ke URL `https://*.trycloudflare.com` yang muncul — `META_REDIRECT_URI` dan `META_MEDIA_BASE_URL` otomatis mengikuti `${APP_URL}`, dan [`AppServiceProvider`](app/Providers/AppServiceProvider.php) otomatis memaksa root URL serta HTTPS saat `APP_ENV=local` dan `APP_URL` memakai `https://`.
- Buka [Meta for Developers](https://developers.facebook.com/) lalu perbarui:
    - **Facebook Login for Business → Settings → Valid OAuth Redirect URIs**: `https://<URL-TUNNEL>.trycloudflare.com/meta/callback`
    - **App Settings → Basic → App Domains**: `<URL-TUNNEL>.trycloudflare.com` (tanpa `https://` dan tanpa path)
- Jalankan `php artisan optimize:clear` bila config sempat di-cache.
- Jika halaman dibuka lewat tunnel HTTPS dan aset Vite dev tidak termuat, jalankan `pnpm run build` (dan hapus `public/hot` bila ada).
- Untuk development lokal dengan **ngrok**, gunakan kebijakan trafik [`docker/development/ngrok-media-policy.yml`](docker/development/ngrok-media-policy.yml) agar hanya request `GET`/`HEAD` ke path `/publication-media/...` dengan content-type gambar/video valid yang diteruskan.

---

## Perintah Artisan & Route Utama

### Route Aplikasi

| Method & Path                                                                    | Akses                   | Deskripsi                                                                     |
| -------------------------------------------------------------------------------- | ----------------------- | ----------------------------------------------------------------------------- |
| `GET /`                                                                          | Auth                    | Halaman utama (mengarahkan ke pemilihan akun lewat sidebar)                   |
| `GET /dashboard`, `GET /clients`                                                 | Auth                    | Redirect kompatibilitas ke `/` (`home`)                                       |
| `GET /schedule`                                                                  | Auth                    | Kalender jadwal global lintas klien                                           |
| `GET /schedule/shared/{client}/{token}`                                          | Publik (token)          | Kalender jadwal read-only publik untuk klien (`throttle:90,1`)                |
| `GET /upload-activity`                                                           | Auth                    | Log aktivitas upload video harian (WITA)                                      |
| `GET /clients/{client}`                                                          | `view-client`           | Workspace klien (`?tab=detail\|publish\|content\|insight\|settings\|meta`)    |
| `GET\|POST /clients/{client}/bulk-schedule`                                      | `view-client`           | Editor & submit penjadwalan massal (maks. 30 hari)                            |
| `POST /clients/{client}/bulk-schedule/draft`                                     | `view-client`           | Simpan/lanjutkan bulk draft dengan pengecekan versi UUID                      |
| `POST /clients/{client}/bulk-schedule/presign`                                   | `view-client`           | Generate presigned `PUT` URL batch upload ke Cloudflare R2 (`throttle:90,1`)  |
| `GET\|POST\|DELETE /clients/{client}/schedule-share`                             | `share-client-schedule` | Kelola tautan Share Schedule (Admin saja)                                     |
| `GET /clients/{client}/meta`, `POST .../connect`, `POST .../check`, `DELETE ...` | `manage-workspace`      | Pengelolaan koneksi Meta per klien                                            |
| `GET /clients/meta/add`                                                          | `manage-workspace`      | Alur tambah klien baru langsung dari Meta OAuth (`Choose accounts`)           |
| `GET /users`, `POST /users`, `PUT /users/{user}/clients`                         | `manage-workspace`      | Manajemen akun tim & penugasan klien                                          |
| `POST /clients/{client}/media/presign`                                           | `view-client`           | Generate presigned `PUT` URL direct upload ke Cloudflare R2 (`MEDIA_DISK=r2`) |
| `GET /publication-media/{contentItem}/{asset}`                                   | Signed URL              | Akses publik sementara file media untuk Meta (`MEDIA_DISK=local` saja)        |
| `GET /settings/profile`, `/settings/security`, `/settings/appearance`            | Auth                    | Pengaturan profil, password, 2FA, passkey, dan tema                           |
| `GET /privacy-policy`, `/terms-of-service`, `/data-deletion`                     | Publik                  | Halaman legal untuk konfigurasi Meta App Dashboard                            |
| `GET /_cron/health`                                                              | Publik (ringan)         | Health check untuk melewati tantangan JS hosting pada Puppeteer               |
| `POST /_cron/pending-renders`                                                    | `X-Cron-Token`          | Daftar item bermusik belum terender di R2 beserta presigned `PUT` URL         |
| `POST /_cron/run`                                                                | `X-Cron-Token`          | Eksekusi sinkron publish, confirm IG, dan sync insights (time budget 25 dtk)  |
| `POST /_cron/reports`                                                            | `X-Cron-Token`          | Eksekusi pemrosesan laporan via HTTP cron                                     |
| `POST /api/qstash/{tasks,recovery,insights}`                                     | Upstash Signature       | Webhook QStash opsional (return JSON `404` saat default nonaktif)             |
| `GET /_deploy/{command}?token=...`                                               | `CRON_TOKEN`            | Endpoint deployment whitelist (`migrate`, `clear`, `optimize`)                |

### Perintah Artisan Custom

- `php artisan users:create-admin` — membuat akun admin pertama secara interaktif.
- `php artisan users:make-admin {email?}` — memberikan role `admin` ke akun yang sudah ada.
- `php artisan content:publish-due` — menjalankan dispatch manual konten jatuh tempo (melewati task QStash aktif).
- `php artisan content:confirm-instagram` — menjalankan konfirmasi manual publikasi Instagram yang menggantung.
- `php artisan content:sync-insights` — menjalankan sinkronisasi manual insight konten yang sudah terbit.
- `php artisan qstash:status` — memeriksa status konfigurasi QStash, skema `publication_tasks`, dan heartbeat callback tanpa memanggil provider eksternal.

---

## Pengujian & Quality Check

### Menyiapkan `.env.testing` (Opsional)

Jika file `.env.testing` tidak ada dan `DB_CONNECTION` tidak diset lewat environment OS/CI, test suite otomatis menggunakan **SQLite in-memory** (`:memory:`) lewat [`tests/TestCase.php`](tests/TestCase.php) sehingga database lokal di `.env` tidak tersentuh.

Jika ingin menjalankan test dengan MySQL (menyamai CI GitHub Actions), buat file `.env.testing` dari template [`.env.testing.example`](.env.testing.example):

```bash
cp .env.testing.example .env.testing
php artisan key:generate --env=testing
```

Lalu pastikan database MySQL khusus testing (default: `mixasian_sosmed_test`) sudah dibuat, atau sesuaikan `DB_CONNECTION`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di `.env.testing`.

### Menjalankan Pemeriksaan

Jalankan seluruh rangkaian pemeriksaan CI (`pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pint --parallel --test`, `phpstan analyse`, dan `php artisan test`) dengan satu perintah:

```bash
composer ci:check
```

Untuk development lokal yang sekaligus merapikan formatting/lint frontend (`pnpm run check:fix`) sebelum pemeriksaan:

```bash
composer ci:check-local
```

Atau jalankan masing-masing pemeriksaan secara terpisah:

```bash
# Formatting & lint frontend (Vite Plus)
pnpm run check
pnpm run check:fix

# Type check TypeScript
pnpm run types:check

# Unit test JS (Node test runner)
node --test tests/Unit/*.test.mjs

# Formatting PHP (Laravel Pint)
vendor/bin/pint --test
vendor/bin/pint

# Static analysis PHP (PHPStan / Larastan level 7)
vendor/bin/phpstan analyse

# Test suite PHPUnit (memakai konfigurasi DB test / .env.testing; MySQL 8.4 di CI)
php artisan test --compact
```

---

## Deployment & Catatan Keamanan

- **Penyimpanan `public/storage`**: disk `public` di [`config/filesystems.php`](config/filesystems.php) sudah mengarah langsung ke `public_path('storage')` (khusus shared hosting). Tidak perlu menjalankan `php artisan storage:link` atau membuat folder `public/storage` manual karena media konten memakai `MEDIA_DISK` (`local` di `storage/app/private` atau `r2`).
- **Endpoint `/_deploy/{command}`** mendukung perintah whitelist `migrate`, `clear` (`optimize:clear`), dan `optimize`. Endpoint selalu menolak request dengan `403` jika `DEPLOY_TOKEN` kosong atau tidak cocok menggunakan `hash_equals`.
- **HTTPS wajib** di produksi karena dibutuhkan oleh Meta OAuth redirect URI dan WebAuthn Passkeys.
- **Registrasi publik** hanya aktif saat `APP_ENV=local` di `config/fortify.php` (dinonaktifkan di `testing` dan `production`; hanya reset password, 2FA, dan passkeys yang aktif).
- **Frontend dev & HMR**: `vite.config.ts` menonaktifkan SSR di dev (`inertia({ ssr: false })`) dan mengaktifkan React Compiler (`react({ compiler: true })`), sementara `resources/js/app.tsx` memakai ulang instance `Root` React via `WeakMap` agar HMR tidak membuat root ganda di `#app`. `resources/views/app.blade.php` menambahkan `translate="no"` / `notranslate` untuk mencegah auto-translate browser mengganggu DOM React.
- **Debugbar & `APP_DEBUG`**: pastikan `APP_DEBUG=false` di production. Di lokal, jika muncul error _header too large_ di belakang tunnel Cloudflare, tambahkan `DEBUGBAR_ENABLED=false` lalu jalankan `php artisan config:clear`.
- **Endpoint `/_cron/run` & `/_cron/pending-renders`** selalu menolak request dengan `403` jika `CRON_TOKEN` kosong atau header `X-Cron-Token` tidak cocok menggunakan `hash_equals` (token tidak diterima melalui query string).
- **Isolasi test (`phpunit.xml`)** mengunci `FILESYSTEM_DISK=local` dan `MEDIA_DISK=local` sehingga test suite tetap aman dan tidak pernah menyentuh bucket R2 produksi walaupun `.env` menggunakan `MEDIA_DISK=r2`.
- **CI & Auto deploy FTP (`.github/workflows/deploy.yml`)** menjalankan test suite terhadap service **MySQL `8.4`** (`mixasian_sosmed`), mengecualikan `scripts/**`, `.github/**`, `tests/**`, dan `storage/**` saat upload, serta menangani batas ukuran file `> 980KB` di hosting gratis secara otomatis.
- **Kompresi & cache aset**: `public/.htaccess` sudah dikonfigurasi untuk kompresi dan header cache aset statis.
- **Queue worker & cron** harus selalu berjalan di produksi — baik via Supervisor/cron sistem di VPS, maupun via alur `cron-job.org` → GitHub Actions (`cron-publish.yml`) di shared hosting.
- **Kompatibilitas MySQL**: nama indeks unik pada migrasi `client_content_publications` sudah disesuaikan agar tetap di bawah batas 64 karakter identifier MySQL.
- **Generator test content** (`/clients/{client}/test-content`) hanya diizinkan saat `APP_ENV=local` dan user memiliki izin `manage-workspace`.

---

## Dokumentasi Terkait

- [`docs/PANDUAN-INSTALASI-MIXASIAN.md`](docs/PANDUAN-INSTALASI-MIXASIAN.md) — panduan setup development awal & troubleshooting.
- [`docs/Analisis-PRD-Sistem-Manajemen-dan-Automatisasi-Upload-Konten-untuk-Agency`](docs/Analisis%20PRD%20Sistem%20Manajemen%20dan%20Automatisasi%20Upload%20Konten%20untuk%20Agency.md) — analisis PRD.
- [`docs/Mixasian-Publish-Prototype.html`](docs/Mixasian%20Publish%20Prototype.html) — prototipe UI HTML.
- [`docs/Content-Schedule.figcraft`](docs/Content%20Schedule.figcraft) — referensi desain.

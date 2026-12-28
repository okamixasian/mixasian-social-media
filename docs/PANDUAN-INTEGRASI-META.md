# Panduan Lengkap Setup & Integrasi Meta (Facebook & Instagram)

Panduan ini disusun dari nol untuk pengguna yang **baru pertama kali membuat akun Facebook dan Instagram**, lalu menghubungkannya ke aplikasi **Mixasian Publish** melalui **Meta Graph API** agar aplikasi dapat mengelola/menjadwalkan konten serta memantau metrik (_insights_).

Isi panduan ini mengikuti **dokumentasi Meta terbaru (`v25.0–v27.0`)** dan dicocokkan langsung dengan implementasi aktual di repository:

- [`app/Services/MetaGraph.php`](../app/Services/MetaGraph.php)
- [`app/Services/MetaContentPublisher.php`](../app/Services/MetaContentPublisher.php)
- [`app/Services/MetaPublicationInsights.php`](../app/Services/MetaPublicationInsights.php)
- [`app/Http/Controllers/ClientMetaController.php`](../app/Http/Controllers/ClientMetaController.php)
- [`config/services.php`](../config/services.php)
- [`.env.example`](../.env.example)

---

## Daftar Isi

- [0. Peta Konsep & Jalur API yang Dipakai](#0-peta-konsep--jalur-api-yang-dipakai)
- [Tahap 1 — Persiapkan Akun Facebook & Instagram Baru](#tahap-1--persiapkan-akun-facebook--instagram-baru)
- [Tahap 2 — Buat Facebook Page, Hubungkan ke Instagram & Satukan di Business Portfolio](#tahap-2--buat-facebook-page-hubungkan-ke-instagram--satukan-di-business-portfolio)
- [Tahap 3 — Daftar Meta for Developers & Buat Aplikasi](#tahap-3--daftar-meta-for-developers--buat-aplikasi)
- [Tahap 4 — Konfigurasi Facebook Login for Business (`META_CONFIG_ID`)](#tahap-4--konfigurasi-facebook-login-for-business-meta_config_id)
- [Tahap 5 — Konfigurasi Aplikasi (`Mixasian Publish`)](#tahap-5--konfigurasi-aplikasi-mixasian-publish)
- [Tahap 6 — Hubungkan Akun di Aplikasi & Siklus Hidup Token](#tahap-6--hubungkan-akun-di-aplikasi--siklus-hidup-token)
- [Tahap 7 — Cara Kerja Publikasi & Pemantauan Metrik (Insights)](#tahap-7--cara-kerja-publikasi--pemantauan-metrik-insights)
- [Tahap 8 — Menuju Produksi untuk Klien Eksternal (Live Mode & App Review)](#tahap-8--menuju-produksi-untuk-klien-eksternal-live-mode--app-review)
- [Troubleshooting Cepat](#troubleshooting-cepat)

---

## 0. Peta Konsep & Jalur API yang Dipakai

Meta saat ini memiliki tiga jalur API untuk Instagram:

1. **Instagram API with Facebook Login** (`graph.facebook.com`) — **jalur yang dipakai aplikasi ini** melalui **Facebook Login for Business**. Wajib menautkan **Instagram Professional ↔ Facebook Page**.
2. **Instagram API with Instagram Login** (`graph.instagram.com`) — tidak membutuhkan Facebook Page, tetapi **ditutup untuk aplikasi baru** oleh Meta mulai akhir 2026.
3. **Instagram API with Unified Login** (`graph.facebook.com` + Business Portfolio) — jalur baru Meta untuk integrasi tanpa kewajiban Facebook Page.

Struktur hubungan aset yang **wajib** terbentuk dari bawah ke atas:

```text
Akun Facebook Pribadi (Admin + 2FA)
  └── Meta Business Portfolio (business.facebook.com)
        ├── Facebook Page (minimal izin CREATE_CONTENT)
        │     └── tertaut langsung ke ──▶ Instagram Professional (Business / Creator)
        └── Meta Developer App (developers.facebook.com)
              ├── Product: Facebook Login for Business (META_CONFIG_ID)
              └── Product: Instagram (API Setup with Facebook Login)
                        │
                        ▼  OAuth (/meta/callback)
                 Aplikasi Mixasian Publish
```

---

## Tahap 1 — Persiapkan Akun Facebook & Instagram Baru

Meta menerapkan deteksi anti-spam yang sangat ketat pada akun baru.

### 1.1 Akun Facebook Pribadi

1. Buat akun dengan **nama asli** dan pasang **foto profil** yang jelas.
2. **Verifikasi email dan nomor HP** aktif (SMS OTP).
3. **Aktifkan Two-Factor Authentication (2FA)** melalui _Accounts Center → Password and security → Two-factor authentication_ (disarankan memakai aplikasi Authenticator seperti Google Authenticator). Tanpa 2FA, Meta sering menolak pembuatan aset bisnis maupun akun developer.
4. **Masa pemanasan (_warm-up_)**: **jangan** langsung mendaftar _Meta for Developers_ atau membuat banyak aset dalam hitungan menit setelah membuat akun baru. Gunakan akun secara wajar terlebih dahulu agar tidak terkena _checkpoint_ atau pembatasan otomatis.

### 1.2 Akun Instagram

1. Buat akun Instagram lalu verifikasi email dan/atau nomor HP.
2. **Ubah menjadi Akun Profesional** — wajib karena akun _Personal_ tidak didukung API sama sekali (setelah _Basic Display API_ ditutup permanen):
    - Buka aplikasi Instagram → **Settings and activity → Account type and tools → Switch to professional account**.
    - Pilih **Business** (direkomendasikan untuk brand/agency) atau **Creator**.
3. Lengkapi profil dasar (foto profil, nama, bio, kategori).

---

## Tahap 2 — Buat Facebook Page, Hubungkan ke Instagram & Satukan di Business Portfolio

### 2.1 Buat Facebook Page

1. Dari akun Facebook pribadi, buka menu **Pages → Create new Page**.
2. Isi **nama Page**, **kategori**, **bio**, dan pasang **foto profil** agar Page terlihat sah dan tidak dianggap spam.

### 2.2 Hubungkan Instagram Professional ↔ Facebook Page

Anda bisa memilih **salah satu** dari dua cara di bawah ini (cukup lakukan salah satu, hasilnya sama).

#### Opsi A: Lewat Facebook (Desktop / Browser)

Pastikan Anda sudah menyiapkan username & password Instagram, lalu:

1. Login ke [Facebook](https://www.facebook.com/) melalui browser desktop dengan akun Facebook yang memiliki **Full Control / Admin** atas Page.
2. **Beralih profil ke Facebook Page** tujuan:
    - Klik foto profil di pojok kanan atas → pilih **Switch profile / See all profiles** → klik **Facebook Page** Anda.
3. Setelah berada di dalam profil Page, buka **Settings & privacy → Settings** (atau langsung klik **Settings** di sidebar kiri).
4. Di menu pengaturan Page, pilih **Linked accounts**.
    > Jika menu **Linked accounts** tidak muncul, pastikan Anda benar-benar sudah beralih ke profil **Facebook Page** (bukan profil pribadi) dan memiliki izin **Full control / Admin**.
5. Pilih **Instagram** → klik **Connect account** (atau **View** → **Connect**).
6. Akan muncul ringkasan izin penautan (pengelolaan pesan, komentar, iklan, dan cross-posting) → klik **Continue**.
7. Masukkan **username dan password akun Instagram Professional** pada jendela login yang muncul → klik **Log in**.
8. Ikuti konfirmasi di layar hingga akun Instagram tampil berstatus terhubung di menu **Linked accounts → Instagram**.

#### Opsi B: Lewat Aplikasi Instagram (Mobile)

1. Buka profil akun Instagram Professional Anda → ketuk **Edit profile**.
2. Pada bagian _Public business information_, pilih **Page**.
3. Login ke akun Facebook Anda dan pilih **Facebook Page** yang sudah dibuat di langkah 2.1 (atau buat Page baru bila belum ada).
4. Konfirmasi koneksi hingga nama Facebook Page tampil di pengaturan profil Instagram.

### 2.3 Satukan di Meta Business Portfolio (`business.facebook.com`)

1. Buka [Meta Business Suite / Business Settings](https://business.facebook.com) menggunakan akun Facebook Admin.
2. Buat satu **Business Portfolio** (sebelumnya bernama _Business Manager_) jika belum punya.
3. Pastikan **Facebook Page dan Instagram berada di satu Business Portfolio yang sama**:
    - Buka **Settings → Accounts → Pages** → tambahkan atau klaim Facebook Page Anda.
    - Buka **Settings → Accounts → Instagram accounts** → klik **Add** (atau _Connect your Instagram account_) lalu login ke akun Instagram Anda.
    > **Penting:** Satu akun Instagram Professional hanya boleh terhubung ke **satu** Business Portfolio dalam satu waktu. Pastikan akun IG tidak "nyangkut" di Business Portfolio lain.
4. Buka **Settings → Users → People** → pilih akun Facebook Anda → pastikan Anda memiliki **Full control** (_Everything_ / Admin) pada Facebook Page dan akun Instagram tersebut.
    > Aplikasi ini memvalidasi daftar `tasks` Page di `app/Services/MetaGraph.php`: akun Facebook **wajib** memiliki minimal salah satu izin `CREATE_CONTENT`, `PROFILE_PLUS_CREATE_CONTENT`, atau `PROFILE_PLUS_FULL_CONTROL`.
5. Disarankan mengaktifkan kewajiban 2FA di **Settings → Security Center**.

---

## Tahap 3 — Daftar Meta for Developers & Buat Aplikasi

1. Buka [Meta for Developers](https://developers.facebook.com/) dan login dengan akun Facebook pribadi Anda.
2. Klik **Get Started** → setujui _Platform Terms_ → konfirmasi **email** dan **nomor HP** (OTP).
3. Masuk ke **My Apps → Create App**:
    - Pilih tipe **Business** (pada tampilan dashboard baru berbasis _Use cases_, Anda dapat memilih _Other → Next → Business_, atau pilih use case yang mendukung **Facebook Login for Business** & **Instagram**).
    - **App name**: nama bebas, tetapi **jangan** menggunakan kata merek dagang seperti `Facebook` atau `Instagram`.
    - **App contact email**: email aktif yang dipantau.
    - **Business portfolio**: pilih Business Portfolio yang sudah dibuat di Tahap 2.3.
4. Catat **App ID** dan **App Secret** dari menu **App settings → Basic**.

### 3.1 Lengkapi _App settings → Basic_

Gunakan halaman legal publik yang sudah disediakan aplikasi ini di `routes/web.php`:

- **App domains**: domain publik aplikasi (tanpa `https://`, mis. `mixasian.yzz.me` atau domain tunnel saat testing lokal).
- **Privacy Policy URL**: `https://<domain-anda>/privacy-policy`
- **Terms of Service URL**: `https://<domain-anda>/terms-of-service`
- **User data deletion** → pilih _Data deletion instructions URL_: `https://<domain-anda>/data-deletion`
- **App icon**: ukuran `1024 × 1024` piksel.
- **Category**: mis. _Business and Pages_.
- Klik **Save changes**.

### 3.2 Tambahkan Produk ke Aplikasi

Dari sidebar App Dashboard (**Add products** atau menu **Use cases**), tambahkan:

1. **Facebook Login for Business**
2. **Instagram** (_API Setup with Facebook Login_)

---

## Tahap 4 — Konfigurasi Facebook Login for Business (`META_CONFIG_ID`)

### 4.1 Atur _Client OAuth Settings_

Masuk ke **Facebook Login for Business → Settings**:

- **Client OAuth login**: `Yes`
- **Web OAuth login**: `Yes`
- **Enforce HTTPS**: `Yes`
- **Valid OAuth Redirect URIs**:
    ```text
    https://<domain-anda>/meta/callback
    ```
    URL harus persis sama (skema `https://`, tanpa trailing slash tambahan) dengan `META_REDIRECT_URI` di `.env`. Jika menguji lokal dengan tunnel (`cloudflared` / `ngrok`), daftarkan juga URL `https://<url-tunnel>/meta/callback`.
- Klik **Save changes** (dan gunakan tombol _Check URI_ bila tersedia).

### 4.2 Buat _Configuration_ untuk `META_CONFIG_ID`

Masuk ke **Facebook Login for Business → Configurations → Create configuration**:

1. **Name**: mis. `Mixasian Publish & Insights`
2. **Login variation**: **`General`**
3. **Access token**: **`User access token`**
    > **WAJIB pilih `User access token` (BUKAN `System user access token`)!**  
    > Di `app/Services/MetaGraph.php`, aplikasi menukar authorization `code` melalui `grant_type=fb_exchange_token` menjadi _long-lived User Access Token_, lalu memanggil `me/permissions` dan `me/accounts` untuk menurunkan _Page Access Token_. Flow tersebut dirancang khusus untuk **User access token**.
4. **Assets**: pilih minimal **Pages** dan **Instagram accounts**.
5. **Permissions**: centang **seluruh 8 izin** berikut sesuai pengecekan aktual di aplikasi:

| Permission                  | Status di Aplikasi          | Kegunaan                                                                            |
| --------------------------- | --------------------------- | ----------------------------------------------------------------------------------- |
| `pages_show_list`           | **Wajib connect**           | Menampilkan daftar Facebook Page yang dikelola                                      |
| `pages_read_engagement`     | **Wajib connect & insight** | Membaca engagement, metadata Page, & insights                                       |
| `pages_manage_posts`        | **Wajib connect**           | Memublikasikan Feed/Story/Reels ke Facebook Page                                    |
| `instagram_basic`           | **Wajib connect & insight** | Membaca profil & media Instagram Professional                                       |
| `instagram_content_publish` | **Wajib connect**           | Memublikasikan Feed/Carousel/Reels/Story ke Instagram                               |
| `instagram_manage_insights` | **Wajib metrik IG**         | Membaca `reach`, `views`, dan `total_interactions` IG                               |
| `read_insights`             | **Wajib metrik FB**         | Membaca insights postingan & Reels Facebook                                         |
| `pages_manage_engagement`   | **Wajib metrik FB Reels**   | Diperlukan oleh `MetaPublicationInsights.php` untuk `video_insights` Facebook Reels |

> Tanpa **5 izin pertama**, koneksi di `MetaGraph::authorizedPagePairs()` langsung ditolak. Tanpa **3 izin terakhir**, publikasi tetap berjalan tetapi sinkronisasi metrik akan berstatus `reconnect`. (`public_profile` biasanya terpilih otomatis oleh Meta.)

6. Klik **Create**, lalu salin **Configuration ID** (deretan angka) untuk diisi ke `META_CONFIG_ID`.

---

## Tahap 5 — Konfigurasi Aplikasi (`Mixasian Publish`)

### 5.1 Variabel `.env`

Sesuai `.env.example` dan `config/services.php`:

```env
APP_URL=https://<domain-anda>

META_APP_ID=<App ID dari Tahap 3>
META_APP_SECRET=<App Secret dari Tahap 3>
META_CONFIG_ID=<Configuration ID dari Tahap 4.2>
META_REDIRECT_URI="${APP_URL}/meta/callback"
META_GRAPH_VERSION=v27.0
META_MEDIA_BASE_URL="${R2_PUBLIC_URL}"
```

Jika konfigurasi Laravel sempat di-cache di server, jalankan `php artisan optimize:clear` (atau panggil `/_deploy/clear?token=<DEPLOY_TOKEN>` pada hosting tanpa SSH).

### 5.2 Media URL Publik HTTPS (Wajib untuk Instagram & Video Facebook)

Server Meta akan mengunduh media dari URL HTTPS publik yang dikirim aplikasi saat memublikasikan konten:

- **Produksi (`MEDIA_DISK=r2`)**: gunakan Cloudflare R2 dengan `R2_PUBLIC_URL` HTTPS publik. Jika domain `*.r2.dev` diblokir oleh ISP Indonesia, gunakan **Custom Domain** atau **Cloudflare Worker gratis (`*.workers.dev`)** sebagai proxy baca bucket R2.
- **Lokal (`MEDIA_DISK=local`)**: gunakan tunnel HTTPS (`cloudflared` atau `ngrok`), arahkan `APP_URL` ke URL tunnel tersebut, dan biarkan `META_MEDIA_BASE_URL` mengikuti `APP_URL`.

---

## Tahap 6 — Hubungkan Akun di Aplikasi & Siklus Hidup Token

1. Selama aplikasi berada dalam **Development Mode**, Anda **tidak memerlukan App Review** untuk akun internal. Pastikan akun Facebook yang digunakan untuk login memiliki role **Administrator**, **Developer**, atau **Tester** di **App Dashboard → App roles → Roles** (undangan _Tester_ harus diterima di _Meta for Developers_).
2. Login ke **Mixasian Publish** sebagai **Admin**.
3. Buka tab **Meta** pada klien (`/clients/{client}?tab=meta`) atau menu tambah klien dari Meta (`/clients/meta/add`), lalu klik tombol connect.
4. Pada dialog OAuth Facebook:
    - Pilih pasangan **Facebook Page** dan **akun Instagram** klien (mis. _Opt in to current Pages/Instagram accounts only_).
    - **Wajib centang baik Facebook Page maupun akun Instagram yang tertaut.** Jika hanya salah satu yang dipilih, filter `granular_scopes` di `MetaGraph.php` akan menolak koneksi dengan pesan _"No eligible account pair matches the assets selected in Facebook."_
5. Setelah redirect kembali ke `/meta/callback`, aplikasi secara otomatis:
    - Menukar `code` → short-lived token → long-lived **User Access Token**.
    - Memverifikasi kelima izin publish melalui `me/permissions`.
    - Memeriksa validitas dan masa berlaku token melalui `debug_token`.
    - Mengambil `Page Access Token` beserta `instagram_business_account` melalui `me/accounts`.
    - Menyimpan keduanya secara terenkripsi di database.

### Siklus Hidup Token

| Jenis Token                                                      | Masa Berlaku                        | Catatan                                                                                                            |
| ---------------------------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Long-lived **User Access Token** (`instagram_user_access_token`) | **~60 hari**                        | Dipakai untuk membaca insight IG & mengecek izin `me/permissions`.                                                 |
| **Data Access** (`data_access_expires_at`)                       | **~90 hari**                        | Aplikasi menyimpan batas **tercepat** antara `expires_at` dan `data_access_expires_at`.                            |
| **Page Access Token** (`access_token`)                           | **Tidak kedaluwarsa** secara teknis | Akan **langsung tidak valid** jika password Facebook diganti, akses Page dicabut, atau aplikasi dihapus oleh user. |

Gunakan tombol pengecekan token di tab **Meta** secara berkala. Jika status berubah menjadi `needs_reconnect`, cukup lakukan **Reconnect** dari tab yang sama.

---

## Tahap 7 — Cara Kerja Publikasi & Pemantauan Metrik (Insights)

### Publikasi Konten

- **Instagram** (`MetaContentPublisher.php`): mengikuti alur 2 langkah resmi Meta (`POST /{ig-user-id}/media` untuk membuat container → polling `status_code` hingga `FINISHED` → `POST /{ig-user-id}/media_publish`). Foto dan cover Reel IG **wajib berformat JPEG** (otomatis dikonversi di sisi klien saat platform Instagram dipilih).
- **Facebook**: mendukung Feed (`/photos` + `/feed`), Photo Story (`/photo_stories`), serta Reels & Video Story (`rupload.facebook.com/video-upload/{video_id}`).

### Metrik / Insights (Pembaruan Graph API `v25–v27`)

Meta telah **menghapus** metrik lama seperti `impressions`, `plays`, `post_impressions`, dan `post_impressions_unique`. Aplikasi ini menggunakan skema metrik terbaru di `MetaPublicationInsights.php`:

| Platform & Format            | Edge              | Metrik yang Diminta                                                                    |
| ---------------------------- | ----------------- | -------------------------------------------------------------------------------------- |
| **Instagram** (semua format) | `/insights`       | `reach`, `views`, `total_interactions`                                                 |
| **Facebook Reels**           | `/video_insights` | `post_impressions_unique`, `fb_reels_total_plays`, `post_video_likes_by_reaction_type` |
| **Facebook Post / Story**    | `/insights`       | `post_total_media_view_unique`, `post_media_view`, `post_reactions_by_type_total`      |

> **Catatan Story Instagram:** Metrik Story IG hanya tersedia selama **24 jam pertama** setelah terbit. Setelah melewati 24 jam, aplikasi mempertahankan snapshot terakhir yang berhasil diambil.

Pastikan penjadwal otomatis berjalan:

- **Lokal / VPS**: jalankan `php artisan queue:work --queue=content-publishing` dan `php artisan schedule:work` (`content:publish-due` tiap 1 menit, `content:confirm-instagram` tiap 2 menit, `content:sync-insights` tiap 15 menit).
- **Shared hosting tanpa daemon**: panggil `POST /_cron/run` secara berkala melalui alur `cron-job.org` → GitHub Actions (`.github/workflows/cron-publish.yml`).

---

## Tahap 8 — Menuju Produksi untuk Klien Eksternal (Live Mode & App Review)

| Skenario Penggunaan                                                                                                          | Apakah Perlu App Review?                                                            |
| ---------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Hanya untuk **internal agency**, dan semua pemilik akun FB ditambahkan sebagai **Admin / Developer / Tester** di _App Roles_ | **Tidak wajib** (cukup _Development Mode_ / _Standard Access_).                     |
| **Klien eksternal** (user umum di luar _App Roles_) login & menghubungkan akun sendiri                                       | **WAJIB** _Business Verification_ + _App Review_ (_Advanced Access_) + _Live Mode_. |

Jika mengajukan **App Review** untuk ke-8 permission di atas:

1. **Business Verification**: buka _Business Settings → Security Center → Business Verification_, unggah dokumen legal usaha (akta/NIB/rekening/tagihan resmi) dengan nama dan alamat **persis sama** dengan profil Business Portfolio.
2. **Syarat API Call Aktif**: Meta mewajibkan aplikasi melakukan **minimal 1 panggilan API live** untuk **setiap** permission yang diajukan dalam 30 hari terakhir sebelum submit.
3. **Pengajuan per Permission**: pada _App Review → Permissions and features_, ajukan _Advanced Access_ disertai:
    - Penjelasan spesifik cara fitur bekerja (contoh: _"Menjadwalkan postingan carousel dan menampilkan grafik jangkauan postingan pada dashboard klien"_).
    - **Screencast (rekaman layar)** end-to-end: login ke aplikasi → dialog OAuth & centang izin → memublikasikan konten hingga muncul di IG/FB → membuka dashboard metrik insights.
    - Kredensial akun demo bagi reviewer Meta jika diminta.
4. **Estimasi waktu review**: umumnya **1–3 minggu** per putaran review. Setelah disetujui, ubah status App dari _Development_ ke **Live**.

---

## Troubleshooting Cepat

| Gejala / Pesan                                                     | Penyebab Umum & Solusi                                                                                                                                                      |
| ------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Menu **Linked accounts** tidak muncul di Facebook                  | Anda masih memakai profil pribadi (belum _Switch profile_ ke Facebook Page) atau akun Anda bukan Admin / _Full control_ Page.                                               |
| Muncul pesan _"Instagram's creator marketplace..."_                | Tidak terkait fitur publishing/insights — itu fitur kolaborasi brand/creator. Abaikan atau lewati.                                                                          |
| `Meta did not grant pages_manage_posts, ...`                       | Izin belum ditambahkan ke `META_CONFIG_ID` atau tidak dicentang saat dialog OAuth. Perbarui Configuration lalu reconnect.                                                   |
| `No eligible Facebook Page was found`                              | Akun IG masih _Personal_, belum tertaut ke Facebook Page, atau akun FB tidak memiliki task `CREATE_CONTENT` / _Full control_ pada Page.                                     |
| `No eligible account pair matches the assets selected in Facebook` | Saat dialog OAuth, Anda hanya mencentang Facebook Page atau hanya akun Instagram saja. Reconnect dan pastikan **keduanya** dicentang.                                       |
| Error `Valid OAuth Redirect URI` / mismatch                        | `META_REDIRECT_URI` di `.env` tidak persis sama dengan URL di _Facebook Login for Business → Settings_.                                                                     |
| Error _header too large_ saat callback tunnel                      | `fruitcake/laravel-debugbar` aktif di belakang tunnel; tambahkan `DEBUGBAR_ENABLED=false` di `.env` lalu jalankan `php artisan config:clear`.                               |
| Konten terbit tetapi status insight `reconnect`                    | Salah satu dari `instagram_manage_insights`, `read_insights`, atau `pages_manage_engagement` belum ada di `META_CONFIG_ID`, atau token User telah kedaluwarsa (60/90 hari). |
| Gagal publish gambar ke Instagram                                  | File bukan JPEG (wajib JPEG), atau URL `R2_PUBLIC_URL` / tunnel tidak dapat diakses secara publik lewat HTTPS oleh server Meta.                                             |

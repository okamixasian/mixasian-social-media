# ERD · Mixasian Social Media Reporting

Model data logis untuk tahap awal. PK berarti primary key dan FK berarti foreign key. Setiap diagram memakai nama entitas yang sama dengan modul terkait di [Class Diagram](CLASS_DIAGRAM.md).

<a id="m1"></a>

## 1. Akun dan penugasan klien

```mermaid
erDiagram
    CLIENT ||--o{ ASSIGNMENT : client_id
    USER_ACCOUNT ||--o{ ASSIGNMENT : user_id
    CLIENT |o--o{ AUDIT_EVENT : client_id
    USER_ACCOUNT |o--o{ AUDIT_EVENT : actor_id

    USER_ACCOUNT {
        uuid id PK
        string role
        string name
        string email UK
        string status
    }
    CLIENT {
        uuid id PK
        string name
        string timezone
        string status
    }
    ASSIGNMENT {
        uuid id PK
        uuid client_id FK
        uuid user_id FK
        datetime starts_at
        datetime ends_at "opsional"
    }
    AUDIT_EVENT {
        uuid id PK
        uuid client_id FK "opsional"
        uuid actor_id FK "opsional"
        string action
        string object_type
        string object_key
        datetime occurred_at
        json change_summary
    }
```

USER_ACCOUNT.role berisi SUPERADMIN atau STRATEGIST. ASSIGNMENT hanya diperlukan untuk Strategist. Cegah dua penugasan aktif untuk pasangan pengguna dan klien yang sama. Simpan tanggal berakhir saat akses dicabut. Catat perubahan pengguna tanpa klien pada AUDIT_EVENT dengan client_id kosong.

<a id="m2"></a>

## 2. Periode dan Generate Report

```mermaid
erDiagram
    CLIENT ||--o{ CONNECTION : client_id
    USER_ACCOUNT ||--o{ CONNECTION : connected_by
    META_CREDENTIAL |o--o| CONNECTION : credential_ref
    CONNECTION ||--o{ ASSET : connection_id
    ASSET ||--o{ PUBLICATION : asset_id
    ASSET ||--o{ SYNC_RUN : asset_id

    REPORT ||--o{ GENERATION : report_id
    USER_ACCOUNT ||--o{ GENERATION : requested_by
    GENERATION ||--o{ SYNC_RUN : generation_id
    GENERATION {
        uuid id PK
        uuid report_id FK
        uuid requested_by FK
        datetime requested_at
        string status
        string failure_reason "opsional"
    }
    CONNECTION {
        uuid id PK
        uuid client_id FK
        string status
        uuid connected_by FK
        uuid credential_ref FK, UK "opsional saat terputus"
        datetime created_at
        datetime updated_at
        json permission_check
        datetime verified_at "opsional"
        datetime valid_from
        datetime valid_until "opsional"
    }
    META_CREDENTIAL {
        uuid id PK
        string meta_user_id
        text user_access_token "terenkripsi"
        text page_access_token "terenkripsi"
        datetime user_token_expires_at
        datetime page_token_expires_at "opsional"
        datetime data_access_expires_at "opsional"
    }
    ASSET {
        uuid id PK
        uuid connection_id FK
        string platform
        string meta_id
        string display_name
    }
    PUBLICATION {
        uuid id PK
        uuid asset_id FK
        string meta_post_id
        string format
        datetime published_at
        string permalink "opsional"
        string excerpt "opsional"
        string promotion_status
    }
    SYNC_RUN {
        uuid generation_id FK
        uuid id PK
        uuid asset_id FK
        string source_kind
        datetime period_start
        datetime period_end
        datetime started_at
        datetime finished_at "opsional"
        string status
        string reason "opsional"
    }
```

REPORT menetapkan klien dan periode. Hanya tindakan Generate membuat GENERATION. Batasi satu proses aktif per laporan. SYNC_RUN mencatat pembacaan sumber di dalam proses itu. Simpan interval aktual untuk data utama dan pembanding. Pastikan ASSET milik klien yang sama. Satu koneksi aktif memuat satu Page dan satu Instagram Professional. Identitas publikasi unik per aset dan meta_post_id.

### Struktur database koneksi Meta

Pemetaan 18 field untuk Connect Meta. Kunci internal memakai UUID agar sesuai dengan CLIENT dan USER_ACCOUNT. Simpan ID eksternal sebagai teks dan waktu dalam UTC.

| Field                    | Tipe data     | Kolom ERD                                | Keterangan                                                           |
| ------------------------ | ------------- | ---------------------------------------- | -------------------------------------------------------------------- |
| `id`                     | UUID          | `CONNECTION.id`                          | Kunci utama koneksi.                                                 |
| `client_id`              | UUID          | `CONNECTION.client_id`                   | FK ke CLIENT.id.                                                     |
| `connected_by`           | UUID          | `CONNECTION.connected_by`                | FK ke USER_ACCOUNT.id dari sesi Super Admin saat menghubungkan akun. |
| `meta_user_id`           | VARCHAR(255)  | `META_CREDENTIAL.meta_user_id`           | ID pengguna Facebook dalam lingkup aplikasi Meta.                    |
| `facebook_page_id`       | VARCHAR(255)  | `ASSET.meta_id`                          | ID Page untuk platform FACEBOOK.                                     |
| `facebook_page_name`     | VARCHAR(255)  | `ASSET.display_name`                     | Nama Page untuk FACEBOOK.                                            |
| `instagram_account_id`   | VARCHAR(255)  | `ASSET.meta_id`                          | ID akun Professional untuk platform INSTAGRAM.                       |
| `instagram_username`     | VARCHAR(255)  | `ASSET.display_name`                     | Username Instagram tanpa awalan @.                                   |
| `user_access_token`      | TEXT          | `META_CREDENTIAL.user_access_token`      | User Access Token terenkripsi.                                       |
| `page_access_token`      | TEXT          | `META_CREDENTIAL.page_access_token`      | Page Access Token terenkripsi untuk Page terpilih.                   |
| `user_token_expires_at`  | DATETIME      | `META_CREDENTIAL.user_token_expires_at`  | Batas berlaku User Token yang diberikan Meta.                        |
| `page_token_expires_at`  | DATETIME NULL | `META_CREDENTIAL.page_token_expires_at`  | Batas berlaku Page Token jika tersedia.                              |
| `data_access_expires_at` | DATETIME NULL | `META_CREDENTIAL.data_access_expires_at` | Batas akses data jika tersedia.                                      |
| `permissions`            | JSON          | `CONNECTION.permission_check`            | Daftar izin yang diberikan dan izin yang masih kurang.               |
| `connection_status`      | VARCHAR(32)   | `CONNECTION.status`                      | CONNECTED, EXPIRED, PERMISSION_REVOKED atau DISCONNECTED.            |
| `last_validated_at`      | DATETIME NULL | `CONNECTION.verified_at`                 | Waktu pemeriksaan terakhir, kosong sebelum pemeriksaan pertama.      |
| `created_at`             | DATETIME      | `CONNECTION.created_at`                  | Waktu pembuatan koneksi.                                             |
| `updated_at`             | DATETIME      | `CONNECTION.updated_at`                  | Waktu perubahan terakhir.                                            |

**Aturan integritas dan keamanan**

- Batasi satu koneksi aktif per klien. Terapkan `UNIQUE (connection_id, platform)` pada ASSET. Sebelum aktivasi, pastikan Instagram Professional tertaut ke Page yang dipilih. Saat mengganti pasangan, validasi pasangan baru sebelum menutup koneksi lama agar laporan sebelumnya tetap dapat ditelusuri.
- Koneksi aktif wajib memiliki satu `credential_ref` yang menunjuk ke `META_CREDENTIAL.id`. Setiap pasangan menyimpan kredensialnya sendiri. Saat koneksi diputus, kosongkan referensi dan hapus kredensial lokal terkait dalam satu transaksi. Pertahankan riwayat koneksi dan aset.
- `valid_from` dan `valid_until` mencatat masa penggunaan koneksi klien. Saat Generate Report, backend memeriksa penugasan Strategist, kecocokan aset, izin dan masa berlaku akses secara terpisah. Tanggal kedaluwarsa kosong tidak menjamin token masih sah.
- Hanya layanan integrasi di backend yang boleh membaca token. Simpan kunci enkripsi di luar database. Jangan sertakan token atau referensi privat dalam respons yang dikirim ke frontend, log, audit, input AI atau PDF.

<a id="m3"></a>

## 3. Kondisi Data, metrik dan Top 3 Organik serta Ads

```mermaid
erDiagram
    SYNC_RUN ||--o{ OBSERVATION : run_id
    METRIC ||--o{ OBSERVATION : metric_id
    PUBLICATION |o--o{ OBSERVATION : publication_id
    OBSERVATION ||--o{ RECONCILIATION : observation_id
    USER_ACCOUNT ||--o{ RECONCILIATION : reviewer_id

    METRIC {
        uuid id PK
        string platform
        string code
        string level
        string unit
        string definition
        int revision
    }
    OBSERVATION {
        uuid id PK
        uuid run_id FK
        uuid metric_id FK
        uuid publication_id FK "opsional"
        datetime period_start
        datetime period_end
        string scope
        decimal value "opsional"
        string quality
        string reason "opsional"
        datetime observed_at
    }
    RECONCILIATION {
        uuid id PK
        uuid observation_id FK
        uuid reviewer_id FK
        decimal reference_value "opsional"
        string timezone
        string verdict
        string explanation "opsional"
        datetime checked_at
    }
```

OBSERVATION menyimpan nilai nol sebagai angka. Jika nilai kosong, simpan alasannya. Publikasi dan proses pengambilan harus merujuk ke aset yang sama. Bedakan waktu pengukuran, rentang data, definisi metrik dan cakupan organik, berbayar atau Total. RECONCILIATION mencatat pembandingan manual.

<a id="m4"></a>

## 4. Analisis dan penyusunan laporan

```mermaid
erDiagram
    CLIENT ||--o{ REPORT : client_id
    REPORT ||--o{ REPORT_VERSION : report_id
    CONNECTION ||--o{ REPORT_VERSION : connection_id
    REPORT_VERSION ||--o{ REPORT_INPUT : version_id
    OBSERVATION ||--o{ REPORT_INPUT : observation_id
    REPORT_VERSION ||--o{ RANKED_ITEM : version_id
    OBSERVATION ||--o{ RANKED_ITEM : observation_id
    REPORT_VERSION ||--o{ RECOMMENDATION : version_id
    REPORT_VERSION ||--o{ REPORT_SOURCE : version_id
    SYNC_RUN ||--o{ REPORT_SOURCE : run_id

    GENERATION ||--o{ REPORT_VERSION : generation_id
    USER_ACCOUNT ||--o{ REPORT_VERSION : author_id
    REPORT_VERSION |o--o{ REPORT_VERSION : parent_id
    REPORT {
        uuid id PK
        uuid client_id FK
        date start_date
        date end_date
        string timezone
    }
    REPORT_VERSION {
    json template
        uuid id PK
        uuid report_id FK
        uuid connection_id FK
        int version_no
        uuid generation_id FK
        uuid author_id FK
        uuid parent_id FK "opsional"
        string status
        json snapshot
        string summary "opsional"
        string pdf_ref "opsional"
        datetime created_at
    }
    REPORT_INPUT {
        uuid id PK
        uuid version_id FK
        uuid observation_id FK
        string purpose
    }
    RANKED_ITEM {
    string category
        uuid id PK
        uuid version_id FK
        uuid observation_id FK
        int position
    }
    RECOMMENDATION {
        uuid id PK
        uuid version_id FK
        int ordinal
        string action
        string success_measure
        string rationale
        json evidence_keys
    }
    REPORT_SOURCE {
        uuid id PK
        uuid version_id FK
        uuid run_id FK
    }
```

REPORT unik menurut klien, tanggal mulai, tanggal akhir dan zona waktu. Tanggal akhir minimal sama dengan awal. REPORT_VERSION unik per laporan dan nomor versi. GENERATION, CONNECTION, REPORT_SOURCE dan REPORT_INPUT harus sesuai klien dan rentang yang diminta. Satu revisi mempertahankan generation_id dan menunjuk versi asal melalui parent_id. Setiap RANKED_ITEM harus mengacu pada tayangan organik atau berbayar terverifikasi sesuai kategori. Posisi 1–3 unik per versi, platform dan kategori. Simpan hanya posisi yang terisi. Versi valid tetap memuat tiga rekomendasi.

<a id="m5"></a>

## 5. Preview dan edit manual

```mermaid
erDiagram
    REPORT_VERSION ||--o{ PREVIEW : version_id
    USER_ACCOUNT ||--o{ PREVIEW : user_id
    PREVIEW {
        uuid id PK
        uuid version_id FK
        uuid user_id FK
        datetime viewed_at
        string status
    }
```

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan preview. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan preview baru. Simpan perubahan teks atau template sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

<a id="m6"></a>

## 6. Unduhan PDF atau DOCX dan WhatsApp

```mermaid
erDiagram
    PREVIEW ||--o{ DOWNLOAD : preview_id
    DOWNLOAD {
    string format
        uuid id PK
        uuid preview_id FK
        datetime requested_at
        string status
        string error_code "opsional"
    }
```

DOWNLOAD mengikuti PREVIEW ke akun dan versi. Periksa kembali hak pengguna yang sama, versi pilihan, status valid dan kecocokan PDF sebelum menyediakan file. Catatan unduhan tidak mewakili pesan atau status penerimaan WhatsApp.

## Pemeriksaan integritas

Tolak relasi data lintas klien, permintaan dari akun nonaktif dan penggunaan preview orang lain. Uji dua pengguna yang mengedit laporan secara bersamaan, pencabutan akses setelah preview dan unduhan dari versi lama. Lihat [skenario penerimaan](PRD.md#uji).

Model ini memisahkan konsep bisnis. [Model penyimpanan](../../specs/001-generate-reports/data-model.md) mengelompokkan bukti dan peringkat dalam evidence, mengunci template per versi dan mencatat format unduhan dalam peristiwa. Satu proses dapat memiliki draf tanpa versi. Satu versi dapat memiliki banyak preview dan unduhan.

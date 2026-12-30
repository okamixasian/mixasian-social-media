# CD-02 · Periode dan Generate Report

Dari Reports klien aktif, pilih kelompok periode atau buka modal Generate Report. Ambil seluruh publikasi yang dapat dibaca berdasarkan waktu terbit di zona klien, termasuk unggahan dari luar Mixasian. Filter dan pembukaan versi tidak memanggil Meta.

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

```mermaid
classDiagram
class Generation {
    -uuid id
    -uuid report_id
    -uuid requested_by
    -datetime requested_at
    -string status
    -string failure_reason
}
class Connection {
    -uuid id
    -uuid client_id
    -string status
    -string credential_ref
    -json permission_check
    -datetime verified_at
    -datetime valid_from
    -datetime valid_until
}
class Asset {
    -uuid id
    -uuid connection_id
    -string platform
    -string meta_id
    -string display_name
}
class Publication {
    -uuid id
    -uuid asset_id
    -string meta_post_id
    -string format
    -datetime published_at
    -string permalink
    -string excerpt
    -string promotion_status
}
class SyncRun {
    -uuid generation_id
    -uuid id
    -uuid asset_id
    -string source_kind
    -datetime period_start
    -datetime period_end
    -datetime started_at
    -datetime finished_at
    -string status
    -string reason
}
Client "1" -- "0..*" Connection : client_id
Connection "1" -- "0..*" Asset : connection_id
Asset "1" -- "0..*" Publication : asset_id
Asset "1" -- "0..*" SyncRun : asset_id
Report "1" -- "0..*" Generation : report_id
UserAccount "1" -- "0..*" Generation : requested_by
Generation "1" -- "0..*" SyncRun : generation_id
class GenerationService {
    +validateRange(start, end) Boolean
    +generate(actor, report) Generation
    +collect(generation, asset) SyncRun
}
GenerationService ..> Generation : menggunakan
GenerationService ..> Connection : menggunakan
GenerationService ..> Asset : menggunakan
GenerationService ..> Publication : menggunakan
GenerationService ..> SyncRun : menggunakan
GenerationService ..> AccessService : periksa akses
```

## Aturan

REPORT menetapkan klien dan periode. Hanya tindakan Generate membuat GENERATION. Batasi satu proses aktif per laporan. SYNC_RUN mencatat pembacaan sumber di dalam proses itu. Simpan interval aktual untuk data utama dan pembanding. Pastikan ASSET milik klien yang sama. Satu koneksi aktif memuat satu Page dan satu Instagram Professional. Identitas publikasi unik per aset dan meta_post_id.

## Contoh

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017, FR-020
Uji U05, U06, U07, U08, U09, U24, U25, U27
Kasus penggunaan UC06, UC07, UC08, UC09, UC27

[AD-02](../activity-diagram/02-sinkronisasi.md) · [DFD-02](../dfd-level-1/02-meta.md) · [FC-02](../flowchart/02-sinkronisasi-dan-kesehatan-data.md) · [SD-02](../sequence-diagram/02-sinkronisasi.md)

# DFD-02 · Periode dan Generate Report

Dari Reports klien aktif, pilih kelompok periode atau buka modal Generate Report. Ambil seluruh publikasi yang dapat dibaca berdasarkan waktu terbit di zona klien, termasuk unggahan dari luar Mixasian. Filter dan pembukaan versi tidak memanggil Meta.

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

```mermaid
flowchart LR
U["Superadmin atau Strategist"]
N21(["2.1 · Periksa akses dan tanggal"])
N23(["2.3 · Simpan hasil proses"])
N22(["2.2 · Baca data Meta"])
M["Meta"]
S1[("S1 · Akun dan klien")]
S2[("S2 · Generate dan data Meta")]
P3(["3.0 · Periksa dan hitung"])
U -->|D05 · Klien, tanggal dan perintah Generate| N21
N23 -->|D06 · Progres atau kendala sumber| U
N22 -->|D07 · Permintaan data sesuai periode| M
M -->|D08 · Akun, izin, metrik dan publikasi| N22
S1 -->|Akses, zona dan pasangan akun| N21
N23 -->|Proses dan hasil Generate| S2
N23 -->|Identitas proses selesai| P3
P3 -->|Alasan data tertahan| N23
S2 -->|Proses aktif| N21
N21 -->|Permintaan valid| N22
N22 -->|Hasil tiap sumber| N23
```

## Aturan

2.1 Periksa akses dan tanggal

2.2 Baca data Meta

2.3 Simpan hasil proses

REPORT menetapkan klien dan periode. Hanya tindakan Generate membuat GENERATION. Batasi satu proses aktif per laporan. SYNC_RUN mencatat pembacaan sumber di dalam proses itu. Simpan interval aktual untuk data utama dan pembanding. Pastikan ASSET milik klien yang sama. Satu koneksi aktif memuat satu Page dan satu Instagram Professional. Identitas publikasi unik per aset dan meta_post_id.

## Contoh

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017, FR-020
Uji U05, U06, U07, U08, U09, U24, U25, U27
Kasus penggunaan UC06, UC07, UC08, UC09, UC27

[AD-02](../activity-diagram/02-sinkronisasi.md) · [CD-02](../class-diagram/02-meta.md) · [FC-02](../flowchart/02-sinkronisasi-dan-kesehatan-data.md) · [SD-02](../sequence-diagram/02-sinkronisasi.md)

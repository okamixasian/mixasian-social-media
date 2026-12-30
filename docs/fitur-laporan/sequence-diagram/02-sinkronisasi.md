# SD-02 · Periode dan Generate Report

Dari Reports klien aktif, pilih kelompok periode atau buka modal Generate Report. Ambil seluruh publikasi yang dapat dibaca berdasarkan waktu terbit di zona klien, termasuk unggahan dari luar Mixasian. Filter dan pembukaan versi tidak memanggil Meta.

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
participant M as Meta
U->>A: Pilih klien dan tanggal
A-->>U: Tampilkan periode tanpa membaca Meta
U->>A: Generate Report
A->>D: Periksa akses, tanggal dan proses aktif
alt Tidak valid
 A-->>U: Tolak sebelum panggilan Meta
else Sudah berjalan
 A-->>U: Tampilkan progres yang sama
else Permintaan baru
 A->>D: Catat proses dan periode
 A->>M: Periksa izin dan identitas pasangan
 alt Izin dan identitas sesuai
 loop Tiap platform dan halaman
 A->>M: Minta data periode dan pembanding
 M-->>A: Nilai, status dan halaman berikutnya
 A->>D: Simpan hasil tanpa duplikasi
 end
 A-->>U: Tampilkan progres
 else Akses gagal
 A-->>U: Tahan laporan dan minta perbaikan koneksi
 end
end
```

## Aturan

REPORT menetapkan klien dan periode. Hanya tindakan Generate membuat GENERATION. Batasi satu proses aktif per laporan. SYNC_RUN mencatat pembacaan sumber di dalam proses itu. Simpan interval aktual untuk data utama dan pembanding. Pastikan ASSET milik klien yang sama. Satu koneksi aktif memuat satu Page dan satu Instagram Professional. Identitas publikasi unik per aset dan meta_post_id.

## Contoh

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017, FR-020
Uji U05, U06, U07, U08, U09, U24, U25, U27
Kasus penggunaan UC06, UC07, UC08, UC09, UC27

[AD-02](../activity-diagram/02-sinkronisasi.md) · [CD-02](../class-diagram/02-meta.md) · [DFD-02](../dfd-level-1/02-meta.md) · [FC-02](../flowchart/02-sinkronisasi-dan-kesehatan-data.md)

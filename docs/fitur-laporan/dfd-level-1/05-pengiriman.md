# DFD-05 · Pratinjau dan edit manual

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

```mermaid
flowchart LR
U["Superadmin atau Strategist"]
N51(["5.1 · Periksa akses dan versi"])
N53(["5.3 · Simpan versi unik dan catat pratinjau"])
S1[("S1 · Akun dan klien")]
S4[("S4 · Draf, versi dan pratinjau")]
N52(["5.2 · Tampilkan atau validasi perubahan"])
U -->|D11 · Pilihan versi, template dan teks| N51
N53 -->|D12 · Pratinjau atau kesalahan revisi| U
S1 -->|Hak klien terkini| N51
S4 -->|Draf, versi dan bukti| N51
N53 -->|Versi, template dan pratinjau pengguna| S4
N51 -->|Versi yang dapat diakses| N52
N52 -->|Halaman atau teks revisi| N53
```

## Aturan

5.1 Periksa akses dan versi

5.2 Tampilkan atau validasi perubahan

5.3 Simpan versi unik dan catat pratinjau

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan pratinjau. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan pratinjau baru. Simpan perubahan teks atau template sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

Kebutuhan FR-010, FR-012, FR-017, FR-018, FR-023
Uji U04, U16, U17, U18, U19, U20, U21, U30
Kasus penggunaan UC18, UC19, UC20, UC21, UC30

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [CD-05](../class-diagram/05-jadwal.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md) · [SD-05](../sequence-diagram/05-jadwal-persetujuan.md)

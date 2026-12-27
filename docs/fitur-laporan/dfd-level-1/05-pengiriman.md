# DFD-05 · Pratinjau dan edit manual

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md)

Aktifkan **Unduh PDF** setelah pengguna membuka pratinjau versi terbaru dan semua halaman berhasil ditampilkan. Jika ia mengubah teks, nonaktifkan unduhan sampai perubahan dibatalkan atau revisi disimpan dan ditinjau kembali. Periksa ulang akses dan versi di server saat mengunduh.

```mermaid
flowchart LR
U["Superadmin atau Strategist"]
N51(["5.1 · Periksa akses dan versi"])
N53(["5.3 · Catat pratinjau atau revisi"])
S1[("S1 · Akun dan klien")]
S4[("S4 · Versi dan pratinjau")]
N52(["5.2 · Tampilkan atau validasi perubahan"])
U -->|D11 · Pilihan versi dan perubahan teks| N51
N53 -->|D12 · Pratinjau atau kesalahan revisi| U
S1 -->|Hak klien terkini| N51
S4 -->|Versi dan bukti| N51
N53 -->|Revisi dan pratinjau pengguna| S4
N51 -->|Versi yang dapat diakses| N52
N52 -->|Halaman atau teks revisi| N53
```

## Aturan

5.1 Periksa akses dan versi

5.2 Tampilkan atau validasi perubahan

5.3 Catat pratinjau atau revisi

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan pratinjau. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan pratinjau baru. Simpan perubahan teks sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Pengguna lain harus membuka v2 sebelum melanjutkan.

Kebutuhan FR-010, FR-012, FR-017, FR-018
Uji U04, U16, U17, U18, U19, U20, U21
Kasus penggunaan UC18, UC19, UC20, UC21

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [CD-05](../class-diagram/05-jadwal.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md) · [SD-05](../sequence-diagram/05-jadwal-persetujuan.md)

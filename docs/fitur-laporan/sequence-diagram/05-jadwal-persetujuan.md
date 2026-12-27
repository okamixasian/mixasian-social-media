# SD-05 · Pratinjau dan edit manual

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md)

Aktifkan **Unduh PDF** setelah pengguna membuka pratinjau versi terbaru dan semua halaman berhasil ditampilkan. Jika ia mengubah teks, nonaktifkan unduhan sampai perubahan dibatalkan atau revisi disimpan dan ditinjau kembali. Periksa ulang akses dan versi di server saat mengunduh.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
U->>A: Buka pratinjau
A->>D: Periksa akses dan versi terbaru
alt Akses ditolak atau halaman gagal dimuat
 A-->>U: Unduhan tidak tersedia
else Hak valid dan halaman tampil
A-->>U: Tampilkan pratinjau
U->>A: Konfirmasi halaman tampil
A->>D: Catat pratinjau pengguna dan versi
opt Edit manual
 U->>A: Simpan teks dan nomor versi asal
 A->>D: Periksa akses dan versi asal
 alt Hak hilang, konflik atau isi keliru
 A-->>U: Tolak perubahan dan jelaskan alasannya
 else Valid
 A->>D: Simpan revisi dengan versi asal
 A-->>U: Tampilkan pratinjau baru
 U->>A: Konfirmasi halaman revisi tampil
 A->>D: Catat pratinjau revisi
 end
end
end
```

## Aturan

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan pratinjau. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan pratinjau baru. Simpan perubahan teks sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Pengguna lain harus membuka v2 sebelum melanjutkan.

Kebutuhan FR-010, FR-012, FR-017, FR-018
Uji U04, U16, U17, U18, U19, U20, U21
Kasus penggunaan UC18, UC19, UC20, UC21

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [CD-05](../class-diagram/05-jadwal.md) · [DFD-05](../dfd-level-1/05-pengiriman.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md)

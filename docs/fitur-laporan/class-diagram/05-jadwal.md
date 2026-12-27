# CD-05 · Pratinjau dan edit manual

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md)

Aktifkan **Unduh PDF** setelah pengguna membuka pratinjau versi terbaru dan semua halaman berhasil ditampilkan. Jika ia mengubah teks, nonaktifkan unduhan sampai perubahan dibatalkan atau revisi disimpan dan ditinjau kembali. Periksa ulang akses dan versi di server saat mengunduh.

```mermaid
classDiagram
class Preview {
    -uuid id
    -uuid version_id
    -uuid user_id
    -datetime viewed_at
    -string status
}
ReportVersion "1" -- "0..*" Preview : version_id
UserAccount "1" -- "0..*" Preview : user_id
class ReviewService {
    +open(actor, version) Preview
    +saveRevision(actor, baseVersion, text) ReportVersion
}
ReviewService ..> Preview : menggunakan
ReviewService ..> AccessService : periksa akses
```

## Aturan

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan pratinjau. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan pratinjau baru. Simpan perubahan teks sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Pengguna lain harus membuka v2 sebelum melanjutkan.

Kebutuhan FR-010, FR-012, FR-017, FR-018
Uji U04, U16, U17, U18, U19, U20, U21
Kasus penggunaan UC18, UC19, UC20, UC21

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [DFD-05](../dfd-level-1/05-pengiriman.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md) · [SD-05](../sequence-diagram/05-jadwal-persetujuan.md)

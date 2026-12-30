# SD-05 · Pratinjau dan edit manual

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
U->>A: Buka pratinjau
A->>D: Periksa akses dan versi pilihan
alt Akses ditolak atau halaman gagal dimuat
 A-->>U: Unduhan tidak tersedia
else Hak valid dan halaman tampil
A-->>U: Tampilkan pratinjau
U->>A: Konfirmasi halaman tampil
A->>D: Konfirmasi semua halaman untuk sesi, versi dan render
opt Edit manual
 U->>A: Simpan teks, template dan nomor versi asal
 A->>D: Periksa perubahan, akses dan versi asal terkini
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

PREVIEW mencatat pengguna yang benar-benar berhasil menampilkan pratinjau. Status gagal tidak mengizinkan pengunduhan. Setiap revisi memerlukan pratinjau baru. Simpan perubahan teks atau template sebagai REPORT_VERSION baru dalam satu transaksi dengan pemeriksaan versi asal.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

Kebutuhan FR-010, FR-012, FR-017, FR-018, FR-023
Uji U04, U16, U17, U18, U19, U20, U21, U30
Kasus penggunaan UC18, UC19, UC20, UC21, UC30

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [CD-05](../class-diagram/05-jadwal.md) · [DFD-05](../dfd-level-1/05-pengiriman.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md)

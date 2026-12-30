# AD-05 · Pratinjau dan edit manual

[Activity Diagram](../ACTIVITY_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

```mermaid
flowchart TD
A(["Mulai"]) --> B["Pengguna · Periksa halaman web dan pilih edit bila perlu"]
B --> C{"Ada perubahan yang ingin disimpan?"}
C -->|Ya| D["Validasi teks, template, akses dan versi asal"]
C -->|Tidak| E["Pertahankan versi semula"]
D --> H{"Isi berbeda, valid dan versi masih sama?"}
H -->|Tidak| Z([Tolak simpan dan jelaskan masalah])
H -->|Ya| I[Simpan revisi baru]
I --> F["Buka kembali pratinjau versi yang berlaku"]
E --> F
F --> G(["Unduhan tersedia setelah semua halaman tampil"])
```

## Aturan

Superadmin dan Strategist yang berhak dapat menyunting ringkasan dan tiga rekomendasi. Kunci angka, periode, peringkat, label dan tautan sumber. Batal membuang perubahan. Generate New Report memeriksa bukti lalu mencatat versi asal, penyunting dan waktu. Tolak jika versi asal sudah berubah.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

Kebutuhan FR-010, FR-012, FR-017, FR-018, FR-023
Uji U04, U16, U17, U18, U19, U20, U21, U30
Kasus penggunaan UC18, UC19, UC20, UC21, UC30

[CD-05](../class-diagram/05-jadwal.md) · [DFD-05](../dfd-level-1/05-pengiriman.md) · [FC-05](../flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md) · [SD-05](../sequence-diagram/05-jadwal-persetujuan.md)

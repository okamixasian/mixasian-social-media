# FC-05 · Pratinjau dan edit manual

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

```mermaid
flowchart TD
A([Buka versi pilihan]) --> B{Semua halaman tampil?}
B -->|Tidak| C[Unduhan nonaktif, coba lagi]
C --> A
B -->|Ya| D{Revisi versi terkini?}
D -->|Tidak| E([Periksa syarat unduh])
D -->|Ya| F[Ubah narasi atau template]
F -->|Batal| A
F -->|Simpan| G{Akses dan versi masih sesuai?}
G -->|Akses hilang| H([Tolak])
G -->|Versi berubah| A
G -->|Ya| I{Isi valid dan berubah?}
I -->|Tidak| F
I -->|Ya| J[Simpan versi baru dan batalkan konfirmasi lama]
J --> A
```

## Aturan

1. Buka **Pratinjau** di web. Tampilkan halaman PDF sesuai urutan, nama klien, rentang, zona waktu, nomor versi dan status kelengkapan. Jika tampilannya sudah sesuai, pengguna dapat langsung mengunduh.
2. Pilih **Edit laporan** untuk mengubah ringkasan setiap platform dan tiga rekomendasi. Tampilkan sumber di samping teks. Angka dari Meta, perhitungan, tautan, tanggal, peringkat dan cakupan terkunci.
3. **Batal** mengembalikan teks semula. **Generate New Report** memeriksa klaim dan jumlah rekomendasi. Tunjukkan kesalahan pada bagian terkait. Jika valid, simpan versi baru beserta penyunting, waktu dan versi asal.
4. Tampilkan kembali pratinjau hasil revisi. Bila orang lain menyimpan lebih dulu, jangan timpa pekerjaannya. Minta pengguna membuka versi terbaru.
5. **Download PDF** atau **Download DOCX** memberikan berkas dari versi yang sedang ditinjau. Saat pembuatan gagal, tampilkan **Coba lagi** tanpa mengambil ulang data. Jangan mengganti berkas dengan versi lama.

Contoh nama berkas untuk periode khusus adalah `Mixasian_NamaKlien_2026-11-05_2026-11-12_v2.pdf`. Riwayat menyimpan versi sebelumnya untuk penelusuran dan unduhan ulang setelah pratinjau. Jika ingin memperbarui data, gunakan **Generate ulang** secara terpisah dari edit teks.

## Contoh

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

Kebutuhan FR-010, FR-012, FR-017, FR-018, FR-023
Uji U04, U16, U17, U18, U19, U20, U21, U30
Kasus penggunaan UC18, UC19, UC20, UC21, UC30

[AD-05](../activity-diagram/05-jadwal-persetujuan.md) · [CD-05](../class-diagram/05-jadwal.md) · [DFD-05](../dfd-level-1/05-pengiriman.md) · [SD-05](../sequence-diagram/05-jadwal-persetujuan.md)

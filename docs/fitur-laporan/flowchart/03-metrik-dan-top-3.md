# FC-03 · Kondisi Data, metrik dan Top 3 Organik serta Ads

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan Organik dan Ads secara terpisah berdasarkan tayangan terverifikasi masing-masing.

```mermaid
flowchart TD
A([Periksa dua platform]) --> B{Akun dan publikasi lengkap serta ada metrik sah?}
B -->|Tidak| Z([Tahan laporan])
B -->|Ya| C[Hitung per platform dan format]
C --> D[Saring konten organik dengan tautan aktif dan waktu ukur sebanding]
D --> E[Keluarkan iklan, nilai gabungan dan tayangan tanpa bukti organik]
E --> F{Ada kandidat organik?}
F -->|Tidak| G[Jelaskan mengapa peringkat kosong]
F -->|Ya| H[Urutkan tayangan organik dan ambil maksimal tiga]
H --> I{Kurang dari tiga?}
I -->|Ya| J[Jelaskan jumlah konten yang memenuhi syarat]
I -->|Tidak| K([Tampilkan Top 3 Organik])
J --> K
G --> L[Lanjut tanpa peringkat organik]
K --> M{Ada bukti tayangan berbayar?}
L --> M
M -->|Ya| N[Top 3 Ads per platform]
M -->|Tidak| O[Ads N/A dengan alasan]
```

## Aturan

| Kondisi per platform                                                                                         | Keputusan                          | Informasi untuk tim                                                                 |
| ------------------------------------------------------------------------------------------------------------ | ---------------------------------- | ----------------------------------------------------------------------------------- |
| Koneksi tidak valid, akun gagal, daftar publikasi gagal, interval wajib berlubang atau halaman belum selesai | Tahan unduhan PDF                  | Aset, periode, langkah gagal, langkah perbaikan                                     |
| Empat metrik akun periode pilihan seluruhnya tidak tersedia                                                  | Tahan meski daftar konten berhasil | Tunjukkan alasan tiap metrik dan tindakan pemulihan                                 |
| Pengambilan selesai, setidaknya satu metrik akun sah dan metrik lain terbatas secara terdokumentasi          | Boleh lanjut dengan N/A            | Tampilkan alasan spesifik. Nilai 0 valid memenuhi syarat.                           |
| Tidak ada publikasi setelah seluruh halaman dan periode dikonfirmasi                                         | Boleh lanjut dengan nol publikasi  | Kosongkan peringkat dan jangan membuat bukti konten fiktif                          |
| Tidak ada pembanding historis meski pengambilan periode pilihan tuntas                                       | Boleh lanjut tanpa klaim perubahan | Tampilkan tanggal awal tersedianya data dan penyebab                                |
| Ketidaklengkapan belum dapat dijelaskan                                                                      | Tahan bila menyangkut sumber utama | Periksa izin, batas interval dan halaman tersisa sebelum mengklasifikasikan batasan |

Untuk setiap kombinasi platform dan metrik, pengguna yang berwenang mencatat aset, tanggal, zona, cakupan, definisi, waktu ambil, nilai mentah, tampilan Meta Business Suite, selisih, bukti tersensor, status dan pemeriksa. Gunakan angka lengkap. Jika hanya ada angka singkat seperti 34,7K, catat keterbatasan pembulatan. Status yang tersedia adalah cocok, selisih dijelaskan, belum sebanding atau tidak tersedia. Selisih yang belum diketahui sebabnya harus diselidiki sebelum angka dipakai sebagai padanan. Gunakan [lembar validasi](../gpt/05-metrik-dan-validasi.xlsx) sebagai acuan.

Karena pengambilan hanya dilakukan saat Generate, Story lama dan jumlah pengikut di batas periode mungkin tidak tersedia. Jangan mengganti riwayat dengan jumlah pengikut saat ini. Tampilkan N/A beserta alasannya. Untuk reach, jangan jumlahkan pengguna unik dari potongan tanggal yang berbeda.

1. Ambil publikasi Page dari M21 dan media Instagram dari M10. P01 dan D01 membantu mengenali format. Hilangkan duplikat menurut platform, aset dan ID. Filter tanggal terbit dalam periode pilihan.
2. Kelompokkan foto, video, Reel, carousel/album, teks/tautan dan lainnya sesuai bukti. Kategori harus saling lepas. Sajikan Story dari M16 dan arsipnya sebagai bagian tersendiri agar jumlah Feed tidak bertambah karena Story.
3. Tampilkan jumlah per format, jumlah yang terukur, total tayangan terukur dan rata-rata per konten yang memiliki nilai sebanding. Bila penyebut nol, tampilkan N/A. Jumlah kategori harus sama dengan jumlah publikasi untuk populasi yang dijelaskan.
4. Pisahkan Facebook dan Instagram. Saring publikasi organik dalam rentang terpilih yang memiliki tautan aktif dan tayangan organik terverifikasi. Periksa sumber tayangan per konten, misalnya melalui P07 untuk Facebook. Jika hanya tersedia angka gabungan, keluarkan konten itu dari peringkat.
5. Gunakan judul **Top 3 Organik**. Tampilkan hanya konten yang lolos pemeriksaan. Jika tidak ada, tulis “Belum ada konten dengan tayangan organik yang dapat diverifikasi untuk periode ini.” Nilai Total tetap boleh muncul pada ringkasan metrik dengan label yang jelas.
6. Urutkan berdasarkan tayangan organik terbanyak. Jika sama, dahulukan tanggal terbit paling awal, lalu ID terkecil menurut urutan teks. Ambil maksimal tiga. Tampilkan format, tanggal terbit, cuplikan, tautan, tayangan organik dan waktu ukur. Nol yang terkonfirmasi tetap sah. Jelaskan hasil yang kurang dari tiga. Peringkat kosong saja tidak menghalangi unduhan.
7. Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

## Ads Performance

Top 3 Ads per platform memakai publikasi periode pilihan dengan tautan aktif dan tayangan berbayar yang terverifikasi untuk periode dan waktu ukur sebanding. Urutkan menurun, lalu waktu terbit paling awal dan ID terkecil sebagai teks. Tandai alasan jika kurang dari tiga. Tanpa bukti, tampilkan N/A dan lanjutkan laporan. Larang substitusi Total atau organik.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016, FR-022
Uji U10, U11, U12, U13, U14, U15, U29
Kasus penggunaan UC10, UC11, UC12, UC13, UC29

[AD-03](../activity-diagram/03-metrik-top-3.md) · [CD-03](../class-diagram/03-metrik.md) · [DFD-03](../dfd-level-1/03-laporan.md) · [SD-03](../sequence-diagram/03-metrik-top-3.md)

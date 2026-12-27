# Kendala dan batasan API

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

**51 dari 63 request lulus kedua pemeriksaan.** Enam mendapat HTTP 200 tanpa data yang dibutuhkan. Enam ditolak Meta. Newman 6.2.3 menjalankan 126 pemeriksaan, 108 lulus dan 18 gagal. Kode keluar 1 mencerminkan kegagalan pemeriksaan.

Akun Oka Mixasian, Graph API v27.0. Eksekusi final berlangsung 21 Desember 2026 pukul 16.40–16.41 WITA.

| Request  | Hasil                                                               | Tindakan                                                                  |
| -------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| F07      | HTTP 400, #100. Meta menolak page_consumptions_by_consumption_type. | Jangan gunakan untuk Link clicks. Pertahankan sebagai tes kompatibilitas. |
| S01–S05  | HTTP 400, #10. Meta menyebut penonton Story belum cukup.            | Ulangi dengan Story aktif yang memiliki lebih banyak penonton.            |
| I01, I03 | HTTP 200, daftar kosong pada dua metrik pengikut.                   | Coba akun yang memenuhi syarat. Jangan catat nol.                         |
| D02      | HTTP 200, daftar anak kosong pada foto tunggal.                     | Gunakan ID carousel dan jalankan D02 sendiri.                             |
| P04, P05 | HTTP 200, rincian klik dan reaksi berupa objek kosong.              | Uji post yang punya aktivitas terukur.                                    |
| P06      | HTTP 200 tanpa shares.                                              | Biarkan nilai tidak tersedia. M22 hanya memeriksa komentar dan reaksi.    |

## Catatan perbandingan dengan log manual

M05 kini memberikan media_count 1, sesuai dengan satu foto di M10. Perbedaan di log awal sudah tidak muncul. M16 memberikan satu ID Story.

| Temuan                                                                                                        | Dampak dan penanganan                                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Semua angka insight yang kembali bernilai 0.                                                                  | Penyebab belum terbukti. Ulangi pada periode beraktivitas dan cocokkan dengan Business Suite.                                                                       |
| Titik harian uji 7, 18–20 berakhir 19 dan 20 Desember 2026 pukul 08.00 UTC. Foto dan post terbit 21 Desember. | Sampel terbit setelah titik terakhir. Ambil periode baru yang mencakup waktu penerbitan.                                                                            |
| Uji 5 mencatat `media_count=0`, sedangkan uji 10 menemukan satu foto.                                         | Waktu request tidak tercatat lengkap. Ulangi berdekatan dan simpan waktu pengambilan. Gunakan daftar ID untuk jumlah publikasi bulanan.                             |
| Uji 22 hanya membuktikan reaksi dan komentar 0.                                                               | Simpan `shares` sebagai tidak tersedia. Uji dengan postingan yang diketahui pernah dibagikan. Perlakukan `caption` dan `message` yang hilang sebagai data opsional. |
| Uji 19 dan 23 memiliki `title=null`.                                                                          | Gunakan `name` sebagai kunci metrik. Baca nilai melalui `data[].values[].value` atau `data[].total_value.value` sesuai bentuk hasil.                                |
| Pengujian foto dan post memakai `lifetime`.                                                                   | Tampilkan waktu pengambilan. Pisahkan performa sepanjang umur konten dari aktivitas yang terjadi dalam bulan berjalan.                                              |
| Penonton unik bisa muncul di beberapa hari.                                                                   | Jangan menjumlahkan reach harian. Jika agregat unik bulan kalender tidak tersedia, tandai keterbatasan. Periode 28 hari tidak mewakili setiap bulan.                |
| Uji 18 dan 8 secara eksplisit mencakup iklan atau promosi.                                                    | Beri label **total**. Jangan mengklaim organik bila cakupan belum diketahui.                                                                                        |
| Satu Story ditemukan, tanpa statistik.                                                                        | Gunakan data yang tersedia saat Generate dan cantumkan waktu ukur. Uji foto, carousel, Reels dan Story terpisah. Ikuti pagination tanpa mencatat URL berisi token.  |

## Pengujian ulang dan kegagalan

- **#190 tentang Page Access Token.** Pilih token Page yang sesuai. Periksa identitas melalui `/me?fields=id,name`. Jika akses dicabut, hentikan proses dan tawarkan koneksi ulang.
- **#100 tentang reactions.** Gunakan ID postingan dari uji 21 untuk uji 22. ID Page hanya menunjukkan Halaman.
- Dua error tersebut berasal dari percakapan pengujian sebelumnya. Keduanya tidak termasuk dalam 23 respons pada log.
- Untuk kegagalan sementara, ulangi dengan jeda terbatas. Untuk izin atau metrik tidak valid, catat kode, versi dan nama metrik tanpa kredensial. Jika data utama gagal, tahan unduhan dan tampilkan alasan kepada pengguna.

## Batas dokumentasi

[Meta Page Insights](https://developers.facebook.com/docs/graph-api/reference/insights/) menyebut syarat 100 likes, histori hingga dua tahun, serta maksimum 90 hari per rentang query. Log dengan `fan_count=0` tetap mengembalikan struktur bernilai nol. Uji ulang pada Page aktif sebelum menyimpulkan kelengkapan data.

[Instagram Insights](https://developers.facebook.com/docs/instagram-platform/instagram-api-with-facebook-login/insights/) menyebut retensi metrik pengguna hingga 90 hari. Beberapa metrik membutuhkan minimal 100 pengikut, termasuk [follows_and_unfollows](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights). Simpan riwayat sendiri sesuai kebutuhan dan izin.

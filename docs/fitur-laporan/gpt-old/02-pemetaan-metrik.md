# Pemetaan metrik akun dan konten

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

Kolom contoh menyalin angka yang tampil pada halaman 2–3 [laporan L’Graine](../REPORT-L%27GRAINE-NOV-2026.pdf). Angka berakhiran K sudah dibulatkan. Persentase menunjukkan perubahan yang dicetak dalam laporan. Akun uji Oka Mixasian berbeda, sehingga angka contoh hanya menjadi acuan kebutuhan.

| Platform  | Metrik               | Contoh 28 hari | Perubahan | Bukti uji Oka atau kandidat                                                              |
| --------- | -------------------- | -------------: | --------: | ---------------------------------------------------------------------------------------- |
| Facebook  | Views                |          34,7K |   +133,3% | Uji 18, `page_media_view`. Total termasuk iklan.                                         |
| Facebook  | Viewers              |          20,3K |   +110,9% | Uji 19, `page_total_media_view_unique`. Verifikasi padanan reach.                        |
| Facebook  | Content interactions |             30 |     +200% | Uji 20, `page_post_engagements`. Cek cakupan interaksi Reels.                            |
| Facebook  | Link clicks          |            352 |   +156,9% | P04 kosong. F07 ditolak. F06 tidak menghitung semua klik tautan.                         |
| Facebook  | Visits               |            182 |   +139,5% | F01 page_views_total menghasilkan dua nilai 0.                                           |
| Facebook  | Follows              |              6 |     +100% | F02 page_daily_follows menghasilkan dua nilai 0. F05 menunjukkan posisi pengikut.        |
| Instagram | Views                |         123,7K |    −71,5% | Uji 6, `views`. Kartu juga menampilkan 21 views Facebook. Pisahkan platform.             |
| Instagram | Reach                |          63,1K |    −56,5% | Uji 7, `reach` harian. R05 menghasilkan agregat 0 untuk rentang parsial.                 |
| Instagram | Content interactions |            193 |    +46,2% | Uji 8, `total_interactions`. Total termasuk promosi.                                     |
| Instagram | Link clicks          |           1,1K |    −69,6% | I02 menghasilkan 0 untuk tindakan kontak profil. Cakupan berbeda dari klik semua tautan. |
| Instagram | Visits               |             2K |    −50,8% | Uji 9, `profile_views` menghitung kunjungan profil.                                      |
| Instagram | Follows              |             90 |     +260% | I01 dan I03 mengembalikan daftar kosong. Pengikut baru belum diketahui.                  |

Sembilan kandidat menghasilkan angka. M01–M23 mengulang pengujian manual. Belum ada pasangan nilai API dan Business Suite pada akun serta periode yang sama.

## Aturan laporan bulanan

- **Periode.** Tampilkan bulan kalender dan zona waktu. Bandingkan dengan bulan kalender sebelumnya. Grafik 28 hari pada contoh melintasi November–Desember.
- **Perubahan.** Hitung nilai kini dikurangi nilai sebelumnya. Bagi selisih dengan nilai sebelumnya untuk persentase. Tampilkan “tidak tersedia” bila data hilang atau pembagi nol.
- **Pengikut.** Simpan `followers_count` pada akhir bulan dari uji 5 dan 17. Selisih dua posisi akhir bulan menunjukkan pertumbuhan bersih. Follows hanya menghitung tambahan pengikut.
- **Publikasi.** Ambil semua halaman hasil, filter waktu publikasi, lalu hitung ID unik per platform. Hitung satu carousel sebagai satu publikasi. Untuk Story, gunakan arsip yang direkam selama periode.
- **Format.** Kelompokkan Instagram menurut jenis produk dan media. P01 mengonfirmasi format photo pada satu post. Tampilkan jumlah dan rata-rata views per format dengan periode pengukuran setara.
- Untuk **Top 3 Organik**, pilih maksimal tiga publikasi organik per platform dalam periode laporan. Wajib ada tautan aktif dan jumlah tayangan organik yang terverifikasi dengan waktu ukur sebanding. Keluarkan iklan, tayangan gabungan dan data yang belum jelas sumbernya. Urutkan dari tayangan organik terbanyak, lalu tanggal terbit paling awal dan ID terkecil menurut urutan teks. Tampilkan format, tautan, nilai dan waktu ukur. Jika hanya ada 0–2 hasil, jelaskan alasannya tanpa mengisi posisi kosong dengan Views Total.
- **Bukti konten.** Log memuat [foto Feed](https://www.instagram.com/p/DhM8UXHIxZX/) dan [post Facebook](https://www.facebook.com/122103559227587616/posts/122103559035587616). Keduanya memiliki 0 views lifetime saat diuji. Status promosi belum diketahui.
- **Analisis.** Kenaikan di akhir periode bisa terjadi saat hasil antarperiode turun. Kaitkan tiap kesimpulan dengan angka dan contoh konten. Tiga rekomendasi bulan berikutnya perlu menyebut bukti, tindakan dan ukuran keberhasilan. Data uji saat ini belum mendukung pemilihan format unggulan.

Halaman 8 mencatat event Linktree. Halaman 9 memuat reach iklan, impressions, kunjungan profil, biaya per hasil, CTR, belanja dan follows. Keduanya di luar target organik dan tidak masuk hitungan 12 metrik akun.

Saat ini peringkat hanya memuat konten organik. Top 3 Ads Performance akan memakai daftar konten iklan tersendiri pada tahap berikutnya.

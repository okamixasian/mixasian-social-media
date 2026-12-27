# 02 · Pemetaan metrik akun dan konten

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

Kolom contoh menyalin angka yang tampil pada halaman 2–3 [laporan L’Graine](../REPORT-L%27GRAINE-NOV-2026.pdf). Angka berakhiran K sudah dibulatkan. Persentase menunjukkan perubahan yang dicetak dalam laporan. Akun uji Oka Mixasian berbeda, sehingga angka contoh hanya menjadi acuan kebutuhan.

Lihat [katalog GET dan izin](01-endpoint-dan-izin.md) berdasarkan ID.

| Platform  | Metrik               | Contoh 28 hari | Perubahan | Bukti uji Oka atau kandidat                                                                                     |
| --------- | -------------------- | -------------: | --------: | --------------------------------------------------------------------------------------------------------------- |
| Facebook  | Views                |          34,7K |   +133,3% | M18/R01 · page_media_view. Total termasuk iklan. Uji F08 untuk pemisahan.                                       |
| Facebook  | Viewers              |          20,3K |   +110,9% | M19/R02 · page_total_media_view_unique. Kandidat penonton unik, belum setara reach bulanan.                     |
| Facebook  | Content interactions |             30 |     +200% | M20/R03 · page_post_engagements. Cek cakupan Reels dan jenis interaksi.                                         |
| Facebook  | Link clicks          |            352 |   +156,9% | P04 · post_clicks_by_type per post, lifetime. Belum ada angka seluruh Page untuk periode ini.                   |
| Facebook  | Visits               |            182 |   +139,5% | F01 · page_views_total. Dua nilai harian 0.                                                                     |
| Facebook  | Follows              |              6 |     +100% | F02 · page_daily_follows. F05 menunjukkan posisi pengikut. Validasi definisi F02.                               |
| Instagram | Views                |         123,7K |    −71,5% | M06/R04 · views. Kartu PDF juga menyebut 21 views Facebook. Pisahkan lintas platform.                           |
| Instagram | Reach                |          63,1K |    −56,5% | M07/R05 · reach. Total termasuk iklan. I05 viewers memakai definisi berbeda.                                    |
| Instagram | Content interactions |            193 |    +46,2% | M08/R06 · total_interactions. Total termasuk promosi.                                                           |
| Instagram | Link clicks          |           1,1K |    −69,6% | I10 · website_clicks hanya ke situs. S07 hanya tautan Story. I02 tombol kontak. Belum ada padanan seluruh klik. |
| Instagram | Visits               |             2K |    −50,8% | M09/R07 · profile_views. Jumlah kunjungan, bukan orang unik.                                                    |
| Instagram | Follows              |             90 |     +260% | I01 · follows_and_unfollows menurut follow_type. I03 · follower_count harian. Keduanya kosong.                  |

Sembilan dari dua belas kartu memiliki kandidat yang menghasilkan angka di uji awal. Klik tautan di kedua platform dan Follows Instagram masih perlu pembanding. Tidak satu pun kartu sudah direkonsiliasi dengan akun dan periode Business Suite yang sama.

## Konten dan format · halaman 5–7

| Bagian                        | Facebook                                                                                      | Instagram                                                                                                                                         |
| ----------------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| Publikasi, tanggal dan tautan | M21 · published_posts, created_time, permalink_url. P02 juga dapat memuat kiriman pengunjung. | M10 · media, timestamp, permalink, caption. M16 untuk Story aktif.                                                                                |
| Format dan visual             | P01 · attachments, media_type dan type.                                                       | M10/D01 · media_product_type dan media_type. Gunakan thumbnail_url untuk video, media_url jika tersedia atau permalink. D02 hanya untuk carousel. |
| Views dan audiens             | M23 · post_media_view. Uji P07 untuk segmen iklan. P03 · penonton unik post.                  | M11 · views dan M12 · reach. Pisahkan Reels dari video Feed.                                                                                      |
| Respons konten                | M22 · total komentar dan reaksi. P05 · rincian reaksi. P06 · shares.count.                    | M10 · like_count dan comments_count. D03–D05 · likes, comments dan reposts. M13–M15 · saved, shares dan total_interactions.                       |
| Story                         | Belum ada pemetaan Facebook Story terverifikasi dalam koleksi ini.                            | M16 lalu S01–S07 · views, reach, replies, shares, total_interactions, navigation dan link_clicks.                                                 |

Halaman 5 menampilkan 15 baris, termasuk Story. Tiga nilai views tertinggi yang terlihat adalah 61 ribu, 120 dan 104. Jangan otomatis menyebutnya Top 3 organik. Periksa status promosi dan tanggal dahulu. Deskripsi tema video pada halaman 7 perlu tinjauan editorial. Nama file atau caption saja tidak membuktikan isi visual.

## Linktree dan Events Manager · halaman 8

X01 meminta statistik Pixel per event. Periksa nama event, interval dan jumlah pada data per jam sebelum melakukan agregasi. PageView 136, lima event menu masing-masing 9, BIH Sanur 8 dan Gianyar 6 merupakan angka contoh. Event Pixel dapat berulang untuk orang yang sama. Pastikan Pixel dan pemetaan event memang terkait Linktree klien.

Status Active, Used by, Integration, Event match quality (contoh 6,1/10) dan Last received perlu diperiksa di Events Manager. Statistik X01 belum membuktikan kesetaraan kolom tersebut. Jangan memakai waktu awal agregasi sebagai waktu event terakhir.

## Iklan · halaman 9

**Top 3 Ads Performance** direncanakan untuk tahap berikutnya. Bagian ini memakai daftar konten iklan milik klien pada periode yang dipilih. Hitung peringkatnya secara terpisah dari Top 3 Organik. Metrik utama dan cara mengurutkan iklan belum diputuskan. Jangan otomatis memakai tayangan, belanja atau jumlah klik sebagai ukuran keberhasilan.

Untuk merencanakan peringkat, periksa data per iklan dan kecocokan identitas kontennya. Agregat kampanye tidak cukup untuk menentukan tiga konten terbaik.

B01/B04 membaca level campaign. B02/B03 membaca level ad. Gunakan akun, atribusi, mata uang dan tanggal yang sama dengan Ads Manager. Pisahkan hasil iklan dari kinerja organik.

| Kolom                   |  Contoh kampanye | Field Ads Insights atau perhitungan                                                         |
| ----------------------- | ---------------: | ------------------------------------------------------------------------------------------- |
| Campaign, Ad, Objective | Lgraine Campaign | campaign_name, ad_name pada level ad, objective. Cocokkan sasaran dengan konfigurasi iklan. |
| Reach                   |           76.402 | reach pada level campaign. Jangan menjumlahkan reach tiga iklan.                            |
| Impressions             |          135.449 | impressions berlaku di Ads Insights.                                                        |
| Results                 |            1.509 | Cocokkan results dengan instagram_profile_visits untuk sasaran kunjungan profil.            |
| Cost per result         |            Rp727 | cost_per_result untuk hasil yang sama. Cek silang Rp1.096.302 dibagi 1.509, sekitar Rp727.  |
| CTR (all)               |            1,24% | ctr dalam persen.                                                                           |
| Amount spent            |      Rp1.096.302 | spend dan account_currency.                                                                 |
| Instagram follows       |              107 | instagram_profile_follow. Angka 101 pada narasi merujuk satu iklan.                         |

[Referensi kolom Ads Insights](https://developers.facebook.com/docs/graph-api/reference/adaccount/insights/). Field tersedia dalam referensi. Ketersediaan nilainya masih perlu diuji pada kampanye yang memiliki aktivitas.

## Aturan laporan bulanan

- **Periode.** Tampilkan bulan kalender dan zona waktu. Bandingkan dengan bulan kalender sebelumnya. Grafik 28 hari pada contoh melintasi November–Desember.
- **Perubahan.** Hitung nilai kini dikurangi nilai sebelumnya. Bagi selisih dengan nilai sebelumnya untuk persentase. Tampilkan “tidak tersedia” bila data hilang atau pembagi nol.
- **Pengikut.** Simpan `followers_count` pada akhir bulan dari M05 dan M17. Selisih dua posisi akhir bulan menunjukkan pertumbuhan bersih. Follows hanya menghitung tambahan pengikut.
- **Publikasi.** Ambil semua halaman hasil, filter waktu publikasi, lalu hitung ID unik per platform. Hitung satu carousel sebagai satu publikasi. Untuk Story, gunakan arsip yang direkam selama periode.
- **Format.** Kelompokkan Instagram menurut jenis produk dan media. P01 mengonfirmasi format photo pada satu post. Tampilkan jumlah dan rata-rata views per format dengan periode pengukuran setara.
- Untuk **Top 3 Organik**, pilih maksimal tiga publikasi organik per platform dalam periode laporan. Wajib ada tautan aktif dan jumlah tayangan organik yang terverifikasi dengan waktu ukur sebanding. Keluarkan iklan, tayangan gabungan dan data yang belum jelas sumbernya. Urutkan dari tayangan organik terbanyak, lalu tanggal terbit paling awal dan ID terkecil menurut urutan teks. Tampilkan format, tautan, nilai dan waktu ukur. Jika hanya ada 0–2 hasil, jelaskan alasannya tanpa mengisi posisi kosong dengan Views Total.
- **Bukti konten.** Log memuat [foto Feed](https://www.instagram.com/p/DhM8UXHIxZX/) dan [post Facebook](https://www.facebook.com/122103559227587616/posts/122103559035587616). Keduanya memiliki 0 views lifetime saat diuji. Status promosi belum diketahui.
- **Analisis.** Kenaikan di akhir periode bisa terjadi saat hasil antarperiode turun. Kaitkan tiap kesimpulan dengan angka dan contoh konten. Tiga rekomendasi bulan berikutnya perlu menyebut bukti, tindakan dan ukuran keberhasilan. Data uji saat ini belum mendukung pemilihan format unggulan.

Halaman 10 memerlukan masukan tim untuk rencana kampanye. Tandai rekomendasi AI sebagai usulan dan lampirkan bukti metrik serta contoh konten.

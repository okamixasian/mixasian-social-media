# Hasil live Postman · 22 Desember 2026

Oka Mixasian · Graph API v27.0 · Newman · 05.07–05.09 WITA

**72 GET pada run utama, seluruhnya HTTP 200.** Dari 146 pemeriksaan, 135 lulus dan 11 gagal. Sebanyak 61 request lulus seluruh pemeriksaan. Dalam tujuh GET kontrol, enam request diulang dan D02 dicoba menggunakan foto tunggal sebagai kasus negatif. Seluruh 73 ID mendapat respons, tetapi D02 belum diuji dengan album. [Bukti tersensor](hasil-live-2026-12-22.json)

**Setelah memeriksa respons**, 63 request memenuhi kebutuhan pemeriksaan data, 9 tidak lengkap, 1 menunggu carousel. Hasil ini tidak mengesahkan kesetaraan angka dengan Business Suite. R01–R07 menggunakan 1 hingga 21 Desember 2026 sebagai parameter, B01–B04 memakai November 2026, X01 memakai interval bawaan. Nilai kosong tidak dihitung nol.

## Koreksi interpretasi

F08 dan P07 mengembalikan dimensi langsung di values[].is_from_ads. Pemeriksaan ketiga koleksi hanya mencari breakdowns atau value berbentuk objek. Pada uji kontrol, kedua segmen memiliki label string 0 dan 1 dengan value numerik. Untuk pemeriksaan berikutnya, periksa label dan angka pada baris yang sama. Jangan menjumlahkan segmen melintasi periode atau menganggap label yang hilang bernilai nol.

## Hasil per ID

| Request                                             | HTTP awal | Tes lulus | Evaluasi           | Bukti atau tindak lanjut                                                |
| --------------------------------------------------- | --------: | --------: | ------------------ | ----------------------------------------------------------------------- |
| A01 Izin pengguna                                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M02 Akses Page                                      |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M03 Ambil token Page hanya jika kosong              |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M01 Identitas Page                                  |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M04 Akun Instagram terhubung                        |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M17 Profil Facebook                                 |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M18 page_media_view                                 |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M19 page_total_media_view_unique                    |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M20 page_post_engagements                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F01 page_views_total                                |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F02 page_daily_follows                              |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F03 page_daily_follows_unique                       |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F04 page_daily_unfollows_unique                     |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F05 page_follows                                    |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F06 page_total_actions                              |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| F08 Views menurut sumber iklan                      |       200 |       2/3 | Data terkonfirmasi | Rincian tersedia di values[].is_from_ads. Sampel 0 organik dan 0 iklan. |
| M21 Publikasi Page                                  |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M22 Reaksi dan komentar                             |       200 |       2/2 | Lulus              | 2 reaksi, 2 komentar. Shares tidak tersedia.                            |
| M23 Views post                                      |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| P01 Format postingan                                |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| P02 Feed untuk pemeriksaan silang                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| P03 post_total_media_view_unique                    |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| P04 post_clicks_by_type                             |       200 |       2/2 | Lulus              | Rincian link clicks ditemukan.                                          |
| P05 post_reactions_by_type_total                    |       200 |       2/2 | Lulus              | Rincian like ditemukan.                                                 |
| P06 Jumlah share                                    |       200 |       1/2 | Belum lengkap      | shares.count tidak tersedia.                                            |
| P07 Views menurut sumber iklan                      |       200 |       2/3 | Data terkonfirmasi | Rincian tersedia di values[].is_from_ads. 14 organik dan 0 iklan.       |
| M05 Profil Instagram                                |       200 |       2/2 | Lulus              | 0 pengikut.                                                             |
| M06 views                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M07 reach                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M08 total_interactions                              |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M09 profile_views                                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I01 follows_and_unfollows                           |       200 |       1/2 | Belum lengkap      | Daftar kosong. Akun tanpa pengikut.                                     |
| I02 Ketukan tombol kontak                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I03 follower_count                                  |       200 |       1/2 | Belum lengkap      | Daftar kosong. Akun tanpa pengikut.                                     |
| I04 accounts_engaged                                |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I05 viewers                                         |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I06 likes                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I07 comments                                        |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I08 shares                                          |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I09 saves                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| I10 Ketukan situs profil                            |       200 |       2/2 | Lulus              | Nilai 0                                                                 |
| I11 Total pengikut pada hari terakhir yang tersedia |       200 |       1/2 | Belum lengkap      | Daftar kosong. Akun tanpa pengikut.                                     |
| M10 Daftar media                                    |       200 |       2/2 | Lulus              | Satu IMAGE. Tidak ada album.                                            |
| M11 views                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M12 reach                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M13 saved                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M14 shares                                          |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M15 total_interactions                              |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| D01 Detail media                                    |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| D02 Anak carousel                                   |         — |         — | Dilewati           | Kontrol foto tunggal HTTP 200 dengan data kosong. Perlu album.          |
| D03 likes                                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| D04 comments                                        |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| D05 reposts                                         |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| M16 Daftar Story                                    |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| S01 views                                           |       200 |       2/2 | Lulus              | Nilai 6                                                                 |
| S02 reach                                           |       200 |       2/2 | Lulus              | Nilai 5                                                                 |
| S03 replies                                         |       200 |       2/2 | Lulus              | Nilai 0                                                                 |
| S04 shares                                          |       200 |       2/2 | Lulus              | Nilai 0                                                                 |
| S05 total_interactions                              |       200 |       2/2 | Lulus              | Nilai 0                                                                 |
| S06 Navigasi Story                                  |       200 |       2/2 | Lulus              | Nilai 6                                                                 |
| S07 Klik tautan Story                               |       200 |       2/2 | Lulus              | Nilai 0                                                                 |
| R01 page_media_view rentang                         |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R02 page_total_media_view_unique rentang            |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R03 page_post_engagements rentang                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R04 views rentang                                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R05 reach rentang                                   |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R06 total_interactions rentang                      |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| R07 profile_views rentang                           |       200 |       2/2 | Lulus              | Pemeriksaan lulus.                                                      |
| B01 Performa campaign                               |       200 |       1/2 | Belum lengkap      | Tidak ada baris untuk last_month.                                       |
| B02 Performa ad                                     |       200 |       1/2 | Belum lengkap      | Tidak ada baris untuk last_month.                                       |
| B03 Hasil Instagram ad                              |       200 |       1/2 | Belum lengkap      | Tidak ada baris untuk last_month.                                       |
| B04 Hasil Instagram campaign                        |       200 |       1/2 | Belum lengkap      | Tidak ada baris untuk last_month.                                       |
| X01 Event Pixel per jam                             |       200 |       1/2 | Belum lengkap      | Tidak ada event pada interval bawaan.                                   |

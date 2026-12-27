# Endpoint dan izin untuk pengujian ulang

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

Gunakan host `https://graph.facebook.com/v27.0`. Versi terlihat pada URL paging. Nomor uji mengikuti [bukti tersensor](06-bukti-uji-tersensor.md). Kolom izin adalah panduan pengujian ulang. A01 mengonfirmasi 10 izin granted, termasuk public_profile dan sembilan izin pada log awal. Kebutuhan minimum belum diuji terpisah.

| Kode         | Token yang disarankan       | Izin awal                                                                                      |
| ------------ | --------------------------- | ---------------------------------------------------------------------------------------------- |
| Profil dasar | User                        | Identitas pengguna yang login                                                                  |
| A            | User                        | `pages_show_list` untuk daftar Page. Periksa juga akses Page dan tugas ANALYZE.                |
| B            | Page                        | `pages_read_engagement`. Cek kebutuhan `pages_read_user_content` bila membaca konten pengguna. |
| C            | Page                        | `pages_read_engagement` dan `read_insights`                                                    |
| D            | User melalui Facebook Login | Izin E dan `instagram_manage_insights`                                                         |
| E            | User melalui Facebook Login | `instagram_basic` dan `pages_read_engagement`                                                  |

Sembilan izin tercatat di awal log. Selain enam izin di atas, ada `business_management`, `ads_read` dan `ads_management`. Uji kembali dengan akses minimum. [Meta Instagram Insights](https://developers.facebook.com/docs/instagram-platform/insights/) menjelaskan kapan pemberian peran lewat Business Manager memerlukan kedua izin iklan. Cek cara aset diberikan sebelum mengubah izin.

## Koleksi final dan token yang dipakai

[Impor koleksi](postman/README.md) untuk mengulang tes. Gunakan ID untuk mencari hasil di dokumen 04 dan 06.

| ID  | Token | Request                                                                                                                   | Hasil       |
| --- | ----- | ------------------------------------------------------------------------------------------------------------------------- | ----------- |
| M01 | User  | GET /me?fields=id,name                                                                                                    | Lulus       |
| A01 | User  | GET /me/permissions                                                                                                       | Lulus       |
| M02 | User  | GET /me/accounts?fields=id,name,tasks                                                                                     | Lulus       |
| M03 | User  | GET /me/accounts?fields=id,name,access_token                                                                              | Lulus       |
| M04 | User  | GET /{{PAGE_ID}}?fields=instagram_business_account                                                                        | Lulus       |
| M17 | Page  | GET /{{PAGE_ID}}?fields=id,name,followers_count,fan_count                                                                 | Lulus       |
| M18 | Page  | GET /{{PAGE_ID}}/insights?metric=page_media_view&period=day                                                               | Lulus       |
| M19 | Page  | GET /{{PAGE_ID}}/insights?metric=page_total_media_view_unique&period=day                                                  | Lulus       |
| M20 | Page  | GET /{{PAGE_ID}}/insights?metric=page_post_engagements&period=day                                                         | Lulus       |
| F01 | Page  | GET /{{PAGE_ID}}/insights?metric=page_views_total&period=day                                                              | Lulus       |
| F02 | Page  | GET /{{PAGE_ID}}/insights?metric=page_daily_follows&period=day                                                            | Lulus       |
| F03 | Page  | GET /{{PAGE_ID}}/insights?metric=page_daily_follows_unique&period=day                                                     | Lulus       |
| F04 | Page  | GET /{{PAGE_ID}}/insights?metric=page_daily_unfollows_unique&period=day                                                   | Lulus       |
| F05 | Page  | GET /{{PAGE_ID}}/insights?metric=page_follows&period=day                                                                  | Lulus       |
| F06 | Page  | GET /{{PAGE_ID}}/insights?metric=page_total_actions&period=day                                                            | Lulus       |
| F07 | Page  | GET /{{PAGE_ID}}/insights?metric=page_consumptions_by_consumption_type&period=day                                         | Ditolak     |
| M21 | Page  | GET /{{PAGE_ID}}/published_posts?fields=id,message,created_time,permalink_url                                             | Lulus       |
| M22 | Page  | GET /{{POST_ID}}?fields=reactions.summary(true),comments.summary(true),shares                                             | Lulus       |
| M23 | Page  | GET /{{POST_ID}}/insights?metric=post_media_view                                                                          | Lulus       |
| P01 | Page  | GET /{{PAGE_ID}}/published_posts?fields=id,attachments{media_type,type}&limit=10                                          | Lulus       |
| P02 | Page  | GET /{{PAGE_ID}}/feed?fields=id,created_time,permalink_url&limit=10                                                       | Lulus       |
| P03 | Page  | GET /{{POST_ID}}/insights?metric=post_total_media_view_unique&period=lifetime                                             | Lulus       |
| P04 | Page  | GET /{{POST_ID}}/insights?metric=post_clicks_by_type&period=lifetime                                                      | Data kurang |
| P05 | Page  | GET /{{POST_ID}}/insights?metric=post_reactions_by_type_total&period=lifetime                                             | Data kurang |
| P06 | Page  | GET /{{POST_ID}}?fields=id,shares                                                                                         | Data kurang |
| M05 | User  | GET /{{IG_USER_ID}}?fields=id,username,name,followers_count,follows_count,media_count                                     | Lulus       |
| M06 | User  | GET /{{IG_USER_ID}}/insights?metric=views&period=day&metric_type=total_value                                              | Lulus       |
| M07 | User  | GET /{{IG_USER_ID}}/insights?metric=reach&period=day                                                                      | Lulus       |
| M08 | User  | GET /{{IG_USER_ID}}/insights?metric=total_interactions&period=day&metric_type=total_value                                 | Lulus       |
| M09 | User  | GET /{{IG_USER_ID}}/insights?metric=profile_views&period=day&metric_type=total_value                                      | Lulus       |
| I01 | User  | GET /{{IG_USER_ID}}/insights?metric=follows_and_unfollows&period=day&metric_type=total_value&breakdown=follow_type        | Data kurang |
| I02 | User  | GET /{{IG_USER_ID}}/insights?metric=profile_links_taps&period=day&metric_type=total_value                                 | Lulus       |
| I03 | User  | GET /{{IG_USER_ID}}/insights?metric=follower_count&period=day                                                             | Data kurang |
| I04 | User  | GET /{{IG_USER_ID}}/insights?metric=accounts_engaged&period=day&metric_type=total_value                                   | Lulus       |
| I05 | User  | GET /{{IG_USER_ID}}/insights?metric=viewers&period=day&metric_type=total_value                                            | Lulus       |
| I06 | User  | GET /{{IG_USER_ID}}/insights?metric=likes&period=day&metric_type=total_value                                              | Lulus       |
| I07 | User  | GET /{{IG_USER_ID}}/insights?metric=comments&period=day&metric_type=total_value                                           | Lulus       |
| I08 | User  | GET /{{IG_USER_ID}}/insights?metric=shares&period=day&metric_type=total_value                                             | Lulus       |
| I09 | User  | GET /{{IG_USER_ID}}/insights?metric=saves&period=day&metric_type=total_value                                              | Lulus       |
| M10 | User  | GET /{{IG_USER_ID}}/media?fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count   | Lulus       |
| M11 | User  | GET /{{MEDIA_ID}}/insights?metric=views                                                                                   | Lulus       |
| M12 | User  | GET /{{MEDIA_ID}}/insights?metric=reach                                                                                   | Lulus       |
| M13 | User  | GET /{{MEDIA_ID}}/insights?metric=saved                                                                                   | Lulus       |
| M14 | User  | GET /{{MEDIA_ID}}/insights?metric=shares                                                                                  | Lulus       |
| M15 | User  | GET /{{MEDIA_ID}}/insights?metric=total_interactions                                                                      | Lulus       |
| D01 | User  | GET /{{MEDIA_ID}}?fields=id,media_type,media_product_type,thumbnail_url,permalink,timestamp,like_count,comments_count     | Lulus       |
| D02 | User  | GET /{{MEDIA_ID}}/children?fields=id,media_type                                                                           | Data kurang |
| D03 | User  | GET /{{MEDIA_ID}}/insights?metric=likes                                                                                   | Lulus       |
| D04 | User  | GET /{{MEDIA_ID}}/insights?metric=comments                                                                                | Lulus       |
| D05 | User  | GET /{{MEDIA_ID}}/insights?metric=reposts                                                                                 | Lulus       |
| M16 | User  | GET /{{IG_USER_ID}}/stories                                                                                               | Lulus       |
| S01 | User  | GET /{{STORY_ID}}/insights?metric=views                                                                                   | Ditolak     |
| S02 | User  | GET /{{STORY_ID}}/insights?metric=reach                                                                                   | Ditolak     |
| S03 | User  | GET /{{STORY_ID}}/insights?metric=replies                                                                                 | Ditolak     |
| S04 | User  | GET /{{STORY_ID}}/insights?metric=shares                                                                                  | Ditolak     |
| S05 | User  | GET /{{STORY_ID}}/insights?metric=total_interactions                                                                      | Ditolak     |
| R01 | Page  | GET /{{PAGE_ID}}/insights?metric=page_media_view&period=day&since={{SINCE}}&until={{UNTIL}}                               | Lulus       |
| R02 | Page  | GET /{{PAGE_ID}}/insights?metric=page_total_media_view_unique&period=day&since={{SINCE}}&until={{UNTIL}}                  | Lulus       |
| R03 | Page  | GET /{{PAGE_ID}}/insights?metric=page_post_engagements&period=day&since={{SINCE}}&until={{UNTIL}}                         | Lulus       |
| R04 | User  | GET /{{IG_USER_ID}}/insights?metric=views&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}              | Lulus       |
| R05 | User  | GET /{{IG_USER_ID}}/insights?metric=reach&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}              | Lulus       |
| R06 | User  | GET /{{IG_USER_ID}}/insights?metric=total_interactions&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}} | Lulus       |
| R07 | User  | GET /{{IG_USER_ID}}/insights?metric=profile_views&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}      | Lulus       |

## Arsip 23 permintaan manual

| Uji | Path dan parameter                                                                                                      | Izin         | Respons yang diamati                                                    |
| --- | ----------------------------------------------------------------------------------------------------------------------- | ------------ | ----------------------------------------------------------------------- |
| 1   | `GET /me?fields=id,name`                                                                                                | Profil dasar | Identitas pengguna Oka Mixasian.                                        |
| 2   | `GET /me/accounts?fields=id,name,tasks`                                                                                 | A            | Satu Page dengan tugas ANALYZE.                                         |
| 3   | `GET /me/accounts?fields=id,name,access_token`                                                                          | A            | Token Page diterima dan disensor.                                       |
| 4   | `GET /{PAGE_ID}?fields=instagram_business_account`                                                                      | E            | Page terhubung ke akun Instagram profesional.                           |
| 5   | `GET /{IG_USER_ID}?fields=id,username,name,followers_count,follows_count,media_count`                                   | E            | @oka.mixasian. Followers, following dan media_count masing-masing 0.    |
| 6   | `GET /{IG_USER_ID}/insights?metric=views&period=day&metric_type=total_value`                                            | D            | Views agregat 0.                                                        |
| 7   | `GET /{IG_USER_ID}/insights?metric=reach&period=day`                                                                    | D            | Reach harian 0 pada dua titik.                                          |
| 8   | `GET /{IG_USER_ID}/insights?metric=total_interactions&period=day&metric_type=total_value`                               | D            | Interaksi total 0, termasuk promosi.                                    |
| 9   | `GET /{IG_USER_ID}/insights?metric=profile_views&period=day&metric_type=total_value`                                    | D            | Kunjungan profil 0.                                                     |
| 10  | `GET /{IG_USER_ID}/media?fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count` | E            | Satu foto Feed dengan tautan, 0 suka, 0 komentar. Caption tidak muncul. |
| 11  | `GET /{MEDIA_ID}/insights?metric=views`                                                                                 | D            | Views foto 0.                                                           |
| 12  | `GET /{MEDIA_ID}/insights?metric=reach`                                                                                 | D            | Reach foto 0.                                                           |
| 13  | `GET /{MEDIA_ID}/insights?metric=saved`                                                                                 | D            | Penyimpanan foto 0.                                                     |
| 14  | `GET /{MEDIA_ID}/insights?metric=shares`                                                                                | D            | Pembagian foto 0.                                                       |
| 15  | `GET /{MEDIA_ID}/insights?metric=total_interactions`                                                                    | D            | Interaksi foto 0.                                                       |
| 16  | `GET /{IG_USER_ID}/stories`                                                                                             | E            | Satu ID Story. Statistik Story belum diuji.                             |
| 17  | `GET /{PAGE_ID}?fields=id,name,followers_count,fan_count`                                                               | B            | Followers dan fan_count masing-masing 0.                                |
| 18  | `GET /{PAGE_ID}/insights?metric=page_media_view&period=day`                                                             | C            | Views total 0 pada dua titik, termasuk iklan.                           |
| 19  | `GET /{PAGE_ID}/insights?metric=page_total_media_view_unique&period=day`                                                | C            | Penonton unik 0 pada dua titik. Judul null.                             |
| 20  | `GET /{PAGE_ID}/insights?metric=page_post_engagements&period=day`                                                       | C            | Interaksi postingan 0 pada dua titik.                                   |
| 21  | `GET /{PAGE_ID}/published_posts?fields=id,message,created_time,permalink_url`                                           | B            | Satu postingan dengan waktu dan tautan. message tidak muncul.           |
| 22  | `GET /{POST_ID}?fields=reactions.summary(true),comments.summary(true),shares`                                           | B            | Reaksi dan komentar 0. shares tidak muncul.                             |
| 23  | `GET /{POST_ID}/insights?metric=post_media_view`                                                                        | C            | Views postingan 0 sepanjang umur konten. Judul null.                    |

## Koneksi dan akses klien

1. Login dengan akun penguji yang punya peran aplikasi dan akses analisis Page. Periksa izin efektif lewat `GET /me/permissions`. Hasilnya tercatat di A01.
2. Pilih Page dari uji 2. Ambil token untuk ID yang sama dari uji 3. Ambil ID Instagram dari uji 4. Simpan ID sebagai teks.
3. Untuk statistik Facebook, gunakan token Page. Untuk statistik postingan, ambil ID lengkap dari uji 21 termasuk bagian sebelum garis bawah. Untuk Instagram, gunakan ID media uji 10 atau ID Story aktif terbaru.
4. Untuk akun di luar pengelolaan internal, cek kebutuhan Advanced Access per izin, App Review dan verifikasi bisnis di dashboard. Siapkan rekaman Connect Meta sampai laporan, instruksi penguji, alasan tiap izin, kebijakan privasi dan cara menghapus data. Persetujuan belum dibuktikan.

Rujukan Meta [Page Insights](https://developers.facebook.com/docs/graph-api/reference/insights/) · [Pengujian dengan token Page](https://developers.facebook.com/docs/insights/get-started) · [App Review](https://developers.facebook.com/docs/resp-plat-initiatives/app-review/introduction).

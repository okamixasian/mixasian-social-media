# 01 · Daftar Endpoint, Permissions, Token, dan App Review

**Base URL:** `https://graph.facebook.com/v27.0`
**Akun Uji:** User `Oka Mixasian` | Page `Oka Mixasian` (`1474478355753705`) | IG `@oka.mixasian` (`17841414577147190`) | Ad Account `act_1010622031687343` & `act_4372289656404760` (`IDR`) | Pixel `1703279057940687` & `1090987824034514`

---

## A. Permissions Terbaru (`GET /me/permissions` · `2026-12-22`)

| Permission                  | Status      | Fungsi                                                                                                                                                       |
| --------------------------- | ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `public_profile`            | **granted** | Identitas dasar user saat login                                                                                                                              |
| `pages_show_list`           | **granted** | Membaca daftar Facebook Page via `/me/accounts`                                                                                                              |
| `pages_read_engagement`     | **granted** | Membaca profil Page, postingan, reaksi, komentar, dan metadata IG                                                                                            |
| `pages_read_user_content`   | **granted** | Membaca feed/konten pengguna di Page                                                                                                                         |
| `pages_manage_posts`        | **granted** | Membaca daftar Story Facebook Page (`GET /{page_id}/stories`)                                                                                                |
| `read_insights`             | **granted** | Membaca Facebook Page Insights dan Post Insights                                                                                                             |
| `instagram_basic`           | **granted** | Membaca profil IG, media, dan stories                                                                                                                        |
| `instagram_manage_insights` | **granted** | Membaca Instagram User, Media, dan Story Insights                                                                                                            |
| `business_management`       | **granted** | Mengakses aset Business Manager (`/me/businesses`, `owned_pixels`)                                                                                           |
| `ads_read`                  | **granted** | Membaca data Ads Performance & Pixel (`adaccounts`, `campaigns`, `ads`, `insights`, `adspixels`)                                                             |
| `ads_management`            | **granted** | **Terbukti wajib** untuk membaca statistik event Pixel (`GET /{PIXEL_ID}/stats`). Tidak diperlukan jika hanya memakai reporting organik & Ads Insights dasar |

---

## B. Auth & Account Discovery

| Endpoint                                                                  | Token       | Permission Diperlukan                                                       | Fungsi                                                                    | Status Uji (`v27.0`) |
| ------------------------------------------------------------------------- | ----------- | --------------------------------------------------------------------------- | ------------------------------------------------------------------------- | -------------------- |
| `GET /me?fields=id,name`                                                  | User / Page | `public_profile`                                                            | Identitas user/Page                                                       | **OK (200)**         |
| `GET /me/permissions`                                                     | **User**    | `public_profile`                                                            | Cek daftar izin efektif (`11 granted`, termasuk `ads_management`)         | **OK (200)**         |
| `GET /me/accounts?fields=id,name,tasks`                                   | **User**    | `pages_show_list`                                                           | Daftar Page dan tasks (`MANAGE`, `ANALYZE`, dll.)                         | **OK (200)**         |
| `GET /me/accounts?fields=id,name,access_token,instagram_business_account` | **User**    | `pages_show_list`, `instagram_basic` _(+ `business_management` jika di BM)_ | Ambil Page Token & ID IG Business                                         | **OK (200)**         |
| `GET /{PAGE_ID}?fields=id,name,instagram_business_account`                | Page / User | `pages_show_list`, `pages_read_engagement`, `instagram_basic`               | Relasi FB Page ke IG Professional                                         | **OK (200)**         |
| `GET /me/adaccounts?fields=id,name,account_id,account_status,currency`    | **User**    | `ads_read`                                                                  | Daftar Ad Account (`act_1010622031687343`, `act_4372289656404760`, `IDR`) | **OK (200)**         |
| `GET /me/businesses?fields=id,name`                                       | **User**    | `business_management`                                                       | Daftar Business Manager (`2` bisnis ditemukan)                            | **OK (200)**         |

---

## C. Facebook Page & Post API

| Endpoint                                                                                                                            | Token | Permission Diperlukan                                   | Fungsi / Metrik                                               | Status Uji               |
| ----------------------------------------------------------------------------------------------------------------------------------- | ----- | ------------------------------------------------------- | ------------------------------------------------------------- | ------------------------ |
| `GET /{PAGE_ID}?fields=id,name,followers_count,fan_count,link,category`                                                             | Page  | `pages_show_list`, `pages_read_engagement`              | Profil & total followers                                      | **OK (200)**             |
| `GET /{PAGE_ID}/insights?metric=page_media_view,page_follows,page_views_total&period=day`                                           | Page  | `read_insights`, `pages_read_engagement`                | **Batched** · Views (_incl. ads_), Follows (lifetime), Visits | **OK (200)**             |
| `GET /{PAGE_ID}/insights?metric=page_total_media_view_unique&period=day`                                                            | Page  | `read_insights`, `pages_read_engagement`                | Unique media viewers (`Viewers`/Reach)                        | **OK (200)**             |
| `GET /{PAGE_ID}/insights?metric=page_post_engagements&period=day`                                                                   | Page  | `read_insights`, `pages_read_engagement`                | `Daily Post Engagements`                                      | **OK (200)**             |
| `GET /{PAGE_ID}/insights?metric=page_daily_follows_unique&period=day`                                                               | Page  | `read_insights`, `pages_read_engagement`                | `Daily New Follows`                                           | **OK (200)**             |
| `GET /{PAGE_ID}/insights?metric=page_actions_post_reactions_total&period=day`                                                       | Page  | `read_insights`, `pages_read_engagement`                | Total reaksi harian Page                                      | **OK (200)** (`{}`)      |
| `GET /{PAGE_ID}/insights?metric=page_total_actions&period=day`                                                                      | Page  | `read_insights`, `pages_read_engagement`                | Klik info kontak & tombol CTA Page                            | **OK (200)**             |
| `GET /{PAGE_ID}/published_posts?fields=id,message,created_time,permalink_url,shares&summary=total_count`                            | Page  | `pages_read_engagement` _(+ `pages_read_user_content`)_ | Daftar post + `total_count`                                   | **OK (200)**             |
| `GET /{PAGE_ID}/feed`, `/videos`, `/video_reels`                                                                                    | Page  | `pages_read_engagement`, `pages_read_user_content`      | Feed, video, dan Reels Page                                   | **OK (200)**             |
| `GET /{PAGE_ID}/stories`                                                                                                            | Page  | `pages_manage_posts`, `pages_read_engagement`           | Daftar Stories FB (wajib `pages_manage_posts`)                | **OK (200)** (`1` story) |
| `GET /{POST_ID}?fields=id,message,created_time,permalink_url,reactions.summary(true),comments.summary(true),shares`                 | Page  | `pages_read_engagement`                                 | Reaksi, komentar, share per post                              | **OK (200)**             |
| `GET /{POST_ID}/insights?metric=post_media_view`                                                                                    | Page  | `read_insights`, `pages_read_engagement`                | Views (`lifetime`) per post                                   | **OK (200)**             |
| `GET /{POST_ID}/insights?metric=post_total_media_view_unique`                                                                       | Page  | `read_insights`, `pages_read_engagement`                | Reach unik per post (`lifetime` + `day`)                      | **OK (200)**             |
| `GET /{POST_ID}/insights?metric=post_clicks`, `post_clicks_by_type`, `post_reactions_by_type_total`, `post_activity_by_action_type` | Page  | `read_insights`, `pages_read_engagement`                | Klik, reaksi per tipe, dan aktivitas post                     | **OK (200)**             |

---

## D. Instagram API (Akun, Media, & Stories)

| Endpoint                                                                                                | Token       | Permission Diperlukan                                             | Fungsi / Metrik                                                                                          | Status Uji                               |
| ------------------------------------------------------------------------------------------------------- | ----------- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ---------------------------------------- |
| `GET /{IG_USER_ID}?fields=id,username,name,followers_count,follows_count,media_count,biography,website` | Page / User | `instagram_basic`, `pages_read_engagement`                        | Profil IG, header Visual Feed                                                                            | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=views&period=day&metric_type=total_value`                            | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Views akun                                                                                               | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=reach&period=day`                                                    | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Reach harian (`values[]`)                                                                                | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=total_interactions&period=day&metric_type=total_value`               | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Content interactions (_incl. boost_)                                                                     | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=profile_views&period=day&metric_type=total_value`                    | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Profile visits                                                                                           | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=accounts_engaged&period=day&metric_type=total_value`                 | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Accounts engaged (_incl. ads_)                                                                           | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=website_clicks&period=day&metric_type=total_value`                   | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Website link taps (varian _time-series_ deprecated `v21.0`; **`total_value` masih `200 OK` di `v27.0`**) | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=profile_links_taps&period=day&metric_type=total_value`               | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Tap tombol kontak profil (telp/email/teks/arah · **bukan** link eksternal bio)                           | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=likes,comments,shares,saves&period=day&metric_type=total_value`      | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Breakdown interaksi akun                                                                                 | **OK (200)**                             |
| `GET /{IG_USER_ID}/insights?metric=follower_count` / `follows_and_unfollows` / `follower_demographics`  | Page / User | `instagram_basic`, `instagram_manage_insights`                    | Pertumbuhan & demografi (`>= 100` followers)                                                             | **OK (200)** (`data: []`)                |
| `GET /{IG_USER_ID}/media?fields=...`                                                                    | Page / User | `instagram_basic`                                                 | Daftar Feed, Carousel, Reels                                                                             | **OK (200)**                             |
| `GET /{MEDIA_ID}/insights?metric=views,reach,saved,shares,likes,comments,total_interactions`            | Page / User | `instagram_basic`, `instagram_manage_insights`                    | 7 metrik konten (`lifetime`)                                                                             | **OK (200)**                             |
| `GET /{IG_USER_ID}/stories?fields=...`                                                                  | Page / User | `instagram_basic`                                                 | Daftar Story aktif (`< 24` jam)                                                                          | **OK (200)**                             |
| `GET /{STORY_ID}/insights?metric=views,reach,replies,shares,total_interactions,navigation`              | Page / User | `instagram_basic`, `instagram_manage_insights`                    | 6 metrik Story (`lifetime`)                                                                              | **OK (200)** (`views=6, reach=5, nav=6`) |
| `GET /{STORY_ID}/insights?metric=link_clicks`                                                           | Page / User | `instagram_basic`, `instagram_manage_insights` _(Facebook Login)_ | Tap link di Story (**khusus Facebook Login**)                                                            | **OK (200)** (`0`)                       |

---

## E. ADS PERFORMANCE (Marketing API · Hal 9 PDF)

| Endpoint                                                                                                                                                    | Token    | Permission Diperlukan                             | Fungsi                      | Status Uji                |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- | ------------------------------------------------- | --------------------------- | ------------------------- |
| `GET /{AD_ACCOUNT_ID}/campaigns?fields=id,name,objective,status`                                                                                            | **User** | `ads_read` _(+ `business_management` jika di BM)_ | Daftar campaign & objective | **OK (200)** (`data: []`) |
| `GET /{AD_ACCOUNT_ID}/ads?fields=id,name,status,campaign_id`                                                                                                | **User** | `ads_read` _(+ `business_management` jika di BM)_ | Daftar iklan (ad)           | **OK (200)** (`data: []`) |
| `GET /{AD_ACCOUNT_ID}/insights?level=campaign&fields=campaign_name,objective,reach,impressions,spend,ctr,actions,cost_per_action_type&date_preset=last_30d` | **User** | `ads_read` _(+ `business_management` jika di BM)_ | Performa campaign           | **OK (200)** (`data: []`) |
| `GET /{AD_ACCOUNT_ID}/insights?level=ad&fields=ad_name,campaign_name,reach,impressions,spend,ctr,actions,cost_per_action_type&date_preset=last_30d`         | **User** | `ads_read` _(+ `business_management` jika di BM)_ | Performa per iklan          | **OK (200)** (`data: []`) |

---

## F. Insight Linktree / Meta Pixel (Events Manager · Hal 8 PDF)

| Endpoint                                                                                                                                | Token    | Permission Diperlukan                   | Fungsi                                                                                      | Status Uji                                              |
| --------------------------------------------------------------------------------------------------------------------------------------- | -------- | --------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| `GET /{AD_ACCOUNT_ID}/adspixels?fields=id,name,is_unavailable,last_fired_time`                                                          | **User** | `ads_read`                              | Daftar Pixel di Ad Account                                                                  | **OK (200)** (`1703279057940687`, `1090987824034514`)   |
| `GET /{BUSINESS_ID}/owned_pixels?fields=id,name,is_unavailable,last_fired_time`                                                         | **User** | `business_management`                   | Daftar Pixel milik Business Manager                                                         | **OK (200)** (`1703279057940687` di `1181504014268175`) |
| `GET /{PIXEL_ID}?fields=id,name,is_unavailable,last_fired_time,creation_time`                                                           | **User** | `ads_read`                              | Status & waktu pembuatan Pixel                                                              | **OK (200)**                                            |
| `GET /{PIXEL_ID}/da_checks`                                                                                                             | **User** | `ads_read`                              | Diagnostik Pixel                                                                            | **OK (200)** (`2` check `passed`)                       |
| `GET /{PIXEL_ID}/stats?aggregation=event` & `event_source` & `match_keys`                                                               | **User** | **`ads_management`** _(terbukti wajib)_ | Total events, sumber, & cakupan match key                                                   | **OK (200)** (`data: []` · belum ada event terkirim)    |
| `GET /dataset_quality?dataset_id={PIXEL_ID}&fields=web{event_name,event_match_quality{composite_score,diagnostics,match_key_feedback}}` | **User** | `ads_read`, `business_management`       | **Event Match Quality (EMQ)** `composite_score` (0–10), `diagnostics`, `match_key_feedback` | **OK (200)** (`{}` · belum ada event terkirim)          |

---

## G. Kebutuhan App Review untuk Akun Klien

- **Development Mode (Standard Access):** cukup untuk pengujian internal tanpa App Review.
- **Live Mode (Advanced Access):** wajib **App Review + Business Verification** + Privacy Policy, Terms of Service, dan URL Data Deletion Callback untuk menghubungkan akun klien luar melalui `Connect Meta`.
- Pastikan permintaan produksi hanya menggunakan **least privilege** (`ads_management` saat ini `granted` khusus untuk uji `/{PIXEL_ID}/stats`; cabut saat App Review jika fitur statistik Pixel/Linktree tidak masuk scope MVP).

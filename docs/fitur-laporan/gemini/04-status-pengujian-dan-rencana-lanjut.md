# 04 · Status Pengujian Live API & Rencana Tindak Lanjut

**Pembaruan Terakhir:** `2026-12-22` (`Graph API v27.0`)
**Koleksi Postman:** [Mixasian-Meta-API.postman_collection.json](./postman/Mixasian-Meta-API.postman_collection.json) (**8 folder, 64 request**)
**Akun Uji:** User `Oka Mixasian` | Page `1474478355753705` | IG `@oka.mixasian` (`17841414577147190`) | Ad Account `act_1010622031687343` (`IDR`)

---

## A. Hasil Pengujian Terbaru (`2026-12-22` · Permissions Baru, Ads, Pixel, & IG Story)

| No  | Endpoint yang Diuji                                                                               | Token | HTTP | Status & Output                                                                                                                                                                                                                                                                                     |
| --- | ------------------------------------------------------------------------------------------------- | ----- | ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | `GET /me/permissions`                                                                             | User  | 200  | **11 `granted`** (terbaru setelah `ads_management` diaktifkan): `read_insights`, `pages_show_list`, `ads_management`, `ads_read`, `business_management`, `instagram_basic`, `instagram_manage_insights`, `pages_read_engagement`, `pages_read_user_content`, `pages_manage_posts`, `public_profile` |
| 2   | `GET /me/adaccounts?fields=id,name,account_id,account_status,currency`                            | User  | 200  | `act_1010622031687343` (`Oka Mixasian`, `account_status: 1`, `currency: "IDR"`)                                                                                                                                                                                                                     |
| 3   | `GET /me/businesses?fields=id,name`                                                               | User  | 200  | 2 Business Manager (`1186869204274374`, `1181504014268175`)                                                                                                                                                                                                                                         |
| 4   | `GET /act_1010622031687343/campaigns`                                                             | User  | 200  | `data: []` (belum ada campaign)                                                                                                                                                                                                                                                                     |
| 5   | `GET /act_1010622031687343/ads`                                                                   | User  | 200  | `data: []` (belum ada ad)                                                                                                                                                                                                                                                                           |
| 6   | `GET /act_1010622031687343/insights?level=campaign`                                               | User  | 200  | `data: []`                                                                                                                                                                                                                                                                                          |
| 7   | `GET /act_1010622031687343/insights?level=ad`                                                     | User  | 200  | `data: []`                                                                                                                                                                                                                                                                                          |
| 8   | `GET /act_1010622031687343/adspixels`                                                             | User  | 200  | Snapshot awal: `data: []` _(setelah Pixel dibuat, lihat Bagian D: `1703279057940687` & `1090987824034514`)_                                                                                                                                                                                         |
| 9   | `GET /1186869204274374/owned_pixels` & `/1181504014268175/owned_pixels`                           | User  | 200  | Snapshot awal: `data: []` _(setelah Pixel dibuat, lihat Bagian D: `1703279057940687` di `1181504014268175`)_                                                                                                                                                                                        |
| 10  | `GET /17933868153429535/insights?metric=link_clicks`                                              | Page  | 200  | **`link_clicks: 0`** (`The number of taps on links in your story.`)                                                                                                                                                                                                                                 |
| 11  | `GET /17933868153429535/insights?metric=views,reach,replies,shares,total_interactions,navigation` | Page  | 200  | **`views: 6`, `reach: 5`, `replies: 0`, `shares: 0`, `total_interactions: 0`, `navigation: 6`** (terbukti lolos batas minimal 5 viewers!)                                                                                                                                                           |

---

## B. Rekap Pengujian Sebelumnya (`2026-12-21`)

- **FB Page & Post (`v27.0`):** seluruh profil, `published_posts`, `feed`, `videos`, `video_reels`, **`stories`** (`1` story aktif dengan `pages_manage_posts`), Post summary, `post_media_view`, `post_total_media_view_unique`, `post_clicks`, `post_clicks_by_type`, `post_reactions_by_type_total`, `post_activity_by_action_type` → **HTTP 200 OK**.
- **FB Rate Limit (`429 code 4`):** uji ulang `page_follows` & `page_views_total` (single) → **200 OK**; `page_media_view` (single) sempat masih `429`; **batched (`metric=page_media_view,page_follows,page_views_total`) → 200 OK** untuk ketiga metrik sekaligus.
- **IG Account & Media (`v27.0`):** profil, `views`, `reach`, `total_interactions`, `profile_views`, `accounts_engaged`, `website_clicks`, `profile_links_taps`, `likes/comments/shares/saves`, `media`, `stories`, dan 7 metrik IG Media insights (combined) → **HTTP 200 OK**. `follower_count`, `follows_and_unfollows`, `follower_demographics` mengembalikan `data: []` (akun `< 100` followers).
- **Negative & Deprecated Checks (8 request):** token invalid (`code 190`), metrik invalid (`code 100`), dan 6 metrik deprecated (`page_fans`, `page_impressions`, `post_impressions`, IG user/media `impressions`, IG story `exits`) → seluruhnya **HTTP 400 sesuai ekspektasi**.

---

## C. Checklist Sisa Menuju Target Minggu 1

- [x] Evaluasi `ads_management` (`granted` khusus untuk uji `/{PIXEL_ID}/stats`; tentukan tetap dipakai atau dicabut saat App Review).
- [x] Tambahkan dan uji `GET /{PAGE_ID}/stories` (`pages_manage_posts` granted, `200 OK`).
- [x] Uji IG Story Insights dengan viewer nyata (`views=6`, `reach=5`, `navigation=6`, `link_clicks=0` → `200 OK`).
- [x] Uji endpoint penemuan Ad Account, Campaigns, Ads, Ads Insights, dan Pixel (`200 OK`).
- [x] Perbarui koleksi Postman di `docs/gemini/postman/` menjadi **8 folder, 64 request** tanpa secret hardcoded.
- [ ] **Uji pada akun aktif (`>= 100` followers) + campaign iklan + Pixel aktif:**
    - Cocokkan metrik inti FB & IG dengan **Meta Business Suite** (syarat wajib Minggu 1).
    - Verifikasi `action_type` untuk `Instagram profile visits` & `Instagram follows` di Marketing API.
    - Cek apakah penjumlahan `post_clicks_by_type` (`link clicks`) cocok dengan metrik `Link clicks` Facebook di Business Suite.
- [x] Uji ulang `/{PIXEL_ID}/stats` dengan **`ads_management` = `granted`** (`11` izin aktif) → **HTTP 200 OK** pada kedua Pixel!
- [x] Hapus `hasil-pengujian-manual.md` _(tetap revoke/regenerate token yang pernah dibagikan lewat chat atau URL `paging` API)_.

---

## D. Hasil Uji Ulang Ad Account & Pixel Baru (`2026-12-22`)

| Endpoint                                                                                                                                | HTTP | Hasil                                                                                                                                   |
| --------------------------------------------------------------------------------------------------------------------------------------- | ---- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /me/adaccounts`                                                                                                                    | 200  | **2 Ad Account:** `act_4372289656404760` (`Mixasian Test Ad Account`, `IDR`) & `act_1010622031687343` (`Oka Mixasian`, `IDR`)           |
| `GET /{AD_ACCOUNT_ID}/campaigns` & `/ads`                                                                                               | 200  | Keduanya `data: []` (belum ada campaign/ad)                                                                                             |
| `GET /{AD_ACCOUNT_ID}/adspixels`                                                                                                        | 200  | Menemukan **`1703279057940687`** & **`1090987824034514`** (`Mixasian Test Pixel`, `is_unavailable: false`)                              |
| `GET /1181504014268175/owned_pixels` & `/adspixels`                                                                                     | 200  | Menemukan Pixel `1703279057940687`                                                                                                      |
| `GET /{PIXEL_ID}?fields=id,name,is_unavailable,last_fired_time,creation_time`                                                           | 200  | **OK** pada kedua Pixel (`is_unavailable: false`)                                                                                       |
| `GET /{PIXEL_ID}/da_checks`                                                                                                             | 200  | **OK** pada kedua Pixel (`2` diagnostic check: `passed`)                                                                                |
| `GET /{PIXEL_ID}/stats?aggregation=event` & `event_source`                                                                              | 200  | **OK dengan `ads_management`** (`data: []`, belum ada event terkirim; sebelumnya tanpa `ads_management` error `#100 Permission Denied`) |
| `GET /dataset_quality?dataset_id={PIXEL_ID}&fields=web{event_name,event_match_quality{composite_score,diagnostics,match_key_feedback}}` | 200  | **OK** (`{}` · belum ada event terkirim; menggantikan tebakan awal `capi_emq`)                                                          |
| `GET /1474478355753705_122104109805587616/insights?metric=post_clicks_by_type&period=lifetime`                                          | 200  | **OK** (`values[0].value["link clicks"]: 1` · akumulatif _lifetime_ level Post News Feed; wajib fallback `?? 0` jika kosong)            |

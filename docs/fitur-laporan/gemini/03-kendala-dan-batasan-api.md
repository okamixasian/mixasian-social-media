# 03 · Catatan Kendala, Batasan API, dan Temuan Laporan Contoh

Dokumen ini diperbarui berdasarkan pengujian live Graph API **`v27.0`** (`2026-12-21` s.d. `2026-12-22`) dengan **11 izin `granted`** (`ads_management` aktif untuk uji `/{PIXEL_ID}/stats`) dan pengecekan changelog resmi Meta (`v21.0`–`v27.0`).

---

## A. Temuan Teknis Langsung dari Uji Live (`v27.0`)

1. **Pemisahan User Access Token vs Page Access Token**
    - `GET /me/permissions`, `/me/accounts`, `/me/adaccounts`, `/me/businesses`, dan endpoint Ads/Pixel wajib memakai **User Access Token**.
    - Endpoint Facebook Page, Post, Stories, dan IG User/Media/Stories memakai **Page Access Token**.
2. **Metrik Organik vs Total (Wajib Label `total`)**
    - FB `page_media_view`: _"including posts, stories, **ads** and other content on your Page."_
    - IG `total_interactions`: _"including any interactions on **boosted content**."_
    - IG `accounts_engaged`: _"including **in ads**."_
3. **Metrik Lama yang Terkonfirmasi Deprecated (`code 100` / Changelog Resmi `v21.0`–`v27.0`)**
    - **FB Page (`Nov 2025` / `Jun 2026`):** `page_fans` (→ `page_follows`), `page_fans_locale`, `page_impressions` (→ `page_media_view`), `page_impressions_unique` & `page_posts_impressions*` (→ `page_total_media_view_unique`).
    - **FB Post / Story / Video (`v25.0`–`v27.0`):** `post_impressions`, `post_impressions_unique` (→ `post_total_media_view_unique`), `PAGE_STORY_IMPRESSIONS_BY_STORY_ID_UNIQUE` (→ `STORY_TOTAL_MEDIA_VIEW_UNIQUE`), 3-second video viewers & video Reach (`v26.0`), serta `total_video_consumption_rate` (`v27.0`, Nov 2026).
    - **Instagram (`v21.0`–`v22.0+`):** `impressions`, `plays`, `clips_replays_count`, `ig_reels_aggregated_all_plays_count` (→ `views`); `exits` di Story (tercakup agregat dalam `navigation`); varian _time-series_ `website_clicks`/`profile_views`/`email_contacts`/`phone_call_clicks`/`text_message_clicks`/`get_direction_clicks` (deprecated `v21.0`, Jan 2025 · gunakan `metric_type=total_value`; `website_clicks` dengan `total_value` masih `200 OK` di `v27.0`). Catatan: `profile_links_taps` hanya mencatat tombol kontak, bukan link eksternal di bio.
    - **Marketing API (`12 Jan 2026`):** `action_attribution_windows` `7d_view` dan `28d_view` resmi deprecated.
4. **Rate Limit Page Insights (`HTTP 429 / code 4`) · Hasil uji permintaan gabungan**
    - Request satuan berurutan cepat sempat terkena `429 code 4` (`Page Insights is temporarily rate limited`).
    - Request gabungan **`metric=page_media_view,page_follows,page_views_total`** langsung **`HTTP 200 OK`** untuk ketiga metrik sekaligus.
    - **Wajib di backend:** gabungkan metrik dalam 1 request + terapkan exponential backoff.
5. **Ambang Batas IG Story (`< 5` Viewers) Terbukti Langsung**
    - Saat viewer Story `< 5`, `/{STORY_ID}/insights` mengembalikan **HTTP 400 `code 10`** (`Not enough viewers for the media to show insights`).
    - Pada `2026-12-22`, begitu Story `17933868153429535` mencapai **`reach: 5`, `views: 6`**, seluruh 6 metrik (`views`, `reach`, `replies`, `shares`, `total_interactions`, `navigation=6`) langsung **`HTTP 200 OK`**.
    - `link_clicks` (`0`) pada IG Story juga **`HTTP 200 OK`** (hanya tersedia lewat **Facebook Login**, bukan Instagram Login).
6. **Perbedaan `page_follows` vs `page_daily_follows_unique`**
    - `page_follows` = kumulatif lifetime (follows minus unfollows). Jangan dijumlahkan harian.
    - `page_daily_follows_unique` = `Daily New Follows`.
7. **Field Opsional Kosong / `null` & Threshold `< 100` Followers**
    - `shares` hilang saat `0`; `message`/`caption` hilang jika kosong; `title` bernilai `null` di beberapa metrik FB; beberapa insight FB mengembalikan `{}` saat kosong.
    - IG `follower_count`, `follows_and_unfollows`, `follower_demographics` mengembalikan `data: []` pada akun `< 100` followers.
8. **Keamanan Token & Least Privilege**
    - `ads_management` saat ini `granted` khusus untuk uji `/{PIXEL_ID}/stats`; evaluasi pencabutan saat App Review bila statistik Pixel/Linktree tidak masuk scope MVP. Jangan simpan token asli di kode, Postman, Markdown, atau Git (URL `paging.previous`/`paging.next` dari respons API juga mengandung `access_token` sehingga tidak boleh di-commit mentah). File `hasil-pengujian-manual.md` sudah dihapus; pastikan token yang pernah dibagikan tetap di-revoke/regenerate.

---

## B. Batasan Khusus Laporan Contoh (Metrik yang Tidak Identik 100% di API)

| Bagian Laporan                                                                   | Keterbatasan API                                                                                                                                                                                                                                                                                                                                                                                                   | Rekomendasi                                                                                                                           |
| -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| **Hal 2 · FB `Link clicks` (`352`)**                                             | Tidak ada metrik agregat khusus `page_link_clicks` di Page Insights. Uji live `post_clicks_by_type` (`period=lifetime`) berhasil mengembalikan `value["link clicks"]: 1`, namun bersifat akumulatif seumur hidup post (bukan rentang 28 hari klik) & hanya mencakup post News Feed                                                                                                                                 | Gunakan penjumlahan `value["link clicks"] ?? 0` sebagai pendekatan level Post, lalu cocokkan dengan Meta Business Suite di akun aktif |
| **Hal 3 · IG `Views` breakdown FB vs IG**                                        | Tooltip lintas-platform di Business Suite tidak selalu muncul sebagai sub-field pada IG User Insights                                                                                                                                                                                                                                                                                                              | Gunakan `crossposted_views`/`facebook_views` pada Reels jika tersedia                                                                 |
| **Hal 8 · `Insight Linktree` (`Total events`, `EMQ`, `Used by`, `Integration`)** | **Terbukti A/B:** tanpa `ads_management`, `/{pixel_id}/stats` error `#100 Permission Denied`; **dengan `ads_management`, `/stats` `HTTP 200 OK`**. Skor **EMQ tersedia di `GET /dataset_quality?dataset_id={id}&fields=web{event_name,event_match_quality{...}}` (`HTTP 200 OK`, `{}` sebelum ada event)** · bukan di field `capi_emq` pada `/{pixel_id}`. Kolom UI `Used by`/`Integration` tidak tersedia identik | Gunakan `/stats` untuk `Total events` dan `/dataset_quality` untuk EMQ bila fitur Linktree masuk scope                                |
| **Hal 9 · `ADS PERFORMANCE` (`Instagram profile visits`, `Instagram follows`)**  | Marketing API mengembalikan `reach`, `impressions`, `spend`, `ctr`, `actions`, `cost_per_action_type`, namun tidak ada `action_type` baku universal untuk `instagram_profile_visit` & `instagram_follow` di semua campaign                                                                                                                                                                                         | Verifikasi isi array `actions` pada akun iklan aktif klien; tandai tidak tersedia jika tidak dikembalikan                             |
| **Cover vs Grafik (`NOVEMBER 2026` vs `16 Nov – 14 Dec`)**                       | Rentang `last 28 days` lintas bulan kalender                                                                                                                                                                                                                                                                                                                                                                       | Gunakan tanggal 1 s.d. akhir bulan dan tampilkan jelas di PDF                                                                         |
| **Kontradiksi narasi Hal 3**                                                     | Views (`↓ 71.5%`) & Reach (`↓ 56.5%`) turun, tapi kesimpulan manual menyebut _"lonjakan"_                                                                                                                                                                                                                                                                                                                          | Hitung arah & % perubahan secara deterministik di backend sebelum dikirim ke AI                                                       |

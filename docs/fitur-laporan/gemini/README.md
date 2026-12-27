# Deliverable Rekan 2 · Meta API & Technical Feasibility

Folder ini berisi kelengkapan **4 output wajib Rekan 2** dan **koleksi Postman** berdasarkan:

- [Brief_Magang_Mixasian_Social_Media_Reporting.docx.md](../Brief_Magang_Mixasian_Social_Media_Reporting.docx.md)
- [alur-development-task-day-1.md](../alur-development-task-day-1.md)
- [REPORT L'GRAINE NOV 2026.pdf](../REPORT-L%27GRAINE-NOV-2026.pdf)
- Pengujian live Graph API `v27.0` pada `2026-12-21` s.d. `2026-12-22`

---

## Daftar File Output

| File                                                                                     | Output yang Dicakup                                                                                                                                                   | Status         |
| ---------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| [01-daftar-endpoint-dan-permissions.md](./01-daftar-endpoint-dan-permissions.md)         | Daftar lengkap endpoint FB, IG, Ads Performance, dan Pixel/Linktree (`v27.0`) beserta kolom **Permission Diperlukan** per endpoint                                    | **Diperbarui** |
| [API_ROUTES.md](./API_ROUTES.md)                                                         | Referensi teknis lengkap **64 endpoint**: method, path, token, permission, query param, contoh request & JSON response, error handling                                | **Baru**       |
| [02-pemetaan-metrik-ke-endpoint.md](./02-pemetaan-metrik-ke-endpoint.md)                 | Pemetaan **seluruh metrik** [REPORT L'GRAINE NOV 2026.pdf](../REPORT-L%27GRAINE-NOV-2026.pdf) (**Sheet 2 · API Feasibility**) termasuk metrik tanpa endpoint langsung | **Diperbarui** |
| [03-kendala-dan-batasan-api.md](./03-kendala-dan-batasan-api.md)                         | Kendala & batasan resmi API (rate limit `429`, `< 5` Story viewers terbukti, Ads & Pixel caveats, anomali laporan)                                                    | **Diperbarui** |
| [04-status-pengujian-dan-rencana-lanjut.md](./04-status-pengujian-dan-rencana-lanjut.md) | Rekap lengkap pengujian live terbaru (`11` izin `granted`, IG Story `views=6`/`reach=5`, Ads & Pixel `200 OK`, `post_clicks_by_type`)                                 | **Diperbarui** |
| [postman/README.md](./postman/README.md)                                                 | Koleksi Postman v2.1 siap import (**8 folder, 64 request**) + template environment tanpa secret                                                                       | **Diperbarui** |

---

## Ringkasan Eksekutif Terbaru (`2026-12-22`)

- **Permissions terbaru (`GET /me/permissions`):** **11 `granted`** (`read_insights`, `pages_show_list`, `ads_management`, `ads_read`, `business_management`, `instagram_basic`, `instagram_manage_insights`, `pages_read_engagement`, `pages_read_user_content`, `pages_manage_posts`, `public_profile`).
- **IG Story Insights kini `200 OK` dengan angka nyata:** `views: 6`, `reach: 5`, `replies: 0`, `shares: 0`, `total_interactions: 0`, `navigation: 6`, dan **`link_clicks: 0`** · membuktikan langsung ambang batas minimal **5 unique viewers**.
- **ADS PERFORMANCE (Hal 9):** semua endpoint Marketing API (`/me/adaccounts`, `/campaigns`, `/ads`, `/insights` level `campaign` & `ad`) **HTTP 200 OK** (`act_1010622031687343`, currency `IDR`, data masih `[]`). _Catatan:_ `action_type` spesifik untuk `Instagram profile visits` & `Instagram follows` wajib diverifikasi pada akun iklan aktif.
- **Insight Linktree (Hal 8):** pengujian live dengan **`ads_management` aktif** membuktikan **`adspixels`, `owned_pixels`, status, `da_checks`, `/{pixel_id}/stats` (`event`, `event_source`, `match_keys`), dan `/dataset_quality` (EMQ `composite_score`, `diagnostics`, `match_key_feedback`) seluruhnya `HTTP 200 OK`** (`data: []` / `{}` sebelum event terkirim).
- **Rate limit FB Page Insights (`429 code 4`):** terbukti dapat dihindari dengan menggabungkan metrik (`metric=page_media_view,page_follows,page_views_total` → `200 OK`).

---

# Postman Collection · Mixasian Meta API (`v27.0`)

Impor kedua file ini ke Postman Desktop atau Web.

- [Mixasian-Meta-API.postman_collection.json](./Mixasian-Meta-API.postman_collection.json) · **8 folder, 64 request** dengan pemeriksaan `pm.test` dan variabel yang diteruskan antarpermintaan.
- [Mixasian-Meta-API.postman_environment.json](./Mixasian-Meta-API.postman_environment.json) · template environment **tanpa token asli**.

---

## Cara Import & Menjalankan

1. Buka **Postman** → klik **Import** → pilih kedua file `.json` di folder ini.
2. Pilih environment **`Mixasian Meta API (v27.0) · Template`** di pojok kanan atas.
3. Isi `user_access_token` di tab **Current value**.
4. Jalankan folder **`01 - Auth & Account Discovery`** lebih dulu agar `page_id`, `page_access_token`, `ig_user_id`, `ad_account_id`, dan `business_id` terisi otomatis.
5. Folder **`07 - Pixel & Linktree Events`** sudah diisi default `pixel_id: 1703279057940687`. Terbukti `/stats` **wajib izin `ads_management`** (dengan `ads_management` → `200 OK`). `da_checks` dan detail status Pixel juga `200 OK`.

## Struktur Folder Collection

| Folder                                          | Isi                                                                                                            | Jumlah Request |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | -------------- |
| `01 - Auth & Account Discovery`                 | `/me`, `/me/permissions`, `/me/accounts`, `instagram_business_account`, `/me/adaccounts`, `/me/businesses`     | 7              |
| `02 - Facebook Page`                            | Profil Page, batched insights, 8 insight satuan, `published_posts`, `feed`, `videos`, `video_reels`, `stories` | 15             |
| `03 - Facebook Post`                            | Summary post + 6 metrik insight post                                                                           | 7              |
| `04 - Instagram Account`                        | Profil IG, 11 insight akun, `media`, `stories`                                                                 | 14             |
| `05 - Instagram Media & Story Insights`         | Insight media gabungan (7 metrik), story gabungan (6 metrik), story `link_clicks`                              | 3              |
| `06 - Ads Performance (Marketing API)`          | `campaigns`, `ads`, `insights` level `campaign` & `ad`                                                         | 4              |
| `07 - Pixel & Linktree Events (Events Manager)` | `adspixels`, `owned_pixels`, `stats?aggregation=event`, details/status, `da_checks`, `/dataset_quality` (EMQ)  | 6              |
| `08 - Error, Deprecated & Negative Tests`       | Token invalid (`190`), metrik invalid (`100`), 6 metrik deprecated (`100`)                                     | 8              |

_(Total: 64 request.)_

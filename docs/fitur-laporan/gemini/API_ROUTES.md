# API_ROUTES · Spesifikasi Lengkap Meta Graph API & Marketing API (`v27.0`)

**Base URL:** `https://graph.facebook.com/v27.0`

**Format:** REST over HTTPS, response JSON (`application/json`)

**Sumber Uji Live:** `2026-12-21` s.d. `2026-12-22` (Akun uji `Oka Mixasian`, Page `1474478355753705`, IG `@oka.mixasian` / `17841414577147190`, Ad Account `act_1010622031687343` & `act_4372289656404760`, Pixel `1703279057940687` & `1090987824034514`)
**Koleksi Postman Terkait:** [Mixasian-Meta-API.postman_collection.json](./postman/Mixasian-Meta-API.postman_collection.json) (**8 folder, 64 request**)

> **Keamanan:** Semua contoh menggunakan placeholder `{{USER_ACCESS_TOKEN}}` dan `{{PAGE_ACCESS_TOKEN}}`. Jangan pernah menyimpan token asli (`EAA...`) di kode, Markdown, Postman, atau Git. Saat menyimpan/log respons API di backend, hapus atau sensor URL `paging.previous` / `paging.next` karena mengandung query parameter `access_token`.

---

## 0. Konvensi Umum

### A. Jenis Token & Penggunaan

| Variabel                | Tipe Token        | Digunakan Untuk                                                                                                                                                      |
| ----------------------- | ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `{{USER_ACCESS_TOKEN}}` | User Access Token | `/me/permissions`, `/me/accounts`, `/me/adaccounts`, `/me/businesses`, Marketing API (`/{ad_account_id}/*`), dan Pixel/Dataset (`/{pixel_id}/*`, `/dataset_quality`) |
| `{{PAGE_ACCESS_TOKEN}}` | Page Access Token | Diperoleh dari `GET /me/accounts?fields=id,name,access_token`. Digunakan untuk Facebook Page, Post, Stories, serta IG User, Media, dan Stories                       |

### B. Variabel Path & Query Standar

| Variabel                  | Contoh                                | Keterangan                                   |
| ------------------------- | ------------------------------------- | -------------------------------------------- |
| `{{api_version}}`         | `v27.0`                               | Versi Graph API                              |
| `{{page_id}}`             | `1474478355753705`                    | ID Facebook Page                             |
| `{{fb_post_id}}`          | `1474478355753705_122104109805587616` | Format `{page_id}_{post_id}`                 |
| `{{ig_user_id}}`          | `17841414577147190`                   | ID Instagram Professional (Business/Creator) |
| `{{ig_media_id}}`         | `18064772636559629`                   | ID IG Feed / Carousel / Reels                |
| `{{ig_story_id}}`         | `17933868153429535`                   | ID IG Story aktif (`< 24` jam)               |
| `{{ad_account_id}}`       | `act_1010622031687343`                | Prefix `act_` wajib untuk Marketing API      |
| `{{business_id}}`         | `1181504014268175`                    | ID Business Manager                          |
| `{{pixel_id}}`            | `1703279057940687`                    | ID Meta Pixel / Dataset                      |
| `{{since}}` / `{{until}}` | `2026-11-01` / `2026-11-30`           | Format `YYYY-MM-DD` atau Unix timestamp      |
| `{{date_preset}}`         | `last_30d`                            | Alternatif rentang tanggal di Marketing API  |

### C. Format Error Standar (`OAuthException`)

**Response:**

```json
{
    "error": {
        "message": "(#100) The value must be a valid insights metric",
        "type": "OAuthException",
        "code": 100,
        "fbtrace_id": "A1B2C3D4E5"
    }
}
```

| HTTP  | `code` | Penyebab Umum                                                                          | Penanganan Backend                                        |
| ----- | ------ | -------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| `400` | `10`   | IG Story memiliki `< 5` unique viewers                                                 | Simpan status `below_threshold`, jangan dianggap fatal    |
| `400` | `100`  | Metrik invalid / deprecated / permission kurang (mis. `/stats` tanpa `ads_management`) | Cek daftar metrik valid & scope token                     |
| `400` | `190`  | Token invalid / expired / revoked                                                      | Tandai koneksi perlu reconnect / refresh token            |
| `429` | `4`    | Page Insights rate limit (request satuan berurutan)                                    | **Batching** metrik dalam 1 request + exponential backoff |

---

## 1. Auth & Account Discovery (7 Endpoints)

### 1.1 `GET /me` · Identitas User / Page

- **Token:** User atau Page | **Permission:** `public_profile` | **Status:** `200 OK`
- **Query:** `fields=id,name`, `access_token`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me?fields=id,name&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{ "id": "122104972893585482", "name": "Oka Mixasian" }
```

### 1.2 `GET /me/permissions` · Cek Permissions Efektif

- **Token:** **User** | **Permission:** `public_profile` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me/permissions?access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        { "permission": "read_insights", "status": "granted" },
        { "permission": "pages_show_list", "status": "granted" },
        { "permission": "ads_management", "status": "granted" },
        { "permission": "ads_read", "status": "granted" },
        { "permission": "business_management", "status": "granted" },
        { "permission": "instagram_basic", "status": "granted" },
        { "permission": "instagram_manage_insights", "status": "granted" },
        { "permission": "pages_read_engagement", "status": "granted" },
        { "permission": "pages_read_user_content", "status": "granted" },
        { "permission": "pages_manage_posts", "status": "granted" },
        { "permission": "public_profile", "status": "granted" }
    ]
}
```

### 1.3 `GET /me/accounts` · Daftar Facebook Page & Tasks

- **Token:** **User** | **Permission:** `pages_show_list` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me/accounts?fields=id,name,tasks&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1474478355753705",
            "name": "Oka Mixasian",
            "tasks": ["MANAGE", "CREATE_CONTENT", "ANALYZE"]
        }
    ]
}
```

### 1.4 `GET /me/accounts` · Ambil Page Access Token & ID IG Business

- **Token:** **User** | **Permission:** `pages_show_list`, `instagram_basic` _(+ `business_management` jika Page di BM)_ | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me/accounts?fields=id,name,access_token,instagram_business_account&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1474478355753705",
            "name": "Oka Mixasian",
            "access_token": "{{PAGE_ACCESS_TOKEN}}",
            "instagram_business_account": { "id": "17841414577147190" }
        }
    ]
}
```

### 1.5 `GET /{page_id}` · Relasi FB Page ke IG Professional

- **Token:** Page atau User | **Permission:** `pages_show_list`, `pages_read_engagement`, `instagram_basic` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}?fields=id,name,instagram_business_account&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "id": "1474478355753705",
    "name": "Oka Mixasian",
    "instagram_business_account": { "id": "17841414577147190" }
}
```

### 1.6 `GET /me/adaccounts` · Daftar Ad Account

- **Token:** **User** | **Permission:** `ads_read` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me/adaccounts?fields=id,name,account_id,account_status,currency&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "act_4372289656404760",
            "name": "Mixasian Test Ad Account",
            "account_id": "4372289656404760",
            "account_status": 1,
            "currency": "IDR"
        },
        {
            "id": "act_1010622031687343",
            "name": "Oka Mixasian",
            "account_id": "1010622031687343",
            "account_status": 1,
            "currency": "IDR"
        }
    ]
}
```

### 1.7 `GET /me/businesses` · Daftar Business Manager

- **Token:** **User** | **Permission:** `business_management` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/me/businesses?fields=id,name&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        { "id": "1186869204274374", "name": "Business A" },
        { "id": "1181504014268175", "name": "Business B" }
    ]
}
```

---

## 2. Facebook Page API (15 Endpoints)

### 2.1 `GET /{page_id}` · Profil & Total Followers

- **Token:** Page | **Permission:** `pages_show_list`, `pages_read_engagement` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}?fields=id,name,followers_count,fan_count,link,category&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "id": "1474478355753705",
    "name": "Oka Mixasian",
    "followers_count": 0,
    "fan_count": 0,
    "link": "https://www.facebook.com/1474478355753705",
    "category": "Social Media Agency"
}
```

### 2.2 `GET /{page_id}/insights` (Batched · Direkomendasikan)

- **Token:** Page | **Permission:** `read_insights`, `pages_read_engagement` | **Status:** `200 OK`
- **Fungsi:** Mencegah `HTTP 429 code 4` dengan menggabungkan metrik dalam 1 request.

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}/insights?metric=page_media_view,page_follows,page_views_total&period=day&since={{since}}&until={{until}}&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "name": "page_media_view",
            "period": "day",
            "values": [
                { "value": 120, "end_time": "2026-11-02T08:00:00+0000" }
            ],
            "title": "Daily Total Media View",
            "description": "Total views including posts, stories, ads and other content on your Page."
        },
        {
            "name": "page_follows",
            "period": "day",
            "values": [{ "value": 50, "end_time": "2026-11-02T08:00:00+0000" }],
            "title": "Daily Page Follows",
            "description": "Lifetime total follows (follows minus unfollows). Never sum daily values."
        },
        {
            "name": "page_views_total",
            "period": "day",
            "values": [{ "value": 14, "end_time": "2026-11-02T08:00:00+0000" }],
            "title": "Daily Total views count per Page"
        }
    ]
}
```

### 2.3–2.10 `GET /{page_id}/insights` · Daftar Metrik Page Lainnya

- **Token:** Page | **Permission:** `read_insights`, `pages_read_engagement` | **Period:** `day` | **Query:** `metric=<nama>&period=day&since={{since}}&until={{until}}&access_token={{PAGE_ACCESS_TOKEN}}`

| #    | `metric`                            | Label / Sifat           | Status   | Catatan                                                                   |
| ---- | ----------------------------------- | ----------------------- | -------- | ------------------------------------------------------------------------- |
| 2.3  | `page_media_view`                   | **total** _(incl. ads)_ | `200 OK` | Pengganti `page_impressions`; rawan `429` jika dipanggil satuan berurutan |
| 2.4  | `page_total_media_view_unique`      | **total**               | `200 OK` | Pengganti `page_impressions_unique`; field `title` dapat bernilai `null`  |
| 2.5  | `page_post_engagements`             | total                   | `200 OK` | Like, komentar, share, dan interaksi post                                 |
| 2.6  | `page_follows`                      | **lifetime**            | `200 OK` | Kumulatif total follower · **jangan dijumlahkan harian**                  |
| 2.7  | `page_daily_follows_unique`         | harian                  | `200 OK` | `Daily New Follows` (dipakai untuk grafik Follows Hal 2)                  |
| 2.8  | `page_views_total`                  | harian                  | `200 OK` | Kunjungan profil Page (`Visits`)                                          |
| 2.9  | `page_actions_post_reactions_total` | harian                  | `200 OK` | Dapat mengembalikan `{}` bila tidak ada reaksi                            |
| 2.10 | `page_total_actions`                | harian                  | `200 OK` | Klik info kontak & tombol CTA Page                                        |

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}/insights?metric=page_total_media_view_unique&period=day&since={{since}}&until={{until}}&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "name": "page_total_media_view_unique",
            "period": "day",
            "values": [{ "value": 85, "end_time": "2026-11-02T08:00:00+0000" }],
            "title": null,
            "id": "1474478355753705/insights/page_total_media_view_unique/day"
        }
    ]
}
```

### 2.11 `GET /{page_id}/published_posts` · Daftar Postingan + Total Count

- **Token:** Page | **Permission:** `pages_read_engagement` _(+ `pages_read_user_content`)_ | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}/published_posts?fields=id,message,created_time,permalink_url,shares&summary=total_count&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1474478355753705_122104109805587616",
            "message": "Caption post",
            "created_time": "2026-12-20T05:00:00+0000",
            "permalink_url": "https://www.facebook.com/..."
        }
    ],
    "summary": { "total_count": 3 }
}
```

_Catatan: `message` hilang jika kosong; `shares` hilang jika `0`._

### 2.12–2.14 `GET /{page_id}/feed`, `/videos`, `/video_reels`

- **Token:** Page | **Permission:** `pages_read_engagement`, `pages_read_user_content` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}/feed?fields=id,message,created_time,permalink_url&access_token={{PAGE_ACCESS_TOKEN}}
GET https://graph.facebook.com/v27.0/{{page_id}}/videos?fields=id,description,created_time,permalink_url,length&access_token={{PAGE_ACCESS_TOKEN}}
GET https://graph.facebook.com/v27.0/{{page_id}}/video_reels?fields=id,description,created_time,permalink_url&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1474478355753705_122104109805587616",
            "message": "Caption post",
            "created_time": "2026-12-20T05:00:00+0000",
            "permalink_url": "https://www.facebook.com/..."
        }
    ]
}
```

### 2.15 `GET /{page_id}/stories` · Daftar Facebook Page Stories

- **Token:** Page | **Permission:** **`pages_manage_posts`**, `pages_read_engagement` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{page_id}}/stories?access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "post_id": "1722455426076025",
            "status": "published",
            "media_type": "photo",
            "media_id": "122103588387587616"
        }
    ]
}
```

---

## 3. Facebook Post API (7 Endpoints)

### 3.1 `GET /{fb_post_id}` · Ringkasan Post (Reaksi, Komentar, Share)

- **Token:** Page | **Permission:** `pages_read_engagement` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{fb_post_id}}?fields=id,message,created_time,permalink_url,reactions.summary(true),comments.summary(true),shares&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "id": "1474478355753705_122103559035587616",
    "created_time": "2026-12-20T05:00:00+0000",
    "reactions": { "data": [], "summary": { "total_count": 2 } },
    "comments": { "data": [], "summary": { "total_count": 0 } }
}
```

### 3.2–3.7 `GET /{fb_post_id}/insights` · Metrik per Post

- **Token:** Page | **Permission:** `read_insights`, `pages_read_engagement` | **Status:** `200 OK`

| #   | `metric`                       | `period`           | Catatan                                                   |
| --- | ------------------------------ | ------------------ | --------------------------------------------------------- |
| 3.2 | `post_media_view`              | `lifetime`         | Total views per post (`title` bisa `null`)                |
| 3.3 | `post_total_media_view_unique` | `lifetime` + `day` | Mengembalikan **2 objek** (`lifetime` dan `day`)          |
| 3.4 | `post_clicks`                  | `lifetime`         | Total klik pada post                                      |
| 3.5 | `post_clicks_by_type`          | `lifetime`         | Breakdown klik, termasuk **`"link clicks"`**              |
| 3.6 | `post_reactions_by_type_total` | `lifetime`         | Breakdown `like`, `love`, `haha`, `wow`, `sorry`, `anger` |
| 3.7 | `post_activity_by_action_type` | `lifetime`         | Breakdown aktivitas (`like`, `comment`, `share`)          |

**Contoh Live (`3.5` `post_clicks_by_type`):**

**Request:**

```http
GET https://graph.facebook.com/v27.0/1474478355753705_122104109805587616/insights?metric=post_clicks_by_type&period=lifetime&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "name": "post_clicks_by_type",
            "period": "lifetime",
            "values": [{ "value": { "link clicks": 1 } }],
            "title": "Lifetime Matched Audience Targeting Consumptions by Type",
            "description": "Lifetime: The number of clicks anywhere in the post on News Feed from users that matched the audience targeting on the post, by type. (Total Count)",
            "id": "1474478355753705_122104109805587616/insights/post_clicks_by_type/lifetime"
        }
    ]
}
```

_Catatan: key `"link clicks"` bisa hilang jika `0` (wajib `?? 0`). Bersifat `lifetime` akumulatif News Feed, tidak identik 100% dengan agregat 28 hari Business Suite._

---

## 4. Instagram Account API (14 Endpoints)

### 4.1 `GET /{ig_user_id}` · Profil IG & Header Visual Feed

- **Token:** Page / User | **Permission:** `instagram_basic`, `pages_read_engagement` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_user_id}}?fields=id,username,name,followers_count,follows_count,media_count,biography,website&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "id": "17841414577147190",
    "username": "oka.mixasian",
    "followers_count": 0,
    "follows_count": 1,
    "media_count": 1
}
```

### 4.2–4.12 `GET /{ig_user_id}/insights` · Metrik Akun IG

- **Token:** Page / User | **Permission:** `instagram_basic`, `instagram_manage_insights` | **Status:** `200 OK`

| #    | `metric`                      | `period`   | `metric_type`   | Catatan                                                                 |
| ---- | ----------------------------- | ---------- | --------------- | ----------------------------------------------------------------------- |
| 4.2  | `views`                       | `day`      | `total_value`   | Total views akun                                                        |
| 4.3  | `reach`                       | `day`      | _(time series)_ | Mengembalikan array `values[]` harian                                   |
| 4.4  | `total_interactions`          | `day`      | `total_value`   | **total** _(incl. boosted content)_                                     |
| 4.5  | `profile_views`               | `day`      | `total_value`   | Jumlah kunjungan profil                                                 |
| 4.6  | `accounts_engaged`            | `day`      | `total_value`   | **total** _(incl. ads)_                                                 |
| 4.7  | `website_clicks`              | `day`      | `total_value`   | Time-series deprecated `v21.0`; `total_value` masih `200 OK` di `v27.0` |
| 4.8  | `profile_links_taps`          | `day`      | `total_value`   | Tap tombol kontak (telp/email/teks/arah · **bukan** link eksternal bio) |
| 4.9  | `likes,comments,shares,saves` | `day`      | `total_value`   | Combined breakdown interaksi akun                                       |
| 4.10 | `follower_count`              | `day`      | _(time series)_ | `data: []` jika `< 100` followers                                       |
| 4.11 | `follows_and_unfollows`       | `day`      | `total_value`   | `data: []` jika `< 100` followers                                       |
| 4.12 | `follower_demographics`       | `lifetime` | `total_value`   | Wajib `breakdown=age,gender`; `data: []` jika `< 100` followers         |

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_user_id}}/insights?metric=profile_views&period=day&metric_type=total_value&since={{since}}&until={{until}}&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response (contoh `total_value`):**

```json
{
    "data": [
        {
            "name": "profile_views",
            "period": "day",
            "total_value": { "value": 12 },
            "title": "Profile visits"
        }
    ]
}
```

### 4.13 `GET /{ig_user_id}/media` · Daftar Feed, Carousel, & Reels

- **Token:** Page / User | **Permission:** `instagram_basic` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_user_id}}/media?fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count,thumbnail_url,media_url&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "18064772636559629",
            "media_type": "IMAGE",
            "media_product_type": "FEED",
            "permalink": "https://www.instagram.com/p/...",
            "timestamp": "2026-12-20T05:00:00+0000",
            "like_count": 0,
            "comments_count": 0
        }
    ]
}
```

_Catatan: filter `media_product_type == "REELS"` untuk halaman Sorotan Reels; `media_url` video dengan musik berlisensi dapat dihilangkan Meta._

### 4.14 `GET /{ig_user_id}/stories` · Daftar Story Aktif (`< 24` jam)

- **Token:** Page / User | **Permission:** `instagram_basic` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_user_id}}/stories?fields=id,caption,media_type,media_product_type,permalink,timestamp,media_url&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "17933868153429535",
            "media_type": "IMAGE",
            "media_product_type": "STORY",
            "permalink": "https://www.instagram.com/stories/...",
            "timestamp": "2026-12-21T08:00:00+0000"
        }
    ]
}
```

---

## 5. Instagram Media & Story Insights (3 Endpoints)

### 5.1 `GET /{ig_media_id}/insights` · 7 Metrik Konten (Combined)

- **Token:** Page / User | **Permission:** `instagram_basic`, `instagram_manage_insights` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_media_id}}/insights?metric=views,reach,saved,shares,likes,comments,total_interactions&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        { "name": "views", "period": "lifetime", "values": [{ "value": 42 }] },
        { "name": "reach", "period": "lifetime", "values": [{ "value": 30 }] },
        { "name": "saved", "period": "lifetime", "values": [{ "value": 1 }] },
        { "name": "shares", "period": "lifetime", "values": [{ "value": 0 }] },
        { "name": "likes", "period": "lifetime", "values": [{ "value": 3 }] },
        {
            "name": "comments",
            "period": "lifetime",
            "values": [{ "value": 0 }]
        },
        {
            "name": "total_interactions",
            "period": "lifetime",
            "values": [{ "value": 4 }]
        }
    ]
}
```

### 5.2 `GET /{ig_story_id}/insights` · 6 Metrik Story

- **Token:** Page / User | **Permission:** `instagram_basic`, `instagram_manage_insights` | **Status:** `200 OK` _(jika `>= 5` unique viewers)_

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_story_id}}/insights?metric=views,reach,replies,shares,total_interactions,navigation&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        { "name": "views", "period": "lifetime", "values": [{ "value": 6 }] },
        { "name": "reach", "period": "lifetime", "values": [{ "value": 5 }] },
        { "name": "replies", "period": "lifetime", "values": [{ "value": 0 }] },
        { "name": "shares", "period": "lifetime", "values": [{ "value": 0 }] },
        {
            "name": "total_interactions",
            "period": "lifetime",
            "values": [{ "value": 0 }]
        },
        {
            "name": "navigation",
            "period": "lifetime",
            "values": [{ "value": 6 }]
        }
    ]
}
```

_Jika `< 5` viewers: `HTTP 400 code 10: Not enough viewers for the media to show insights`._

### 5.3 `GET /{ig_story_id}/insights?metric=link_clicks` · Tap Link Story

- **Token:** Page / User (**khusus Facebook Login**) | **Permission:** `instagram_basic`, `instagram_manage_insights` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ig_story_id}}/insights?metric=link_clicks&access_token={{PAGE_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "name": "link_clicks",
            "period": "lifetime",
            "values": [{ "value": 0 }],
            "description": "The number of taps on links in your story."
        }
    ]
}
```

---

## 6. Ads Performance · Marketing API (4 Endpoints)

> **Catatan:** `impressions` masih **aktif** di Marketing API. `action_attribution_windows` `7d_view` dan `28d_view` deprecated sejak **12 Jan 2026**.

### 6.1 `GET /{ad_account_id}/campaigns`

- **Token:** **User** | **Permission:** `ads_read` _(+ `business_management` jika di BM)_ | **Status:** `200 OK` (`data: []`)

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ad_account_id}}/campaigns?fields=id,name,objective,status&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{ "data": [] }
```

_Saat ada campaign aktif, tiap item berisi `id`, `name`, `objective`, dan `status`._

### 6.2 `GET /{ad_account_id}/ads`

- **Token:** **User** | **Permission:** `ads_read` _(+ `business_management` jika di BM)_ | **Status:** `200 OK` (`data: []`)

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ad_account_id}}/ads?fields=id,name,status,campaign_id&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{ "data": [] }
```

_Saat ada iklan aktif, tiap item berisi `id`, `name`, `status`, dan `campaign_id`._

### 6.3 `GET /{ad_account_id}/insights` (`level=campaign`)

- **Token:** **User** | **Permission:** `ads_read` _(+ `business_management` jika di BM)_ | **Status:** `200 OK` (`data: []`)

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ad_account_id}}/insights?level=campaign&fields=campaign_name,objective,reach,impressions,spend,ctr,actions,cost_per_action_type&date_preset={{date_preset}}&access_token={{USER_ACCESS_TOKEN}}
```

**Response (struktur saat ada campaign aktif):**

```json
{
    "data": [
        {
            "campaign_name": "Campaign A",
            "objective": "OUTCOME_TRAFFIC",
            "reach": "76402",
            "impressions": "135449",
            "spend": "1096302",
            "ctr": "1.24",
            "actions": [{ "action_type": "link_click", "value": "1509" }],
            "cost_per_action_type": [
                { "action_type": "link_click", "value": "727" }
            ]
        }
    ]
}
```

_Catatan: tidak ada `action_type` baku universal untuk `Instagram profile visits` & `Instagram follows` di semua campaign · wajib verifikasi pada akun iklan aktif klien._

### 6.4 `GET /{ad_account_id}/insights` (`level=ad`)

- **Token:** **User** | **Permission:** `ads_read` _(+ `business_management` jika di BM)_ | **Status:** `200 OK` (`data: []`)

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ad_account_id}}/insights?level=ad&fields=ad_name,campaign_name,reach,impressions,spend,ctr,actions,cost_per_action_type&date_preset={{date_preset}}&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{ "data": [] }
```

_Saat ada iklan aktif, struktur field sama dengan `level=campaign` ditambah `ad_name`._

---

## 7. Pixel & Linktree Events · Events Manager (6 Endpoints)

### 7.1 `GET /{ad_account_id}/adspixels` · Daftar Pixel di Ad Account

- **Token:** **User** | **Permission:** `ads_read` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{ad_account_id}}/adspixels?fields=id,name,is_unavailable,last_fired_time&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1703279057940687",
            "name": "Mixasian Test Pixel",
            "is_unavailable": false
        }
    ]
}
```

### 7.2 `GET /{business_id}/owned_pixels` · Daftar Pixel Milik Business Manager

- **Token:** **User** | **Permission:** `business_management` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{business_id}}/owned_pixels?fields=id,name,is_unavailable,last_fired_time&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "id": "1703279057940687",
            "name": "Mixasian Test Pixel",
            "is_unavailable": false
        }
    ]
}
```

### 7.3 `GET /{pixel_id}` · Detail & Status Pixel

- **Token:** **User** | **Permission:** `ads_read` | **Status:** `200 OK`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{pixel_id}}?fields=id,name,is_unavailable,last_fired_time,creation_time&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "id": "1703279057940687",
    "name": "Mixasian Test Pixel",
    "is_unavailable": false,
    "creation_time": "2026-12-22T00:00:00+0000"
}
```

### 7.4 `GET /{pixel_id}/da_checks` · Diagnostik Pixel

- **Token:** **User** | **Permission:** `ads_read` | **Status:** `200 OK` (`2` check `passed`)

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{pixel_id}}/da_checks?access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{
    "data": [
        {
            "key": "pixel_firing",
            "result": "passed",
            "title": "Pixel diagnostic check"
        }
    ]
}
```

_Catatan: pada uji live, `da_checks` mengembalikan `2` check berstatus `passed`._

### 7.5 `GET /{pixel_id}/stats` · Statistik Event, Sumber, & Match Key

- **Token:** **User** | **Permission:** **`ads_management`** _(terbukti wajib; tanpa izin ini → `#100 Permission Denied`)_ | **Status:** `200 OK` (`data: []`)
- **Query `aggregation`:** `event`, `event_source`, atau `match_keys`

**Request:**

```http
GET https://graph.facebook.com/v27.0/{{pixel_id}}/stats?aggregation=event&access_token={{USER_ACCESS_TOKEN}}
```

**Response:**

```json
{ "data": [] }
```

### 7.6 `GET /dataset_quality` · Event Match Quality (EMQ)

- **Token:** **User** | **Permission:** `ads_read`, `business_management` | **Status:** `200 OK` (`{}` sebelum event terkirim)
- _Catatan: dipanggil sebagai top-level edge `/dataset_quality?dataset_id=...`, **bukan** field `capi_emq` pada `/{pixel_id}`._

**Request:**

```http
GET https://graph.facebook.com/v27.0/dataset_quality?dataset_id={{pixel_id}}&fields=web{event_name,event_match_quality{composite_score,diagnostics,match_key_feedback}}&access_token={{USER_ACCESS_TOKEN}}
```

**Response (saat belum ada event):**

```json
{}
```

_Saat aktif, `web[]` berisi `event_name` dan `event_match_quality` (`composite_score` 0–10, `match_key_feedback`, `diagnostics`)._

---

## 8. Error, Deprecated & Negative Tests (8 Checks)

Semua request di bawah **sengaja mengembalikan `HTTP 400`** untuk memverifikasi perilaku error & deprecation di `v27.0`:

| #   | Request                                                         | Expected Code | Alasan                                                |
| --- | --------------------------------------------------------------- | ------------- | ----------------------------------------------------- |
| 8.1 | `GET /{page_id}?fields=id,name&access_token=INVALID_TOKEN_TEST` | `190`         | Token invalid                                         |
| 8.2 | `GET /{page_id}/insights?metric=metric_tidak_ada&period=day`    | `100`         | Nama metrik tidak valid                               |
| 8.3 | `GET /{page_id}/insights?metric=page_fans&period=lifetime`      | `100`         | Deprecated (`Nov 15, 2025`) → pakai `page_follows`    |
| 8.4 | `GET /{page_id}/insights?metric=page_impressions&period=day`    | `100`         | Deprecated (`Jun 15, 2026`) → pakai `page_media_view` |
| 8.5 | `GET /{fb_post_id}/insights?metric=post_impressions`            | `100`         | Deprecated → pakai `post_media_view`                  |
| 8.6 | `GET /{ig_user_id}/insights?metric=impressions&period=day`      | `100`         | Deprecated (`v22.0+`) → pakai `views`                 |
| 8.7 | `GET /{ig_media_id}/insights?metric=impressions`                | `100`         | Deprecated (`v22.0+`) → pakai `views`                 |
| 8.8 | `GET /{ig_story_id}/insights?metric=exits`                      | `100`         | Deprecated → agregat dalam `navigation`               |

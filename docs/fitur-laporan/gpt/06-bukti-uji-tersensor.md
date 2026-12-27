# 06 · Bukti pengujian tersensor

| Tahap                                     | Cakupan                       | Hasil                                                                                                                          |
| ----------------------------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Newman dengan API Meta · 21 Desember 2026 | 63 request lama, termasuk F07 | 51 lulus, 6 HTTP 200 tanpa data lengkap, 6 ditolak. 108 dari 126 pemeriksaan lulus.                                            |
| Uji ulang terarah dengan API Meta         | 20 dari 63 request            | 13 lulus, 6 belum lengkap, 1 ditolak (F07). S01–S05 berhasil.                                                                  |
| Koleksi 22 Desember 2026                  | 73 GET dalam 8 folder         | 62 ID lama dipertahankan, F07 dikeluarkan, 11 ID baru. Belum ada run live penuh versi ini.                                     |
| Simulasi lokal Newman                     | 73 GET dengan respons buatan  | Skenario positif lulus. Skenario negatif mendeteksi 7 kasus, 8 request tanpa objek dilewati. Tanpa token tidak ada pengiriman. |

## Uji ulang 20 request

Ringkasan berasal dari eksekusi Newman susulan dalam sesi pengujian. Respons mentah susulan tidak disimpan. JSON di bawah tetap memuat eksekusi pertama.

| Hasil           | ID dan observasi                                                                              |
| --------------- | --------------------------------------------------------------------------------------------- |
| 8 kontrol lulus | M01, A01, M04, M18, M22, M05, D01 dan M16. M05 menunjukkan 0 pengikut. D01 menunjukkan IMAGE. |
| 5 Story lulus   | S01 views 6, S02 reach 5, S03 replies 0, S04 shares 0 dan S05 total_interactions 0.           |
| 6 belum lengkap | P04 dan P05 objek kosong, P06 tanpa shares, I01 dan I03 daftar kosong, D02 tanpa anak.        |
| 1 ditolak       | F07 HTTP 400, #100. Tidak ada lagi di koleksi aktif.                                          |

## Arsip eksekusi pertama · 21 Desember 2026

**51 dari 63 request lulus kedua pemeriksaan.** Enam mendapat HTTP 200 tanpa data yang dibutuhkan. Enam ditolak Meta. Newman 6.2.3 menjalankan 126 pemeriksaan, 108 lulus dan 18 gagal. Kode keluar 1 mencerminkan kegagalan pemeriksaan.

Akun Oka Mixasian, Graph API v27.0. Eksekusi awal berlangsung 21 Desember 2026 pukul 16.40–16.41 WITA.

[JSON](postman/hasil-live.json) memuat cuplikan respons tersensor. Waktu dalam milidetik. Tes memeriksa HTTP dan isi respons.

| ID  | HTTP | Tes lulus |   ms | Ringkasan                                                                            |
| --- | ---: | --------: | ---: | ------------------------------------------------------------------------------------ |
| M01 |  200 |       2/2 |  456 | id, name                                                                             |
| A01 |  200 |       2/2 |  298 | 10 objek                                                                             |
| M02 |  200 |       2/2 |  409 | 1 objek                                                                              |
| M03 |  200 |       2/2 |  454 | 1 objek                                                                              |
| M04 |  200 |       2/2 | 1081 | instagram_business_account, id                                                       |
| M17 |  200 |       2/2 |  338 | id, name, followers_count, fan_count                                                 |
| M18 |  200 |       2/2 |  485 | [0,0]                                                                                |
| M19 |  200 |       2/2 |  555 | [0,0]                                                                                |
| M20 |  200 |       2/2 |  512 | [0,0]                                                                                |
| F01 |  200 |       2/2 |  503 | [0,0]                                                                                |
| F02 |  200 |       2/2 |  376 | [0,0]                                                                                |
| F03 |  200 |       2/2 |  415 | [0,0]                                                                                |
| F04 |  200 |       2/2 |  393 | [0,0]                                                                                |
| F05 |  200 |       2/2 |  446 | [0,0]                                                                                |
| F06 |  200 |       2/2 |  509 | [0,0]                                                                                |
| F07 |  400 |       0/2 |  429 | (#100) The value must be a valid insights metric                                     |
| M21 |  200 |       2/2 |  522 | 1 objek                                                                              |
| M22 |  200 |       2/2 |  442 | id, comments, reactions                                                              |
| M23 |  200 |       2/2 |  362 | [0]                                                                                  |
| P01 |  200 |       2/2 |  529 | 1 objek                                                                              |
| P02 |  200 |       2/2 |  433 | 1 objek                                                                              |
| P03 |  200 |       2/2 |  397 | [0]                                                                                  |
| P04 |  200 |       1/2 |  507 | [{}]                                                                                 |
| P05 |  200 |       1/2 |  420 | [{}]                                                                                 |
| P06 |  200 |       1/2 |  372 | id                                                                                   |
| M05 |  200 |       2/2 |  427 | id, followers_count, follows_count, media_count, name, username                      |
| M06 |  200 |       2/2 |  545 | [0]                                                                                  |
| M07 |  200 |       2/2 |  644 | [0,0]                                                                                |
| M08 |  200 |       2/2 |  783 | [0]                                                                                  |
| M09 |  200 |       2/2 |  457 | [0]                                                                                  |
| I01 |  200 |       1/2 |  518 | data kosong                                                                          |
| I02 |  200 |       2/2 |  416 | [0]                                                                                  |
| I03 |  200 |       1/2 |  558 | data kosong                                                                          |
| I04 |  200 |       2/2 |  560 | [0]                                                                                  |
| I05 |  200 |       2/2 |  666 | [0]                                                                                  |
| I06 |  200 |       2/2 |  604 | [0]                                                                                  |
| I07 |  200 |       2/2 |  734 | [0]                                                                                  |
| I08 |  200 |       2/2 |  929 | [0]                                                                                  |
| I09 |  200 |       2/2 |  808 | [0]                                                                                  |
| M10 |  200 |       2/2 |  501 | 1 objek                                                                              |
| M11 |  200 |       2/2 |  556 | [0]                                                                                  |
| M12 |  200 |       2/2 |  396 | [0]                                                                                  |
| M13 |  200 |       2/2 |  815 | [0]                                                                                  |
| M14 |  200 |       2/2 |  503 | [0]                                                                                  |
| M15 |  200 |       2/2 |  430 | [0]                                                                                  |
| D01 |  200 |       2/2 |  381 | id, comments_count, like_count, media_product_type, media_type, permalink, timestamp |
| D02 |  200 |       1/2 |  524 | 0 objek                                                                              |
| D03 |  200 |       2/2 |  429 | [0]                                                                                  |
| D04 |  200 |       2/2 |  343 | [0]                                                                                  |
| D05 |  200 |       2/2 |  498 | [0]                                                                                  |
| M16 |  200 |       2/2 |  937 | 1 objek                                                                              |
| S01 |  400 |       0/2 | 1442 | (#10) Not enough viewers for the media to show insights                              |
| S02 |  400 |       0/2 | 1298 | (#10) Not enough viewers for the media to show insights                              |
| S03 |  400 |       0/2 | 1168 | (#10) Not enough viewers for the media to show insights                              |
| S04 |  400 |       0/2 | 1149 | (#10) Not enough viewers for the media to show insights                              |
| S05 |  400 |       0/2 | 1170 | (#10) Not enough viewers for the media to show insights                              |
| R01 |  200 |       2/2 |  569 | [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0]                                            |
| R02 |  200 |       2/2 |  536 | [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0]                                            |
| R03 |  200 |       2/2 |  428 | [0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0]                                            |
| R04 |  200 |       2/2 | 1195 | [0]                                                                                  |
| R05 |  200 |       2/2 |  772 | [0]                                                                                  |
| R06 |  200 |       2/2 | 1133 | [0]                                                                                  |
| R07 |  200 |       2/2 |  527 | [0]                                                                                  |

## Arsip manual

Akun Oka Mixasian. Nomor 1–23 berpadanan dengan M01–M23 secara historis. Uji manual 1 membaca identitas User, sedangkan M01 sekarang memeriksa Page. Token, tautan paging dan kursor telah disensor. ID aset dan tautan publik tetap ada untuk pencocokan internal.

## Uji 1 (baris 15)

```http
GET /me?fields=id,name
```

```json
{
    "id": "122104972893585482",
    "name": "Oka Mixasian"
}
```

## Uji 2 (baris 22)

```http
GET /me/accounts?fields=id,name,tasks
```

```json
{
    "data": [
        {
            "id": "1474478355753705",
            "name": "Oka Mixasian",
            "tasks": [
                "MANAGE",
                "CREATE_CONTENT",
                "MODERATE",
                "MESSAGING",
                "ADVERTISE",
                "ANALYZE",
                "MANAGE_LEADS"
            ]
        }
    ],
    "paging": {
        "cursors": {
            "before": "[DISENSOR]",
            "after": "[DISENSOR]"
        }
    }
}
```

## Uji 3 (baris 47)

```http
GET /me/accounts?fields=id,name,access_token
```

```json
{
    "data": [
        {
            "id": "1474478355753705",
            "name": "Oka Mixasian",
            "access_token": "[DISENSOR]"
        }
    ],
    "paging": {
        "cursors": {
            "before": "[DISENSOR]",
            "after": "[DISENSOR]"
        }
    }
}
```

## Uji 4 (baris 64)

```http
GET /{PAGE_ID}?fields=instagram_business_account
```

```json
{
    "instagram_business_account": {
        "id": "17841414577147190"
    },
    "id": "1474478355753705"
}
```

## Uji 5 (baris 76)

```http
GET /{IG_USER_ID}?fields=id,username,name,followers_count,follows_count,media_count
```

```json
{
    "id": "17841414577147190",
    "followers_count": 0,
    "follows_count": 0,
    "media_count": 0,
    "name": "Oka Mixasian",
    "username": "oka.mixasian"
}
```

## Uji 6 (baris 86)

```http
GET /{IG_USER_ID}/insights?metric=views&period=day&metric_type=total_value
```

```json
{
    "data": [
        {
            "id": "17841414577147190/insights/views/day",
            "name": "views",
            "period": "day",
            "title": "Views",
            "description": "The number of times your content was played or displayed. Content includes reels, posts, stories.",
            "total_value": {
                "value": 0
            }
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 7 (baris 107)

```http
GET /{IG_USER_ID}/insights?metric=reach&period=day
```

```json
{
    "data": [
        {
            "id": "17841414577147190/insights/reach/day",
            "name": "reach",
            "period": "day",
            "values": [
                {
                    "value": 0,
                    "end_time": "2026-12-19T08:00:00+0000"
                },
                {
                    "value": 0,
                    "end_time": "2026-12-20T08:00:00+0000"
                }
            ],
            "title": "Reach",
            "description": "The total number of times that the business account's media objects have been uniquely viewed."
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 8 (baris 135)

```http
GET /{IG_USER_ID}/insights?metric=total_interactions&period=day&metric_type=total_value
```

```json
{
    "data": [
        {
            "id": "17841414577147190/insights/total_interactions/day",
            "name": "total_interactions",
            "period": "day",
            "title": "Content interactions",
            "description": "The total number of post interactions, story interactions, reels interactions, video interactions and live video interactions, including any interactions on boosted content.",
            "total_value": {
                "value": 0
            }
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 9 (baris 156)

```http
GET /{IG_USER_ID}/insights?metric=profile_views&period=day&metric_type=total_value
```

```json
{
    "data": [
        {
            "id": "17841414577147190/insights/profile_views/day",
            "name": "profile_views",
            "period": "day",
            "title": "Profile visits",
            "description": "The number of times that your profile was visited.",
            "total_value": {
                "value": 0
            }
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 10 (baris 177)

```http
GET /{IG_USER_ID}/media?fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count
```

```json
{
    "data": [
        {
            "id": "18064772636559629",
            "comments_count": 0,
            "like_count": 0,
            "media_product_type": "FEED",
            "media_type": "IMAGE",
            "permalink": "https://www.instagram.com/p/DhM8UXHIxZX/",
            "timestamp": "2026-12-21T07:28:44+0000"
        }
    ],
    "paging": {
        "cursors": {
            "before": "[DISENSOR]",
            "after": "[DISENSOR]"
        }
    }
}
```

## Uji 11 (baris 199)

```http
GET /{MEDIA_ID}/insights?metric=views
```

```json
{
    "data": [
        {
            "id": "18064772636559629/insights/views/lifetime",
            "name": "views",
            "period": "lifetime",
            "title": "Views",
            "description": "The number of times your post was played or displayed.",
            "values": [
                {
                    "value": 0
                }
            ]
        }
    ]
}
```

## Uji 12 (baris 218)

```http
GET /{MEDIA_ID}/insights?metric=reach
```

```json
{
    "data": [
        {
            "id": "18064772636559629/insights/reach/lifetime",
            "name": "reach",
            "period": "lifetime",
            "title": "Accounts reached",
            "description": "The number of unique accounts that have seen this post at least once. Reach is different from impressions, which may include multiple views of your post by the same accounts. This metric is estimated.",
            "values": [
                {
                    "value": 0
                }
            ]
        }
    ]
}
```

## Uji 13 (baris 237)

```http
GET /{MEDIA_ID}/insights?metric=saved
```

```json
{
    "data": [
        {
            "id": "18064772636559629/insights/saved/lifetime",
            "name": "saved",
            "period": "lifetime",
            "title": "Saved",
            "description": "The number of saves of your post.",
            "values": [
                {
                    "value": 0
                }
            ]
        }
    ]
}
```

## Uji 14 (baris 256)

```http
GET /{MEDIA_ID}/insights?metric=shares
```

```json
{
    "data": [
        {
            "id": "18064772636559629/insights/shares/lifetime",
            "name": "shares",
            "period": "lifetime",
            "title": "Shares",
            "description": "The number of shares of your post.",
            "values": [
                {
                    "value": 0
                }
            ]
        }
    ]
}
```

## Uji 15 (baris 275)

```http
GET /{MEDIA_ID}/insights?metric=total_interactions
```

```json
{
    "data": [
        {
            "id": "18064772636559629/insights/total_interactions/lifetime",
            "name": "total_interactions",
            "period": "lifetime",
            "title": "Post interactions",
            "description": "The number of likes, saves, comments and shares on your post minus the number of unlikes, unsaves and deleted comments.",
            "values": [
                {
                    "value": 0
                }
            ]
        }
    ]
}
```

## Uji 16 (baris 295)

```http
GET /{IG_USER_ID}/stories
```

```json
{
    "data": [
        {
            "id": "17933868153429535"
        }
    ],
    "paging": {
        "cursors": {
            "before": "[DISENSOR]",
            "after": "[DISENSOR]"
        }
    }
}
```

## Uji 17 (baris 322)

```http
GET /{PAGE_ID}?fields=id,name,followers_count,fan_count
```

```json
{
    "id": "1474478355753705",
    "name": "Oka Mixasian",
    "followers_count": 0,
    "fan_count": 0
}
```

## Uji 18 (baris 336)

```http
GET /{PAGE_ID}/insights?metric=page_media_view&period=day
```

```json
{
    "data": [
        {
            "name": "page_media_view",
            "period": "day",
            "values": [
                {
                    "value": 0,
                    "end_time": "2026-12-19T08:00:00+0000"
                },
                {
                    "value": 0,
                    "end_time": "2026-12-20T08:00:00+0000"
                }
            ],
            "title": "Facebook views",
            "description": "The number of times that any content from your Page was displayed on a person's screen, including posts, stories, ads and other content on your Page.",
            "id": "1474478355753705/insights/page_media_view/day"
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 19 (baris 365)

```http
GET /{PAGE_ID}/insights?metric=page_total_media_view_unique&period=day
```

```json
{
    "data": [
        {
            "name": "page_total_media_view_unique",
            "period": "day",
            "values": [
                {
                    "value": 0,
                    "end_time": "2026-12-19T08:00:00+0000"
                },
                {
                    "value": 0,
                    "end_time": "2026-12-20T08:00:00+0000"
                }
            ],
            "title": null,
            "description": "The number of total unique media viewers for the FB Page",
            "id": "1474478355753705/insights/page_total_media_view_unique/day"
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 20 (baris 396)

```http
GET /{PAGE_ID}/insights?metric=page_post_engagements&period=day
```

```json
{
    "data": [
        {
            "name": "page_post_engagements",
            "period": "day",
            "values": [
                {
                    "value": 0,
                    "end_time": "2026-12-19T08:00:00+0000"
                },
                {
                    "value": 0,
                    "end_time": "2026-12-20T08:00:00+0000"
                }
            ],
            "title": "Daily Post Engagements",
            "description": "Daily: The number of times people have engaged with your posts through like, comments and shares and more.",
            "id": "1474478355753705/insights/page_post_engagements/day"
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

## Uji 21 (baris 427)

```http
GET /{PAGE_ID}/published_posts?fields=id,message,created_time,permalink_url
```

```json
{
    "data": [
        {
            "id": "1474478355753705_122103559035587616",
            "created_time": "2026-12-21T08:04:51+0000",
            "permalink_url": "https://www.facebook.com/122103559227587616/posts/122103559035587616"
        }
    ],
    "paging": {
        "cursors": {
            "before": "[DISENSOR]",
            "after": "[DISENSOR]"
        }
    }
}
```

## Uji 22 (baris 447)

```http
GET /{POST_ID}?fields=reactions.summary(true),comments.summary(true),shares
```

```json
{
    "id": "1474478355753705_122103559035587616",
    "comments": {
        "data": [],
        "summary": {
            "order": "chronological",
            "total_count": 0,
            "can_comment": true
        }
    },
    "reactions": {
        "summary": {
            "total_count": 0,
            "viewer_reaction": "NONE"
        },
        "data": []
    }
}
```

## Uji 23 (baris 471)

```http
GET /{POST_ID}/insights?metric=post_media_view
```

```json
{
    "data": [
        {
            "name": "post_media_view",
            "period": "lifetime",
            "values": [
                {
                    "value": 0
                }
            ],
            "title": null,
            "description": "The number of times that your Page's post entered a person's screen. The post can be a status, photo, link, video and more.",
            "id": "1474478355753705_122103559035587616/insights/post_media_view/lifetime"
        }
    ],
    "paging": {
        "previous": "[DISENSOR]",
        "next": "[DISENSOR]"
    }
}
```

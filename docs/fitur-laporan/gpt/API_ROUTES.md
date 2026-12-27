# API Routes • Mixasian Social Media Reporting

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

**Rekan 2 · Meta Graph API v27.0 · Facebook Login · Bukti 22 Desember 2026**

Dokumen ini menjelaskan panggilan keluar ke Meta untuk laporan Facebook dan Instagram. **73 request GET** mencakup beberapa variasi parameter pada path yang sama. ID seperti M18 adalah kode lokal di [koleksi Postman](postman/Mixasian.postman_collection.json). Seluruh request membaca data. Dokumen ini tidak menetapkan route backend aplikasi.

**Mulai dari [koneksi](#grup-1)**, lalu pilih [Facebook Page](#grup-2), [Facebook Post](#grup-3), [Instagram akun](#grup-4), [media](#grup-5), [Story](#grup-6), [rentang laporan](#grup-7) atau [Ads dan Pixel](#grup-8). Lihat juga [penanganan error](#error) dan [daftar seluruh request](#indeks).

## Cara menjalankan

1. Impor [koleksi](postman/Mixasian.postman_collection.json) dan [environment](postman/Mixasian.postman_environment.json) di Postman. Pilih environment tersebut. Ganti `PAGE_ID` contoh dengan aset yang diizinkan. Isi `USER_TOKEN` secara lokal. Kosongkan `PAGE_TOKEN` untuk pengambilan otomatis.
2. Jalankan folder koneksi sesuai urutan A01 → M02 → M03 → M01 → M04. Pastikan M02 memuat Page yang benar dan M01 mengembalikan ID yang sama. M04 diperlukan untuk Instagram. Untuk Facebook saja, lanjutkan setelah M01.
3. Gunakan Collection Runner dalam satu sesi agar variabel sementara tersedia. Saat memakai **Send** terpisah, isi token dan ID terkait di environment lokal. `skipRequest` berarti tidak ada panggilan HTTP. Periksa token, bentuk ID dan hasil langkah sebelumnya.
4. Uji satu sampel dulu dengan M18, M05 dan M10. Untuk laporan bulanan, atur tanggal R01–R07, lalu ulangi untuk bulan pembanding. Jalankan juga M21, M10 dan M16. Iterasi setiap objek yang relevan untuk metrik konten. Koleksi hanya memilih sampel dan tidak mengunduh seluruh riwayat secara otomatis.
5. Cocokkan angka dengan Business Suite untuk akun, zona waktu, cakupan iklan dan tanggal identik. [Pemetaan metrik](02-pemetaan-metrik.md) menjelaskan kartu laporan. Pisahkan data iklan dan Pixel dari laporan organik.

### Kontrak HTTP bersama

- Host dan versi tetap `https://graph.facebook.com/v27.0`. Setiap blok HTTP memakai URL lengkap dengan sintaks variabel Postman. Untuk klien lain, substitusi ID dan lakukan URL encoding pada nilai query satu kali.
- Semua request memakai **GET tanpa body**. Gunakan header berikut. Skrip pra-request memilih `activeToken` dari jenis token di tiap entri. Di luar koleksi ganti variabel ini dengan nilai token yang sesuai.

```http
Authorization: Bearer {{activeToken}}
Accept: application/json
```

- Respons yang diharapkan berupa JSON dengan HTTP 200 dan tanpa `error`. Contoh JSON adalah **ilustrasi minimal** dengan ID fiktif, kecuali bila diberi label pola hasil uji. Field tambahan seperti `title`, `description`, `id` dan `paging` dapat muncul. Angka ilustrasi tidak boleh masuk ke laporan.
- Jangan simpan token, respons M03, URL paging lengkap, atau URL media bertanda tangan dalam log, commit, tangkapan layar atau ekspor bersama. Batasi akses ke akun dan Page yang diizinkan. Ganti token yang pernah tersebar.

### Variabel dan prasyarat

| Variabel         | Tipe           | Sumber dan aturan                                                                                            |
| ---------------- | -------------- | ------------------------------------------------------------------------------------------------------------ |
| `USER_TOKEN`     | string rahasia | Facebook User Access Token untuk koneksi, Instagram, Ads dan Pixel.                                          |
| `PAGE_TOKEN`     | string rahasia | Page Access Token dari M03 atau input lokal untuk Facebook Page dan Post. Token manual diprioritaskan.       |
| `PAGE_ID`        | string digit   | Pilih Page di M02. Dipakai juga untuk pencocokan M03 dan M01.                                                |
| `IG_USER_ID`     | string digit   | M04 → `instagram_business_account.id` dari akun Business atau Creator terhubung.                             |
| `POST_ID`        | string         | M21 → `data[].id` lengkap dalam bentuk `PAGEID_POSTID`.                                                      |
| `MEDIA_ID`       | string digit   | M10 → `data[].id`. Pilih media yang mendukung metrik terkait.                                                |
| `CAROUSEL_ID`    | string digit   | M10 → ID induk dengan `media_type=CAROUSEL_ALBUM`. Runner memakai input manual jika terisi.                  |
| `STORY_ID`       | string digit   | M16 → `data[].id` Story aktif.                                                                               |
| `SINCE`, `UNTIL` | tanggal        | Contoh environment `2026-12-01` dan `2026-12-21`. Wajib untuk R01–R07. Pastikan awal lebih kecil dari akhir. |
| `AD_ACCOUNT_ID`  | string digit   | Ads Manager. Path sudah menambahkan `act_`.                                                                  |
| `PIXEL_ID`       | string digit   | Events Manager. Pastikan pengguna mempunyai akses ke Pixel.                                                  |

Gunakan string untuk semua ID agar angka panjang tetap presisi. A01 memeriksa `pages_show_list`, `pages_read_engagement`, `read_insights`, `instagram_basic` dan `instagram_manage_insights`. Izin per request di bawah adalah konfigurasi awal proyek. Peran bisnis dapat memerlukan izin tambahan. Periksa akses aset, App Review dan Advanced Access saat beralih dari akun uji ke klien. Lihat [rincian izin](01-endpoint-dan-izin.md).

### Arti parameter

| Query            | Tipe    | Penggunaan                                                                                                                                         |
| ---------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `fields`         | string  | Daftar kolom dipisahkan koma. Kurung kurawal tunggal meminta subfield, misalnya `attachments{media_type,type}`. `summary(true)` meminta ringkasan. |
| `metric`         | string  | Nama metrik spesifik objek. Pertahankan ejaan persis seperti di request.                                                                           |
| `period`         | enum    | `day` untuk periode harian, `lifetime` untuk akumulasi sejak publikasi. Jika absen, baca periode yang dikembalikan.                                |
| `metric_type`    | enum    | `total_value` meminta agregat rentang. Baca `total_value.value` atau rincian dimensi.                                                              |
| `breakdown`      | enum    | `is_from_ads` memisahkan sumber tayangan. `follow_type` memisahkan jenis perubahan pengikut.                                                       |
| `since`, `until` | tanggal | Batas interval pada R01–R07. Verifikasi batas waktu dan `end_time` sebelum menggabungkan interval.                                                 |
| `limit`          | integer | Ukuran maksimum halaman yang diminta, 10 pada P01 dan P02.                                                                                         |
| `level`          | enum    | `campaign` per kampanye atau `ad` per iklan.                                                                                                       |
| `date_preset`    | enum    | `last_month` untuk bulan kalender sebelumnya menurut akun iklan. Terpisah dari SINCE dan UNTIL.                                                    |
| `aggregation`    | enum    | `event` untuk mengelompokkan statistik Pixel menurut event.                                                                                        |

Semua parameter yang ditampilkan diperlukan untuk mengulang **varian koleksi** secara persis. Beberapa dapat bersifat opsional di Meta. Untuk membaca satu metrik cari `data[].name` yang cocok, lalu periksa nilai dan periodenya. Simpan waktu ambil dan rentang sumber bersama hasil.

### Pagination dan mutu laporan

- Ikuti [pagination Meta](https://developers.facebook.com/docs/graph-api/results) selagi `paging.next` tersedia, termasuk saat jumlah baris kurang dari `limit`. Gunakan hanya tujuan HTTPS Graph API tepercaya. Cegah loop URL berulang. Jika memakai cursor, teruskan `paging.cursors.after` sebagai `after` untuk edge yang mendukungnya. Jangan membentuk cursor sendiri.
- Gabungkan daftar berdasarkan ID. Untuk deret waktu gunakan kombinasi akun, nama metrik, periode, akhir interval dan dimensi. Jangan menambah angka dua kali ketika hasil diambil ulang.
- Bedakan `0` yang valid, `null` atau field absen, dan `data: []`. Tandai nilai yang belum tersedia sebagai **N/A** dengan alasan. Hitung perubahan persentase hanya jika periode sebelumnya tersedia dan tidak nol.
- Metrik unik memerlukan penghitungan unik untuk seluruh rentang. Jangan jumlahkan jangkauan harian. Untuk Top 3 Organik, pilih publikasi organik dalam periode dengan tautan aktif dan waktu ukur sebanding. Gunakan hanya tayangan organik terverifikasi per konten. Jika kurang dari tiga, tampilkan yang tersedia tanpa mengganti dengan tayangan gabungan. Tandai metrik kumulatif secara eksplisit.
- Ambil Story saat aktif dalam jendela 24 jam dan simpan snapshot. Sebagian metrik dapat terbatas pada sampel kecil. Untuk I01, I03 dan I11, uji dengan akun profesional yang memiliki setidaknya 100 pengikut. Akun uji baru memiliki satu pengikut. [Referensi Insight akun](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/).
- B01–B04 belum menghasilkan baris pada November maupun Desember berjalan. Cek aktivitas Ads Manager, akun dan periode. Jika ada baris, validasi seluruh field yang diminta. Konversi angka berbentuk string secara eksplisit, jaga presisi uang dan cek `account_currency`. Struktur hasil B03/B04 yang terisi belum terverifikasi.
- Hanya F08 dan P07 di koleksi ini yang meminta pemisahan sumber tayangan. Baca `values[].is_from_ads` sebagai string `"0"` untuk organik dan `"1"` untuk iklan. Tes ketiga pada koleksi tersimpan masih mencari struktur lain. Uji ulang memakai pemeriksaan sementara yang dikoreksi.

<a id="error"></a>

## Penanganan error

Contoh kegagalan autentikasi yang disensor dari kasus Page Insights. Baca `error.code` terpisah dari status HTTP.

```json
{
    "error": {
        "message": "(#190) This method must be called with a Page Access Token",
        "type": "OAuthException",
        "code": 190,
        "fbtrace_id": "REDACTED"
    }
}
```

| Gejala                            | Tindakan                                                                                                                                                 |
| --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `#190`                            | Baca pesan dan `error_subcode`. Untuk kasus di atas, jalankan M03 dan M01. Jika token kedaluwarsa, lakukan autentikasi ulang lalu ambil token Page baru. |
| `#100`                            | Cek jenis objek, field, versi dan periode. `reactions` pada M22 memerlukan POST_ID lengkap dari M21. F07 lama dikeluarkan setelah metrik ditolak.        |
| `#10` atau `#200`                 | Periksa izin di A01, tugas di M02, akses aset dan syarat khusus metrik. Hindari mengulang request identik tanpa perubahan.                               |
| HTTP 429, `#4` atau `#17`         | Kurangi frekuensi, antrekan per aset, patuhi jeda yang diberikan dan batasi percobaan ulang.                                                             |
| HTTP 5xx atau `is_transient=true` | Untuk GET, coba ulang dengan jeda bertambah dan variasi acak. Setelah batas tercapai, simpan status gagal beserta waktu dan `fbtrace_id` bila tersedia.  |
| HTTP 200 dengan `{"data":[]}`     | Periksa rentang, ketersediaan objek dan ambang metrik. Untuk daftar, cek halaman berikutnya. Jangan mengubah hasil kosong menjadi nol.                   |
| HTTP 200 dengan field hilang      | Simpan field yang valid. Tandai hanya bagian yang hilang. Contohnya M22 dapat lulus ketika P06 belum lengkap.                                            |

[Rujukan penanganan error Meta](https://developers.facebook.com/docs/graph-api/guides/error-handling/)

<a id="indeks"></a>

## Indeks dan status pengujian

Gabungan [uji utama](postman/hasil-live-2026-12-22.md) dan [uji ulang](postman/uji-ulang-2026-12-22-0543.md) menunjukkan **64 request dengan data yang dibutuhkan dan 9 belum lengkap**. Uji utama mengirim 72 request dan melewati D02. Uji ulang mencakup D02 serta pemeriksaan tambahan. Hasil ini berasal dari dua eksekusi. **Ulangan** pada entri menunjukkan bukti terakhir untuk ID tersebut, termasuk kontrol.

| ID          | Request Postman                                 | Token | Data          |
| ----------- | ----------------------------------------------- | ----- | ------------- |
| [A01](#a01) | Izin pengguna                                   | User  | Ada data      |
| [M02](#m02) | Akses Page                                      | User  | Ada data      |
| [M03](#m03) | Ambil token Page hanya jika kosong              | User  | Ada data      |
| [M01](#m01) | Identitas Page                                  | Page  | Ada data      |
| [M04](#m04) | Akun Instagram terhubung                        | Page  | Ada data      |
| [M17](#m17) | Profil Facebook                                 | Page  | Ada data      |
| [M18](#m18) | page_media_view                                 | Page  | Ada data      |
| [M19](#m19) | page_total_media_view_unique                    | Page  | Ada data      |
| [M20](#m20) | page_post_engagements                           | Page  | Ada data      |
| [F01](#f01) | page_views_total                                | Page  | Ada data      |
| [F02](#f02) | page_daily_follows                              | Page  | Ada data      |
| [F03](#f03) | page_daily_follows_unique                       | Page  | Ada data      |
| [F04](#f04) | page_daily_unfollows_unique                     | Page  | Ada data      |
| [F05](#f05) | page_follows                                    | Page  | Ada data      |
| [F06](#f06) | page_total_actions                              | Page  | Ada data      |
| [F08](#f08) | Views menurut sumber iklan                      | Page  | Ada data      |
| [M21](#m21) | Publikasi Page                                  | Page  | Ada data      |
| [M22](#m22) | Reaksi dan komentar                             | Page  | Ada data      |
| [M23](#m23) | Views post                                      | Page  | Ada data      |
| [P01](#p01) | Format postingan                                | Page  | Ada data      |
| [P02](#p02) | Feed untuk pemeriksaan silang                   | Page  | Ada data      |
| [P03](#p03) | post_total_media_view_unique                    | Page  | Ada data      |
| [P04](#p04) | post_clicks_by_type                             | Page  | Ada data      |
| [P05](#p05) | post_reactions_by_type_total                    | Page  | Ada data      |
| [P06](#p06) | Jumlah share                                    | Page  | Belum lengkap |
| [P07](#p07) | Views menurut sumber iklan                      | Page  | Ada data      |
| [M05](#m05) | Profil Instagram                                | User  | Ada data      |
| [M06](#m06) | views                                           | User  | Ada data      |
| [M07](#m07) | reach                                           | User  | Ada data      |
| [M08](#m08) | total_interactions                              | User  | Ada data      |
| [M09](#m09) | profile_views                                   | User  | Ada data      |
| [I01](#i01) | follows_and_unfollows                           | User  | Belum lengkap |
| [I02](#i02) | Ketukan tombol kontak                           | User  | Ada data      |
| [I03](#i03) | follower_count                                  | User  | Belum lengkap |
| [I04](#i04) | accounts_engaged                                | User  | Ada data      |
| [I05](#i05) | viewers                                         | User  | Ada data      |
| [I06](#i06) | likes                                           | User  | Ada data      |
| [I07](#i07) | comments                                        | User  | Ada data      |
| [I08](#i08) | shares                                          | User  | Ada data      |
| [I09](#i09) | saves                                           | User  | Ada data      |
| [I10](#i10) | Ketukan situs profil                            | User  | Ada data      |
| [I11](#i11) | Total pengikut pada hari terakhir yang tersedia | User  | Belum lengkap |
| [M10](#m10) | Daftar media                                    | User  | Ada data      |
| [M11](#m11) | views                                           | User  | Ada data      |
| [M12](#m12) | reach                                           | User  | Ada data      |
| [M13](#m13) | saved                                           | User  | Ada data      |
| [M14](#m14) | shares                                          | User  | Ada data      |
| [M15](#m15) | total_interactions                              | User  | Ada data      |
| [D01](#d01) | Detail media                                    | User  | Ada data      |
| [D02](#d02) | Anak carousel                                   | User  | Ada data      |
| [D03](#d03) | likes                                           | User  | Ada data      |
| [D04](#d04) | comments                                        | User  | Ada data      |
| [D05](#d05) | reposts                                         | User  | Ada data      |
| [M16](#m16) | Daftar Story                                    | User  | Ada data      |
| [S01](#s01) | views                                           | User  | Ada data      |
| [S02](#s02) | reach                                           | User  | Ada data      |
| [S03](#s03) | replies                                         | User  | Ada data      |
| [S04](#s04) | shares                                          | User  | Ada data      |
| [S05](#s05) | total_interactions                              | User  | Ada data      |
| [S06](#s06) | Navigasi Story                                  | User  | Ada data      |
| [S07](#s07) | Klik tautan Story                               | User  | Ada data      |
| [R01](#r01) | page_media_view rentang                         | Page  | Ada data      |
| [R02](#r02) | page_total_media_view_unique rentang            | Page  | Ada data      |
| [R03](#r03) | page_post_engagements rentang                   | Page  | Ada data      |
| [R04](#r04) | views rentang                                   | User  | Ada data      |
| [R05](#r05) | reach rentang                                   | User  | Ada data      |
| [R06](#r06) | total_interactions rentang                      | User  | Ada data      |
| [R07](#r07) | profile_views rentang                           | User  | Ada data      |
| [B01](#b01) | Performa campaign                               | User  | Belum lengkap |
| [B02](#b02) | Performa ad                                     | User  | Belum lengkap |
| [B03](#b03) | Hasil Instagram ad                              | User  | Belum lengkap |
| [B04](#b04) | Hasil Instagram campaign                        | User  | Belum lengkap |
| [X01](#x01) | Event Pixel per jam                             | User  | Belum lengkap |

<a id="grup-1"></a>

## 01 Koneksi

<a id="a01"></a>

### A01 Izin pengguna

Cek kelima izin inti berstatus granted. Izin aplikasi saja belum membuktikan akses ke setiap aset.

- **Autentikasi** menggunakan User Access Token. Siapkan pengguna yang login, pemeriksaan izin sendiri.
- **Input** memakai token saja. Tanpa query.
- **Data yang dicari** mencakup kelima izin inti pada `data[].permission` dengan `status=granted`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/user/permissions/)

```http
GET https://graph.facebook.com/v27.0/me/permissions
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "permission": "pages_show_list",
            "status": "granted"
        },
        {
            "permission": "pages_read_engagement",
            "status": "granted"
        },
        {
            "permission": "read_insights",
            "status": "granted"
        },
        {
            "permission": "instagram_basic",
            "status": "granted"
        },
        {
            "permission": "instagram_manage_insights",
            "status": "granted"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m02"></a>

### M02 Akses Page

Cari Page yang ID-nya sama dengan PAGE_ID dan cek tugas ANALYZE. Periksa halaman berikutnya jika belum ditemukan.

- **Autentikasi** menggunakan User Access Token. Siapkan pages_show_list.
- **Input** memakai `PAGE_ID`. Query `fields=id,name,tasks`.
- **Data yang dicari** mencakup `data[Page terpilih].id`, `data[Page terpilih].tasks`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/user/accounts/) · [Field 1](https://developers.facebook.com/docs/graph-api/reference/page/)

```http
GET https://graph.facebook.com/v27.0/me/accounts?fields=id,name,tasks
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "10001",
            "name": "Page Contoh",
            "tasks": ["ANALYZE"]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m03"></a>

### M03 Ambil token Page hanya jika kosong

Pilih access_token dari Page yang cocok. Runner menyimpannya sebagai runPageToken sementara dan melewati request ini jika PAGE_TOKEN terisi. Sensor seluruh respons.

- **Autentikasi** menggunakan User Access Token. Siapkan pages_show_list.
- **Input** memakai `PAGE_ID`. Query `fields=id,name,access_token`.
- **Data yang dicari** mencakup `data[Page terpilih].id`, `data[Page terpilih].access_token`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/user/accounts/) · [Field 1](https://developers.facebook.com/documentation/pages-api/getting-started) · [Field 2](https://developers.facebook.com/docs/graph-api/reference/page/)

```http
GET https://graph.facebook.com/v27.0/me/accounts?fields=id,name,access_token
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "10001",
            "name": "Page Contoh",
            "access_token": "REDACTED"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m01"></a>

### M01 Identitas Page

Pastikan id dari /me sama dengan PAGE_ID. Hentikan alur Page jika identitas berbeda.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=id,name`.
- **Data yang dicari** mencakup `id`, `name`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/)

```http
GET https://graph.facebook.com/v27.0/me?fields=id,name
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "10001",
    "name": "Page Contoh"
}
```

[Kembali ke indeks](#indeks)

<a id="m04"></a>

### M04 Akun Instagram terhubung

Gunakan instagram_business_account.id sebagai IG_USER_ID. Jika kosong, cek koneksi Page dengan akun profesional dan hak akses pengguna.

- **Autentikasi** menggunakan Page Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=instagram_business_account`.
- **Data yang dicari** mencakup `instagram_business_account.id`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}?fields=instagram_business_account
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "10001",
    "instagram_business_account": {
        "id": "30001"
    }
}
```

[Kembali ke indeks](#indeks)

<a id="grup-2"></a>

## 02 Facebook Page

<a id="m17"></a>

### M17 Profil Facebook

Catat followers_count dan fan_count terpisah. Simpan waktu pengambilan untuk menghitung pertumbuhan pengikut.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=id,name,followers_count,fan_count`.
- **Data yang dicari** mencakup `id`, `followers_count`, `fan_count`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}?fields=id,name,followers_count,fan_count
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "10001",
    "name": "Page Contoh",
    "followers_count": 120,
    "fan_count": 80
}
```

[Kembali ke indeks](#indeks)

<a id="m18"></a>

### M18 page_media_view

Hitung tayangan media Page per hari, termasuk iklan. Gunakan F08 untuk memisahkan sumber.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_media_view`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_media_view`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_media_view&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_media_view",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m19"></a>

### M19 page_total_media_view_unique

Baca penonton unik per hari. Satu orang bisa muncul di beberapa hari sehingga penjumlahan harian menggandakan orang.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_total_media_view_unique`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_total_media_view_unique`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_total_media_view_unique&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_total_media_view_unique",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m20"></a>

### M20 page_post_engagements

Bandingkan interaksi postingan dengan kartu Content interactions di Business Suite sebelum menyamakan definisinya.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_post_engagements`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_post_engagements`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_post_engagements&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_post_engagements",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f01"></a>

### F01 page_views_total

Baca kunjungan Page per hari. Pisahkan dari tayangan media M18.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_views_total`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_views_total`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_views_total&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_views_total",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f02"></a>

### F02 page_daily_follows

Baca jumlah tindakan mengikuti Page per hari. Cocokkan dengan kartu Follows.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_daily_follows`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_daily_follows`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_daily_follows&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_daily_follows",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f03"></a>

### F03 page_daily_follows_unique

Baca pengikut baru unik per hari. Gunakan satu definisi Follows secara konsisten.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_daily_follows_unique`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_daily_follows_unique`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_daily_follows_unique&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_daily_follows_unique",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f04"></a>

### F04 page_daily_unfollows_unique

Baca jumlah orang unik yang berhenti mengikuti per hari. Simpan terpisah dari F03.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_daily_unfollows_unique`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_daily_unfollows_unique`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_daily_unfollows_unique&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_daily_unfollows_unique",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f05"></a>

### F05 page_follows

Baca posisi jumlah pengikut pada akhir hari. Bandingkan titik awal dan akhir tanpa menjumlahkan posisi harian.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_follows`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_follows`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_follows&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_follows",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f06"></a>

### F06 page_total_actions

Baca total tindakan di Page. Cakupannya lebih luas daripada klik tautan.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_total_actions`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `page_total_actions`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_total_actions&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_total_actions",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="f08"></a>

### F08 Views menurut sumber iklan

Kelompokkan menurut end_time dan is_from_ads. Uji ulang menemukan kedua sumber bernilai 0 pada dua hari.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`. Query `metric=page_media_view`, `period=day`, `breakdown=is_from_ads`.
- **Data yang dicari** mencakup `data[0].name` = `page_media_view`, `data[0].values[].value` dan `data[0].values[].is_from_ads` serta `data[0].values[].end_time`.
- **Ulangan** menghasilkan HTTP 200 dengan 3/3 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_media_view&period=day&breakdown=is_from_ads
```

**Respons 200 · rekonstruksi dari segmen uji ulang**

```json
{
    "data": [
        {
            "name": "page_media_view",
            "period": "day",
            "values": [
                {
                    "end_time": "2026-12-19T08:00:00+0000",
                    "is_from_ads": "0",
                    "value": 0
                },
                {
                    "end_time": "2026-12-19T08:00:00+0000",
                    "is_from_ads": "1",
                    "value": 0
                },
                {
                    "end_time": "2026-12-20T08:00:00+0000",
                    "is_from_ads": "0",
                    "value": 0
                },
                {
                    "end_time": "2026-12-20T08:00:00+0000",
                    "is_from_ads": "1",
                    "value": 0
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="grup-3"></a>

## 03 Facebook Post

<a id="m21"></a>

### M21 Publikasi Page

Ambil publikasi Page dan teruskan id lengkap sebagai POST_ID. Filter created_time ke periode laporan dan simpan permalink_url.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=id,message,created_time,permalink_url`.
- **Data yang dicari** mencakup `data[0].id`, `data[0].created_time`, `data[0].permalink_url`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/published_posts/) · [Field 1](https://developers.facebook.com/docs/graph-api/reference/pagepost/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/published_posts?fields=id,message,created_time,permalink_url
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "10001_20001",
            "created_time": "2026-12-10T08:00:00+0000",
            "permalink_url": "https://example.org/post/20001",
            "message": "Publikasi contoh"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m22"></a>

### M22 Reaksi dan komentar

Baca total_count pada masing-masing summary. Panjang data hanya mewakili halaman yang diambil. Uji shares terpisah di P06.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `POST_ID`. Query `fields=reactions.summary(true),comments.summary(true),shares`.
- **Data yang dicari** mencakup `id`, `comments.summary.total_count`, `reactions.summary.total_count`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/pagepost/) · [Field 1](https://developers.facebook.com/docs/graph-api/reference/post/reactions/) · [Field 2](https://developers.facebook.com/docs/graph-api/reference/object/comments/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}?fields=reactions.summary(true),comments.summary(true),shares
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "10001_20001",
    "reactions": {
        "summary": {
            "total_count": 5
        }
    },
    "comments": {
        "summary": {
            "total_count": 2
        }
    }
}
```

[Kembali ke indeks](#indeks)

<a id="m23"></a>

### M23 Views post

Baca tayangan kumulatif postingan. Catat waktu pengambilan untuk perbandingan antarpost.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `POST_ID`. Query `metric=post_media_view`.
- **Data yang dicari** mencakup `data[0].name` = `post_media_view`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}/insights?metric=post_media_view
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "post_media_view",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p01"></a>

### P01 Format postingan

Gabungkan dengan M21 memakai id. Baca tipe lampiran untuk klasifikasi format. Tangani post teks tanpa lampiran secara terpisah.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=id,attachments{media_type,type}`, `limit=10`.
- **Data yang dicari** mencakup `data[0].id`, `data[0].attachments.data[0].type`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/published_posts/) · [Field 1](https://developers.facebook.com/docs/graph-api/reference/pagepost/) · [Field 2](https://developers.facebook.com/docs/graph-api/reference/story-attachment/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/published_posts?fields=id,attachments{media_type,type}&limit=10
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "10001_20001",
            "attachments": {
                "data": [
                    {
                        "media_type": "photo",
                        "type": "photo"
                    }
                ]
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p02"></a>

### P02 Feed untuk pemeriksaan silang

Periksa silang terhadap M21 berdasarkan id. Untuk konten pengunjung cek pages_read_user_content. Hindari menghitung publikasi yang sama dua kali.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `PAGE_ID`. Query `fields=id,created_time,permalink_url`, `limit=10`.
- **Data yang dicari** mencakup `data[0].id`, `data[0].created_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/page/feed/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/feed?fields=id,created_time,permalink_url&limit=10
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "10001_20001",
            "created_time": "2026-12-10T08:00:00+0000",
            "permalink_url": "https://example.org/post/20001"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p03"></a>

### P03 post_total_media_view_unique

Bandingkan penonton unik sepanjang umur post. Audiens dari post berbeda dapat tumpang tindih.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `POST_ID`. Query `metric=post_total_media_view_unique`, `period=lifetime`.
- **Data yang dicari** mencakup `data[0].name` = `post_total_media_view_unique`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}/insights?metric=post_total_media_view_unique&period=lifetime
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "post_total_media_view_unique",
            "period": "lifetime",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p04"></a>

### P04 post_clicks_by_type

Ambil kategori "link clicks" jika tersedia. Nilainya kumulatif per post dan tidak mewakili total klik Page bulanan.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `POST_ID`. Query `metric=post_clicks_by_type`, `period=lifetime`.
- **Data yang dicari** mencakup `data[0].name` = `post_clicks_by_type`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}/insights?metric=post_clicks_by_type&period=lifetime
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "post_clicks_by_type",
            "period": "lifetime",
            "values": [
                {
                    "value": {
                        "link clicks": 3
                    }
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p05"></a>

### P05 post_reactions_by_type_total

Baca setiap jenis reaksi yang dikembalikan. Hindari menjumlahkannya lagi dengan total M22.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `POST_ID`. Query `metric=post_reactions_by_type_total`, `period=lifetime`.
- **Data yang dicari** mencakup `data[0].name` = `post_reactions_by_type_total`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}/insights?metric=post_reactions_by_type_total&period=lifetime
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "post_reactions_by_type_total",
            "period": "lifetime",
            "values": [
                {
                    "value": {
                        "like": 5
                    }
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="p06"></a>

### P06 Jumlah share

Dua post tidak memuat shares.count. Uji lagi dengan post yang diketahui pernah dibagikan dan cek visibilitasnya.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement.
- **Input** memakai `POST_ID`. Query `fields=id,shares`.
- **Data yang dicari** mencakup `shares.count`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/pagepost/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}?fields=id,shares
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "id": "10001_20001"
}
```

[Kembali ke indeks](#indeks)

<a id="p07"></a>

### P07 Views menurut sumber iklan

Pisahkan tayangan sepanjang umur post. Uji ulang menunjukkan 14 organik dan 0 iklan.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `POST_ID`. Query `metric=post_media_view`, `breakdown=is_from_ads`.
- **Data yang dicari** mencakup `data[0].name` = `post_media_view`, `data[0].values[].value` dan `data[0].values[].is_from_ads`.
- **Ulangan** menghasilkan HTTP 200 dengan 3/3 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{POST_ID}}/insights?metric=post_media_view&breakdown=is_from_ads
```

**Respons 200 · rekonstruksi dari segmen uji ulang**

```json
{
    "data": [
        {
            "name": "post_media_view",
            "values": [
                {
                    "is_from_ads": "0",
                    "value": 14
                },
                {
                    "is_from_ads": "1",
                    "value": 0
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="grup-4"></a>

## 04 Instagram Akun

<a id="m05"></a>

### M05 Profil Instagram

followers_count adalah pengikut akun dan follows_count adalah akun yang diikuti. Selisih dua snapshot followers_count mengukur perubahan bersih.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `IG_USER_ID`. Query `fields=id,username,name,followers_count,follows_count,media_count`.
- **Data yang dicari** mencakup `id`, `username`, `followers_count`, `media_count`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}?fields=id,username,name,followers_count,follows_count,media_count
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "30001",
    "name": "Contoh",
    "username": "contoh",
    "followers_count": 120,
    "follows_count": 25,
    "media_count": 12
}
```

[Kembali ke indeks](#indeks)

<a id="m06"></a>

### M06 views

Baca total tayangan Instagram untuk interval respons. Gunakan R04 untuk rentang tertentu.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=views`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `views`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=views&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "views",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m07"></a>

### M07 reach

Baca jangkauan unik per hari. Gunakan R05 untuk total unik satu rentang.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=reach`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `reach`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=reach&period=day
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "reach",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m08"></a>

### M08 total_interactions

Baca total interaksi akun. Jangan tambahkan lagi komponen I06–I09 ke total.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=total_interactions`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `total_interactions`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=total_interactions&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "total_interactions",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m09"></a>

### M09 profile_views

Baca kunjungan profil. Gunakan R07 untuk memilih rentang laporan.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=profile_views`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `profile_views`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=profile_views&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "profile_views",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i01"></a>

### I01 follows_and_unfollows

Pisahkan mengikuti dan berhenti mengikuti melalui dimensi follow_type. Periksa dimension_keys serta dimension_values sebelum memetakan hasil. Respons kosong pada akun uji. Ulangi dengan akun yang memenuhi ambang 100 pengikut.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=follows_and_unfollows`, `period=day`, `metric_type=total_value`, `breakdown=follow_type`.
- **Data yang dicari** mencakup `data[0].name` = `follows_and_unfollows`, `data[0].total_value.breakdowns[].results[].value`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=follows_and_unfollows&period=day&metric_type=total_value&breakdown=follow_type
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="i02"></a>

### I02 Ketukan tombol kontak

Baca ketukan tautan kontak di profil. Pisahkan dari klik situs I10 dan klik Story S07.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=profile_links_taps`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `profile_links_taps`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=profile_links_taps&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "profile_links_taps",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i03"></a>

### I03 follower_count

Baca pengikut baru harian dalam 30 hari terakhir, kecuali hari ini. Jika riwayat tidak tersedia saat Generate, tampilkan N/A. Respons kosong pada akun uji. Ulangi dengan akun yang memenuhi ambang 100 pengikut.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=follower_count`, `period=day`.
- **Data yang dicari** mencakup `data[0].name` = `follower_count`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=follower_count&period=day
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="i04"></a>

### I04 accounts_engaged

Hitung akun yang berinteraksi. Satu akun bisa melakukan beberapa interaksi.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=accounts_engaged`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `accounts_engaged`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=accounts_engaged&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "accounts_engaged",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i05"></a>

### I05 viewers

Baca jumlah penonton sesuai definisi viewers. Validasi terhadap Business Suite sebelum menggantikan reach.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=viewers`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `viewers`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=viewers&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "viewers",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i06"></a>

### I06 likes

Baca jumlah suka pada tingkat akun.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=likes`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `likes`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=likes&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "likes",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i07"></a>

### I07 comments

Baca jumlah komentar pada tingkat akun.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=comments`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `comments`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=comments&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "comments",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i08"></a>

### I08 shares

Baca jumlah tindakan berbagi pada tingkat akun.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=shares`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `shares`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=shares&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "shares",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i09"></a>

### I09 saves

Baca jumlah simpan pada tingkat akun. Nama metrik media M13 memakai bentuk tunggal.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=saves`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `saves`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=saves&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "saves",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i10"></a>

### I10 Ketukan situs profil

Baca klik situs di profil. Konfirmasi cakupan kartu Link clicks sebelum menggunakan angka ini.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=website_clicks`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `website_clicks`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=website_clicks&period=day&metric_type=total_value
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "website_clicks",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="i11"></a>

### I11 Total pengikut pada hari terakhir yang tersedia

Baca total pengikut hari terakhir yang tersedia. Bandingkan tanggal datanya dengan snapshot M05. Respons kosong pada akun uji. Ulangi dengan akun yang memenuhi ambang 100 pengikut.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`. Query `metric=active_follower_count`, `period=day`, `metric_type=total_value`.
- **Data yang dicari** mencakup `data[0].name` = `active_follower_count`, `data[0].total_value.value`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=active_follower_count&period=day&metric_type=total_value
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="grup-5"></a>

## 05 Instagram Media

<a id="m10"></a>

### M10 Daftar media

Ambil daftar media dan filter timestamp. Simpan permalink untuk laporan. Runner memilih item pertama dan mencari album untuk D02.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `IG_USER_ID`. Query `fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count`.
- **Data yang dicari** mencakup `data[0].id`, `data[0].media_type`, `data[0].permalink`, `data[0].timestamp`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/media) · [Field 1](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/media?fields=id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "40001",
            "media_type": "IMAGE",
            "media_product_type": "FEED",
            "permalink": "https://example.org/media/40001",
            "timestamp": "2026-12-10T08:00:00+0000",
            "like_count": 3,
            "comments_count": 1,
            "caption": "Contoh"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m11"></a>

### M11 views

Baca tayangan per media. Simpan media_product_type untuk memisahkan Reels dan Feed.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=views`.
- **Data yang dicari** mencakup `data[0].name` = `views`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=views
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "views",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m12"></a>

### M12 reach

Baca jangkauan unik media. Jangan jumlahkan untuk menghitung jangkauan akun.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=reach`.
- **Data yang dicari** mencakup `data[0].name` = `reach`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=reach
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "reach",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m13"></a>

### M13 saved

Baca jumlah simpan per media.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=saved`.
- **Data yang dicari** mencakup `data[0].name` = `saved`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=saved
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "saved",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m14"></a>

### M14 shares

Baca jumlah berbagi per media.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=shares`.
- **Data yang dicari** mencakup `data[0].name` = `shares`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=shares
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "shares",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="m15"></a>

### M15 total_interactions

Gunakan total interaksi untuk menjelaskan respons audiens per konten. Top 3 Organik diurutkan berdasarkan tayangan organik terverifikasi.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=total_interactions`.
- **Data yang dicari** mencakup `data[0].name` = `total_interactions`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=total_interactions
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "total_interactions",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="d01"></a>

### D01 Detail media

Ambil detail media untuk kartu konten. thumbnail_url dan media_url dapat absen. Gunakan permalink untuk tautan laporan.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `MEDIA_ID`. Query `fields=id,media_type,media_product_type,thumbnail_url,permalink,timestamp,like_count,comments_count,media_url`.
- **Data yang dicari** mencakup `id`, `media_type`, `permalink`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}?fields=id,media_type,media_product_type,thumbnail_url,permalink,timestamp,like_count,comments_count,media_url
```

**Respons 200 · contoh ilustratif**

```json
{
    "id": "40001",
    "media_type": "IMAGE",
    "media_product_type": "FEED",
    "permalink": "https://example.org/media/40001",
    "timestamp": "2026-12-10T08:00:00+0000",
    "like_count": 3,
    "comments_count": 1,
    "media_url": "https://example.org/media/40001.jpg"
}
```

[Kembali ke indeks](#indeks)

<a id="d02"></a>

### D02 Anak carousel

Gunakan ID induk CAROUSEL_ALBUM. Uji ulang menemukan tiga anak. Foto tunggal pernah menghasilkan daftar kosong.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `CAROUSEL_ID`. Query `fields=id,media_type`.
- **Data yang dicari** mencakup `data[0].id`, `data[0].media_type`.
- **Ulangan** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-media/children) · [Field 1](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media)

```http
GET https://graph.facebook.com/v27.0/{{CAROUSEL_ID}}/children?fields=id,media_type
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "40101",
            "media_type": "IMAGE"
        },
        {
            "id": "40102",
            "media_type": "IMAGE"
        },
        {
            "id": "40103",
            "media_type": "IMAGE"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="d03"></a>

### D03 likes

Bandingkan jumlah suka dengan like_count pada waktu yang sama.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=likes`.
- **Data yang dicari** mencakup `data[0].name` = `likes`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=likes
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "likes",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="d04"></a>

### D04 comments

Bandingkan komentar dengan comments_count pada waktu yang sama.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=comments`.
- **Data yang dicari** mencakup `data[0].name` = `comments`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=comments
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "comments",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="d05"></a>

### D05 reposts

Catat reposts terpisah dari shares M14.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `MEDIA_ID`. Query `metric=reposts`.
- **Data yang dicari** mencakup `data[0].name` = `reposts`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{MEDIA_ID}}/insights?metric=reposts
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "reposts",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="grup-6"></a>

## 06 Instagram Story

<a id="m16"></a>

### M16 Daftar Story

Ambil daftar Story aktif. Jalankan S01–S07 untuk setiap id saat Story masih tersedia.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement.
- **Input** memakai `IG_USER_ID`. Tanpa query.
- **Data yang dicari** mencakup `data[0].id`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/stories)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/stories
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "id": "50001"
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s01"></a>

### S01 views

Baca tayangan Story, termasuk tayangan berulang sesuai definisi Meta.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=views`.
- **Data yang dicari** mencakup `data[0].name` = `views`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=views
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "views",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s02"></a>

### S02 reach

Baca jangkauan unik Story.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=reach`.
- **Data yang dicari** mencakup `data[0].name` = `reach`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=reach
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "reach",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s03"></a>

### S03 replies

Baca jumlah balasan Story.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=replies`.
- **Data yang dicari** mencakup `data[0].name` = `replies`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=replies
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "replies",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s04"></a>

### S04 shares

Baca jumlah Story dibagikan.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=shares`.
- **Data yang dicari** mencakup `data[0].name` = `shares`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=shares
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "shares",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s05"></a>

### S05 total_interactions

Baca total interaksi Story tanpa menghitung komponen dua kali.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=total_interactions`.
- **Data yang dicari** mencakup `data[0].name` = `total_interactions`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=total_interactions
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "total_interactions",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s06"></a>

### S06 Navigasi Story

Baca total tindakan navigasi. Request ini tidak meminta rincian arah navigasi.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=navigation`.
- **Data yang dicari** mencakup `data[0].name` = `navigation`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=navigation
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "navigation",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="s07"></a>

### S07 Klik tautan Story

Baca klik tautan pada Story. Uji pada Story yang memuat tautan.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `STORY_ID`. Query `metric=link_clicks`.
- **Data yang dicari** mencakup `data[0].name` = `link_clicks`, `data[0].values[].value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)

```http
GET https://graph.facebook.com/v27.0/{{STORY_ID}}/insights?metric=link_clicks
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "link_clicks",
            "values": [
                {
                    "value": 8
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="grup-7"></a>

## 07 Periode

<a id="r01"></a>

### R01 page_media_view rentang

Versi M18 dengan batas tanggal. Hitung tayangan media Page per hari, termasuk iklan. Gunakan F08 untuk memisahkan sumber.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`, `SINCE`, `UNTIL`. Query `metric=page_media_view`, `period=day`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `page_media_view`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_media_view&period=day&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_media_view",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r02"></a>

### R02 page_total_media_view_unique rentang

Versi M19 dengan batas tanggal. Baca penonton unik per hari. Satu orang bisa muncul di beberapa hari sehingga penjumlahan harian menggandakan orang.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`, `SINCE`, `UNTIL`. Query `metric=page_total_media_view_unique`, `period=day`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `page_total_media_view_unique`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_total_media_view_unique&period=day&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_total_media_view_unique",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r03"></a>

### R03 page_post_engagements rentang

Versi M20 dengan batas tanggal. Bandingkan interaksi postingan dengan kartu Content interactions di Business Suite sebelum menyamakan definisinya.

- **Autentikasi** menggunakan Page Access Token. Siapkan pages_read_engagement + read_insights.
- **Input** memakai `PAGE_ID`, `SINCE`, `UNTIL`. Query `metric=page_post_engagements`, `period=day`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `page_post_engagements`, `data[0].values[].value` serta `data[0].values[].end_time`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/docs/graph-api/reference/insights/)

```http
GET https://graph.facebook.com/v27.0/{{PAGE_ID}}/insights?metric=page_post_engagements&period=day&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "page_post_engagements",
            "period": "day",
            "values": [
                {
                    "value": 8,
                    "end_time": "2026-12-10T08:00:00+0000"
                }
            ]
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r04"></a>

### R04 views rentang

Ambil total tayangan untuk periode laporan.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`, `SINCE`, `UNTIL`. Query `metric=views`, `period=day`, `metric_type=total_value`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `views`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=views&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "views",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r05"></a>

### R05 reach rentang

Ambil jangkauan unik seluruh interval dalam satu request.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`, `SINCE`, `UNTIL`. Query `metric=reach`, `period=day`, `metric_type=total_value`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `reach`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=reach&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "reach",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r06"></a>

### R06 total_interactions rentang

Ambil interaksi seluruh interval dan bandingkan dengan periode sebelumnya.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`, `SINCE`, `UNTIL`. Query `metric=total_interactions`, `period=day`, `metric_type=total_value`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `total_interactions`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=total_interactions&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "total_interactions",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="r07"></a>

### R07 profile_views rentang

Ambil kunjungan profil pada interval terpilih.

- **Autentikasi** menggunakan User Access Token. Siapkan instagram_basic + pages_read_engagement + instagram_manage_insights.
- **Input** memakai `IG_USER_ID`, `SINCE`, `UNTIL`. Query `metric=profile_views`, `period=day`, `metric_type=total_value`, `since={{SINCE}}`, `until={{UNTIL}}`.
- **Data yang dicari** mencakup `data[0].name` = `profile_views`, `data[0].total_value.value`.
- **Uji utama** menghasilkan HTTP 200 dengan 2/2 tes lulus. Ada data. [Meta](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)

```http
GET https://graph.facebook.com/v27.0/{{IG_USER_ID}}/insights?metric=profile_views&period=day&metric_type=total_value&since={{SINCE}}&until={{UNTIL}}
```

**Respons 200 · contoh ilustratif**

```json
{
    "data": [
        {
            "name": "profile_views",
            "period": "day",
            "total_value": {
                "value": 8
            }
        }
    ]
}
```

[Kembali ke indeks](#indeks)

<a id="grup-8"></a>

## 08 Iklan dan Pixel • opsional

**Top 3 Ads Performance** direncanakan untuk tahap berikutnya. Bagian ini memakai daftar konten iklan milik klien pada periode yang dipilih. Hitung peringkatnya secara terpisah dari Top 3 Organik. Metrik utama dan cara mengurutkan iklan belum diputuskan. Jangan otomatis memakai tayangan, belanja atau jumlah klik sebagai ukuran keberhasilan.

<a id="b01"></a>

### B01 Performa campaign

Bandingkan jangkauan, impresi, CTR dan belanja per kampanye dalam mata uang akun. Uji lanjutan membutuhkan akun dengan penayangan pada bulan sebelumnya.

- **Autentikasi** menggunakan User Access Token. Siapkan ads_read dan akses akun iklan.
- **Input** memakai `AD_ACCOUNT_ID`. Query `level=campaign`, `date_preset=last_month`, `fields=campaign_name,objective,account_currency,reach,impressions,ctr,spend`.
- **Data yang dicari** mencakup `data[].campaign_name`, `data[].objective`, `data[].account_currency`, `data[].reach`, `data[].impressions`, `data[].ctr`, `data[].spend`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/adaccount/insights/)

```http
GET https://graph.facebook.com/v27.0/act_{{AD_ACCOUNT_ID}}/insights?level=campaign&date_preset=last_month&fields=campaign_name,objective,account_currency,reach,impressions,ctr,spend
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="b02"></a>

### B02 Performa ad

Baca performa per iklan. Jangan gabungkan jumlah belanja dengan B01 untuk periode yang sama. Uji lanjutan membutuhkan akun dengan penayangan pada bulan sebelumnya.

- **Autentikasi** menggunakan User Access Token. Siapkan ads_read dan akses akun iklan.
- **Input** memakai `AD_ACCOUNT_ID`. Query `level=ad`, `date_preset=last_month`, `fields=ad_name,campaign_name,objective,account_currency,reach,impressions,ctr,spend`.
- **Data yang dicari** mencakup `data[].ad_name`, `data[].campaign_name`, `data[].objective`, `data[].account_currency`, `data[].reach`, `data[].impressions`, `data[].ctr`, `data[].spend`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/adaccount/insights/)

```http
GET https://graph.facebook.com/v27.0/act_{{AD_ACCOUNT_ID}}/insights?level=ad&date_preset=last_month&fields=ad_name,campaign_name,objective,account_currency,reach,impressions,ctr,spend
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="b03"></a>

### B03 Hasil Instagram ad

Periksa hasil Instagram dan biaya per hasil di tingkat iklan sesuai tujuan dan atribusi. Uji lanjutan membutuhkan akun dengan penayangan pada bulan sebelumnya.

- **Autentikasi** menggunakan User Access Token. Siapkan ads_read dan akses akun iklan.
- **Input** memakai `AD_ACCOUNT_ID`. Query `level=ad`, `date_preset=last_month`, `fields=campaign_name,ad_name,instagram_profile_visits,instagram_profile_follow,results,cost_per_result`.
- **Data yang dicari** mencakup `data[].campaign_name`, `data[].ad_name`, `data[].instagram_profile_visits`, `data[].instagram_profile_follow`, `data[].results`, `data[].cost_per_result`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/adaccount/insights/)

```http
GET https://graph.facebook.com/v27.0/act_{{AD_ACCOUNT_ID}}/insights?level=ad&date_preset=last_month&fields=campaign_name,ad_name,instagram_profile_visits,instagram_profile_follow,results,cost_per_result
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="b04"></a>

### B04 Hasil Instagram campaign

Periksa hasil Instagram dan biaya per hasil untuk tiap kampanye. Hindari merata-ratakan biaya per hasil iklan. Uji lanjutan membutuhkan akun dengan penayangan pada bulan sebelumnya.

- **Autentikasi** menggunakan User Access Token. Siapkan ads_read dan akses akun iklan.
- **Input** memakai `AD_ACCOUNT_ID`. Query `level=campaign`, `date_preset=last_month`, `fields=campaign_name,instagram_profile_visits,instagram_profile_follow,results,cost_per_result`.
- **Data yang dicari** mencakup `data[].campaign_name`, `data[].instagram_profile_visits`, `data[].instagram_profile_follow`, `data[].results`, `data[].cost_per_result`.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/adaccount/insights/)

```http
GET https://graph.facebook.com/v27.0/act_{{AD_ACCOUNT_ID}}/insights?level=campaign&date_preset=last_month&fields=campaign_name,instagram_profile_visits,instagram_profile_follow,results,cost_per_result
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

<a id="x01"></a>

### X01 Event Pixel per jam

Baca kelompok event per jam menurut start_time. Cek Events Manager dan aktivitas tujuh hari terakhir. Tandai cakupan aktual saat Generate.

- **Autentikasi** menggunakan User Access Token. Siapkan ads_management saat uji dan akses Pixel, izin minimum belum diisolasi.
- **Input** memakai `PIXEL_ID`. Query `aggregation=event`.
- **Data yang dicari** mencakup `data[].aggregation` = `event` dan sedikitnya satu `data[].data[]` terisi.
- **Ulangan** menghasilkan HTTP 200 dengan 1/2 tes lulus. Belum lengkap. [Meta](https://developers.facebook.com/docs/graph-api/reference/adspixel/stats/) · [Field 1](https://developers.facebook.com/docs/graph-api/reference/ads-pixel-stats-result/)

```http
GET https://graph.facebook.com/v27.0/{{PIXEL_ID}}/stats?aggregation=event
```

**Respons 200 · pola hasil uji, data belum lengkap**

```json
{
    "data": []
}
```

[Kembali ke indeks](#indeks)

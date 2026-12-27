| Bagian laporan        | Isi                                                                                                                                                                                                                                                                                                                                                                                            |
| :-------------------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Performa akun         | Reach, views, total interaksi, pertumbuhan followers                                                                                                                                                                                                                                                                                                                                           |
| Perbandingan bulanan  | Performa bulan ini dibandingkan bulan sebelumnya                                                                                                                                                                                                                                                                                                                                               |
| Performa konten       | Jumlah publikasi, performa berdasarkan format, 3 konten terbaik per platform                                                                                                                                                                                                                                                                                                                   |
| Insight & rekomendasi | Perubahan utama, contoh konten yang mendukung temuan, rekomendasi tindakan bulan berikutnya Observasi: Reach Instagram meningkat 25% dibandingkan bulan sebelumnya. Analisis: Peningkatan terutama terlihat pada konten video. Bukti: Tiga video dengan reach tertinggi menyumbang sebagian besar jangkauan. Rekomendasi: Pertahankan eksperimen konten video dengan topik serupa bulan depan. |

laporan Facebook dan Instagram harus disajikan secara terpisah. Data yang tidak tersedia harus ditandai, dan angka yang mencampurkan organik serta berbayar harus diberi label total.

**Rekan 1 — Reporting & Requirements**

Fokus analisis

Tugas:

1. Pelajari satu contoh laporan Mixasian.
2. Identifikasi semua metrik yang ditampilkan.
3. Kelompokkan metrik berdasarkan Facebook, Instagram, akun, dan konten.
4. Catat definisi dan tujuan setiap metrik.
5. Identifikasi bentuk insight yang dapat dihasilkan dari metrik tersebut.

**Output:**

- Daftar metrik yang dibutuhkan.
- Katalog metrik beserta definisinya.
- Daftar insight atau pertanyaan analisis yang perlu dijawab laporan.

**Rekan 2 — Meta API & Technical Feasibility**

Fokus teknis

Tugas:

1. Pelajari dokumentasi resmi Meta Graph API dan Instagram API.
2. Identifikasi endpoint yang mungkin digunakan untuk mengambil metrik.
3. Catat kebutuhan akun Facebook Page dan Instagram Professional.
4. Pelajari permissions, access token, dan kebutuhan App Review.
5. Cek akses akun uji Mixasian dan mulai pengujian jika akses tersedia.

**Output:**

- Daftar endpoint dan permissions yang dibutuhkan.
- Pemetaan metrik terhadap kemungkinan endpoint.
- Catatan kendala dan batasan API.
- Status awal pengujian API.

**Dikerjakan bersama — Mapping & Validation**

Setelah masing-masing selesai mengerjakan bagian awal:

- Cocokkan metrik pada contoh laporan dengan kemampuan API.
- Tandai mana yang sudah berhasil ditarik dan mana yang belum diuji.
- Diskusikan definisi metrik yang ambigu.
- Tentukan metrik inti untuk dicocokkan dengan Meta Business Suite.

**Sheet 1 — Metric Inventory**

| Platform  | Kategori |        Metrik        |           Definisi / tujuan           | Prioritas |
| :-------: | :------: | :------------------: | :-----------------------------------: | :-------: |
| Facebook  | Account  |        Reach         |      Jumlah akun yang dijangkau       |   High    |
|           | Account  |        Views         | Jumlah penayangan sesuai definisi API |   High    |
| Instagram | Account  |   Kunjungan Profil   |      Jumlah akun yang dijangkau       |   High    |
| Instagram | Account  |   Follower Growth    |      Perubahan jumlah followers       |   High    |
| Instagram | Content  | Likes / Interactions |         Interaksi pada konten         |   High    |

Ini contoh awal, bukan daftar final. Tambahkan seluruh metrik yang ditemukan di laporan contoh.

**Sheet 2 — API Feasibility**

|     Metrik      | Platform  |  Endpoint   | Permission  |   Status    | Catatan |
| :-------------: | :-------: | :---------: | :---------: | :---------: | :-----: |
|      Reach      | Instagram | Perlu dicek | Perlu dicek | Belum diuji |         |
|      Views      | Facebook  | Perlu dicek | Perlu dicek | Belum diuji |         |
| Follower Growth | Instagram | Perlu dicek | Perlu dicek | Belum diuji |         |

**Sheet 3 — Insight Mapping**

|         Metrik / Data         |            Pertanyaan analisis            |    Insight yang diharapkan    |
| :---------------------------: | :---------------------------------------: | :---------------------------: |
| Reach bulan ini vs sebelumnya |        Apakah jangkauan meningkat?        |     Tren perubahan reach      |
|  Performa berdasarkan format  |       Format mana yang paling baik?       |  Format konten yang efektif   |
|         Top 3 konten          | Konten apa yang memperoleh hasil terbaik? | Pola konten berkinerja tinggi |
|        Follower Growth        |         Apakah audiens bertambah?         |   Tren pertumbuhan audiens    |

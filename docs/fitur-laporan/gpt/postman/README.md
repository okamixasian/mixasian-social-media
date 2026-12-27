# Postman · Pengujian Rekan 2

## Impor dan jalankan

1. Ekstrak [ZIP](Mixasian-Postman.zip). Pilih **Import** di Postman dan pilih [koleksi v2.1](Mixasian.postman_collection.json) serta [environment](Mixasian.postman_environment.json). Jika koleksi lama masih ada, gunakan salinan terpisah agar F07 dari versi lama tidak tercampur.
2. Aktifkan **Mixasian v27.0 lokal**. Isi USER_TOKEN dan, jika sudah tersedia, PAGE_TOKEN sebagai nilai lokal tanpa awalan Bearer. Jangan bagikan environment berisi kredensial, log M03 atau tautan paging.
3. Periksa PAGE_ID. Nilai awal milik Page uji Oka Mixasian. A01 memeriksa izin dan M02 mencari Page. M03 hanya berjalan bila PAGE_TOKEN kosong dan mengisi token sementara dalam run. M01 harus menunjukkan Page yang sama. M04 mengambil ID Instagram tertaut.
4. Jalankan **Run collection** sesuai urutan dengan satu iterasi. Folder 01–07 memakai akun organik. Beberapa metrik bisa mencakup iklan. Folder 08 opsional. Jangan mengaktifkan penyimpanan respons sensitif atau membagikan hasil run mentah.
5. Untuk menguji ID tertentu, isi ID terkait lalu jalankan request secara individual. Dalam run penuh, M21, M10 dan M16 memilih hasil pertama pada halaman pertama. Koleksi tidak menelusuri seluruh pagination dan tidak menghitung laporan sebulan otomatis.

## Variabel

| Variabel              | Isi dan perilaku                                                                                                                                              |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| USER_TOKEN            | User Access Token Facebook Login untuk A01, M02, M03, akun dan media IG serta folder 08.                                                                      |
| PAGE_TOKEN            | Token untuk Page yang dipilih. Jika hanya memiliki token ini, jalankan bagian Facebook.                                                                       |
| PAGE_ID, IG_USER_ID   | Angka sebagai teks. ID Instagram dapat diisi M04 selama run.                                                                                                  |
| POST_ID               | ID lengkap dari M21, berbentuk IDPage_IDPost.                                                                                                                 |
| MEDIA_ID, CAROUSEL_ID | M10 memilih media pertama dan mencari album pertama jika CAROUSEL_ID kosong. Untuk D02 pakai ID induk album.                                                  |
| STORY_ID              | M16 memilih Story aktif. Jika tidak ada, S01–S07 dilewati.                                                                                                    |
| SINCE, UNTIL          | Tanggal YYYY-MM-DD untuk R01–R07. Nilai contoh 1–21 Desember 2026 adalah rentang parsial. Ganti dengan periode yang tersedia dan periksa batas waktu respons. |
| AD_ACCOUNT_ID         | Angka saja. B01–B04 menambahkan awalan act_ dan memakai last_month menurut akun iklan, terpisah dari SINCE dan UNTIL.                                         |
| PIXEL_ID              | ID Pixel untuk X01. Menggunakan interval bawaan Meta dan agregasi event per jam.                                                                              |

## Membaca hasil

- Token atau ID yang diperlukan kosong, format ID salah, atau SINCE tidak mendahului UNTIL pada folder periode akan membuat request terkait dilewati. Request yang dilewati belum teruji.
- Tes pertama memeriksa HTTP 200 tanpa error Meta. Tes berikutnya memeriksa isi. Nilai 0 sah. Array kosong, rincian kosong dan kolom wajib yang hilang perlu ditinjau. F08/P07 memeriksa ada tidaknya rincian, lalu pemeriksa harus membaca label segmen.
- Jika Page tidak cocok di M01, hentikan pengujian dan periksa token. Jangan salin ID lintas klien. Jika M02 tidak menemukan Page di halaman pertama, periksa pagination sebelum mengubah izin.
- [Katalog](../01-endpoint-dan-izin.md) menjelaskan izin dan sumber. [Status uji](../04-status-dan-uji-lanjutan.md) membedakan simulasi dari hasil Meta. [JSON awal](hasil-live.json) berisi arsip versi sebelumnya.

# PRD versi 2 · Mixasian Social Media Reporting

**Tahap awal · Pembuatan dan unduhan laporan**

## Alur Reports

Gunakan [panduan layar dan template](DESIGN.md#navigasi-reports) dan [spesifikasi aktif](../../specs/001-generate-reports/spec.md). Admin berperan sebagai Superadmin. Team menjadi Strategist untuk klien tugasnya. Menu Reports mengikuti klien aktif di sidebar. Saat klien berubah, tutup pratinjau, hapus filter dan periksa ulang akses. Modul penjadwalan konten tetap berjalan terpisah. Penjadwalan laporan dan email di luar tahap ini.

1. Cari klien, rentang atau versi dalam cakupan akses. Filter Report Period dan Report Status. Bedakan Processing, Needs Review, Ready to Download dan No Report Yet. Status PDF siap tetap memerlukan pratinjau pengguna. Satu View Report per kelompok klien dan rentang membuka detail dengan daftar versi ringkas.
2. Buka modal Generate Report. Gunakan waktu terbit aktual dalam zona klien untuk kedua periode, termasuk tanggal akhir. Ambil seluruh halaman publikasi yang terbaca dari akun terhubung, termasuk unggahan langsung, pihak ketiga dan sebelum koneksi. Riwayat Mixasian boleh kosong. Abaikan draf, jadwal dan tanggal unggah lokal.
3. Tinjau Overview, Account Performance, Content Performance, Recommendations dan Report Preview. Kondisi Data berada di detail. Bandingkan periode lalu di kiri dan pilihan di kanan. Pada periode berjalan tampilkan pembanding penuh, perubahan N/A dan tanpa klaim tren. Beri label Sementara, waktu ukur dan zona pada tiap halaman kedua format.
4. Perbaiki draf, termasuk secara manual saat AI gagal. Atur [template](DESIGN.md#template-laporan). Generate New Report menyimpan versi dari bukti beku tanpa mengambil Meta atau meminta AI. Jika belum ada versi, nonaktifkan kedua unduhan. Jika isi sama, arahkan ke versi yang sudah ada.
5. Buka PDF lengkap dari versi terpilih sebelum Download PDF atau Download DOCX. PDF privat sama dengan pratinjau. DOCX dapat disunting dan dibuat saat diminta dari isi yang sama. Perubahan eksternal tidak mengubah versi. Kegagalan DOCX tidak membatalkan PDF.
6. Report Version History menampilkan pelaku, waktu, asal, perubahan dan hasil unduhan per format. Versi lama dapat dibuka dan diunduh setelah pratinjau baru. Hanya versi terkini dapat direvisi. Hapus tiap versi setelah 12 bulan atau lebih awal atas permintaan sah. Pertahankan bukti yang masih digunakan versi lain.

## Alur singkat

Pilih klien → Reports → Generate Report → periksa draf dan template → Generate New Report → pratinjau lengkap → unduh PDF atau DOCX.

Aturan tahap awal ini menggantikan bagian penarikan berkala, persetujuan PIC dan pengiriman email pada rencana lama. [Brief magang](Brief_Magang_Mixasian_Social_Media_Reporting.docx.md) tetap menjadi acuan isi laporan. Tidak ada integrasi WhatsApp pada tahap ini.

## 1. Ringkasan proyek

Strategist perlu menyiapkan laporan Facebook dan Instagram untuk klien tertentu, termasuk saat klien meminta rentang yang berbeda dari bulan kalender. Sebelum membagikan PDF, pengguna perlu melihat susunan halaman dan memperbaiki narasi tanpa mengubah angka sumber.

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

## 2. Tujuan proyek

1. Pisahkan akses antar klien sejak pencarian sampai unduhan.
2. Ambil data hanya ketika pengguna meminta laporan untuk rentang tertentu.
3. Sajikan angka, contoh konten dan tiga rekomendasi yang bisa diperiksa.
4. Pastikan isi PDF sama dengan pratinjau terakhir, termasuk revisi manual.

## 3. Pengguna dan pembagian peran

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

| Kegiatan                                                          | Superadmin              | Strategist                         |
| ----------------------------------------------------------------- | ----------------------- | ---------------------------------- |
| Kelola akun, status, peran dan penugasan                          | Semua                   | Tidak                              |
| Tambah, ubah atau nonaktifkan klien dan atur koneksi Meta         | Semua                   | Tidak                              |
| Cari klien dan lihat kondisi data                                 | Semua                   | Hanya klien yang ditugaskan        |
| Pilih periode, Generate, pratinjau, edit, unduh dan lihat riwayat | Semua klien             | Hanya klien yang ditugaskan        |
| Kirim PDF atau DOCX lewat WhatsApp                                | Manual di luar aplikasi | Manual untuk klien yang ditugaskan |

Admin biasa berarti Strategist. Superadmin tidak memerlukan penugasan. Satu Strategist dapat menangani beberapa klien. Tanpa penugasan, tampilkan “Belum ada klien yang ditugaskan. Hubungi Superadmin.” Jangan tampilkan nama atau jumlah klien lain.

### Superadmin

Saat Strategist baru bergabung, Superadmin membuat akunnya dan memilih klien yang boleh ditangani. Ketika tanggung jawab berpindah, ia mencabut akses lama tanpa menghapus laporan klien. Ia juga dapat membuat laporan untuk klien mana pun.

### Strategist

Saat klien meminta laporan 5–12 November, Strategist memilih klien tersebut, menentukan tanggal dan menekan Generate Report. Ia membandingkan angka dengan narasi, memperbaiki satu saran bila perlu, melihat hasilnya di web lalu mengunduh PDF untuk dibagikan lewat WhatsApp.

## 4. Manajemen akun, klien dan koneksi Meta

Superadmin membuka **Pengguna**, menambah akun, memilih peran dan menetapkan klien. Sebelum menyimpan, tampilkan daftar klien yang akan ditambahkan dan dicabut. Catat pelaku, waktu dan perubahan. Menonaktifkan akun menghentikan akses tanpa menghapus laporan.

Di **Klien**, Superadmin mengisi nama dan zona waktu, mengatur akses Meta melalui **Connect Meta** dan menetapkan Page serta Instagram Professional yang terkait. Otorisasi hanya menyiapkan akses. Tunda pembacaan data akun, pengecekan pasangan dan pengambilan metrik sampai Generate. Jangan memakai akun lain sebagai pengganti jika verifikasi gagal.

Jika Superadmin mengganti pasangan akun, pertahankan identitas sumber pada versi lama. Jangan membandingkan angka antar akun. Saat berpindah klien, tutup pratinjau sebelumnya dan kosongkan pilihan tanggal.

## 5. Pemilihan periode dan pengambilan data

Tanggal mulai dan akhir dihitung penuh menurut zona waktu klien. Contoh 5–12 November mencakup delapan hari, mulai 5 November pukul 00.00 hingga sebelum 13 November pukul 00.00. Sesuaikan batas setiap permintaan dengan aturan endpoint dan saring hasil ke rentang ini.

Wajib isi kedua tanggal. Izinkan satu hari dan rentang lintas bulan atau tahun. Tampilkan zona waktu, tanggal dan nama klien di dekat tombol. Jika periode belum selesai, tandai data sementara dan jangan menyajikan hari mendatang sebagai nol. Jika sumber membatasi rentang, jelaskan bagian yang tidak terjangkau. Jangan memotong tanggal diam-diam.

Usulan pembanding untuk rentang khusus adalah rentang sebelumnya dengan jumlah hari yang sama. Untuk satu bulan kalender penuh, gunakan bulan kalender sebelumnya. Tampilkan kedua rentang sebelum Generate. Ambil pembanding dalam proses yang sama. Bila definisi, akun atau cakupan berbeda, tampilkan N/A beserta alasan tanpa menyimpulkan tren.

Contoh untuk 5–12 November, pembandingnya 28 Oktober–4 November. Untuk 1–30 November, pembandingnya 1–31 Oktober. Bedakan aktivitas selama rentang dari angka kumulatif konten yang terbit pada rentang itu. Cantumkan waktu pengukuran.

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

1. Periksa sesi, akses, status klien dan rentang sebelum menghubungi Meta. Simpan identitas peminta, klien, zona waktu, akun dan periode untuk proses ini.
2. Tampilkan progres. Jika pengguna menekan tombol dua kali, tampilkan proses yang sama. Pengguna dapat meninggalkan halaman dan kembali tanpa memulai permintaan baru.
3. Periksa izin dan kecocokan akun. Ambil metrik dan publikasi Facebook serta Instagram secara terpisah. Baca semua halaman, tangani batas interval dan hilangkan duplikasi berdasarkan akun dan ID sumber.
4. Simpan hasil per sumber beserta waktu, cakupan dan kesalahan. Jika proses berhenti, tampilkan alasan. Pengambilan baru memerlukan tindakan **Generate ulang**.
5. Setelah data utama lengkap, hitung metrik dan susun Top 3 Organik per platform. Minta AI menyusun ringkasan dan tiga rekomendasi. Simpan hasil sebagai versi yang bisa dilihat di web.

Jangan memuat gambar langsung dari Meta saat pratinjau. Gunakan materi yang disimpan saat Generate jika tersedia dan diizinkan. Jika tidak, tampilkan deskripsi dan tautan asli. Pengguna membuka tautan tersebut atas pilihannya sendiri.

## 6. Kondisi Data dan validasi

| Kondisi per platform                                                                                         | Keputusan                          | Informasi untuk tim                                                                 |
| ------------------------------------------------------------------------------------------------------------ | ---------------------------------- | ----------------------------------------------------------------------------------- |
| Koneksi tidak valid, akun gagal, daftar publikasi gagal, interval wajib berlubang atau halaman belum selesai | Tahan unduhan PDF                  | Aset, periode, langkah gagal, langkah perbaikan                                     |
| Empat metrik akun periode pilihan seluruhnya tidak tersedia                                                  | Tahan meski daftar konten berhasil | Tunjukkan alasan tiap metrik dan tindakan pemulihan                                 |
| Pengambilan selesai, setidaknya satu metrik akun sah dan metrik lain terbatas secara terdokumentasi          | Boleh lanjut dengan N/A            | Tampilkan alasan spesifik. Nilai 0 valid memenuhi syarat.                           |
| Tidak ada publikasi setelah seluruh halaman dan periode dikonfirmasi                                         | Boleh lanjut dengan nol publikasi  | Kosongkan peringkat dan jangan membuat bukti konten fiktif                          |
| Tidak ada pembanding historis meski pengambilan periode pilihan tuntas                                       | Boleh lanjut tanpa klaim perubahan | Tampilkan tanggal awal tersedianya data dan penyebab                                |
| Ketidaklengkapan belum dapat dijelaskan                                                                      | Tahan bila menyangkut sumber utama | Periksa izin, batas interval dan halaman tersisa sebelum mengklasifikasikan batasan |

Untuk setiap kombinasi platform dan metrik, pengguna yang berwenang mencatat aset, tanggal, zona, cakupan, definisi, waktu ambil, nilai mentah, tampilan Meta Business Suite, selisih, bukti tersensor, status dan pemeriksa. Gunakan angka lengkap. Jika hanya ada angka singkat seperti 34,7K, catat keterbatasan pembulatan. Status yang tersedia adalah cocok, selisih dijelaskan, belum sebanding atau tidak tersedia. Selisih yang belum diketahui sebabnya harus diselidiki sebelum angka dipakai sebagai padanan. Gunakan [lembar validasi](gpt/05-metrik-dan-validasi.xlsx) sebagai acuan.

Karena pengambilan hanya dilakukan saat Generate, Story lama dan jumlah pengikut di batas periode mungkin tidak tersedia. Jangan mengganti riwayat dengan jumlah pengikut saat ini. Tampilkan N/A beserta alasannya. Untuk reach, jangan jumlahkan pengguna unik dari potongan tanggal yang berbeda.

## 7. Pembuatan laporan dan riwayat versi

Setiap laporan mengacu pada satu klien, tanggal mulai dan akhir serta zona waktu. Setiap hasil Generate atau revisi yang tersimpan memiliki nomor versi sendiri. Simpan sumber data dan waktu ukur bersama versi itu.

| Status        | Apa yang bisa dilakukan pengguna                                 |
| ------------- | ---------------------------------------------------------------- |
| Diproses      | Lihat progres atau kembali ke daftar tanpa mengulang Generate.   |
| Tertahan      | Buka Kondisi Data, periksa penyebab dan ulangi tahap yang gagal. |
| Siap ditinjau | Buka pratinjau di web sebelum mengunduh.                         |
| Sedang diedit | Batalkan perubahan atau simpan revisi.                           |
| Siap diunduh  | Unduh PDF atau DOCX dari versi yang sudah dibuka.                |

Riwayat menampilkan klien, periode, versi, pembuat, waktu, status proses dan hasil unduhan sesuai hak akses. Unduhan tidak membuktikan pengiriman lewat WhatsApp.

## 8. Pratinjau, edit manual dan unduhan PDF atau DOCX

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

1. Buka **Pratinjau** di web. Tampilkan halaman PDF sesuai urutan, nama klien, rentang, zona waktu, nomor versi dan status kelengkapan. Jika tampilannya sudah sesuai, pengguna dapat langsung mengunduh.
2. Pilih **Edit laporan** untuk mengubah ringkasan setiap platform dan tiga rekomendasi. Tampilkan sumber di samping teks. Angka dari Meta, perhitungan, tautan, tanggal, peringkat dan cakupan terkunci.
3. **Batal** mengembalikan teks semula. **Generate New Report** memeriksa klaim dan jumlah rekomendasi. Tunjukkan kesalahan pada bagian terkait. Jika valid, simpan versi baru beserta penyunting, waktu dan versi asal.
4. Tampilkan kembali pratinjau hasil revisi. Bila orang lain menyimpan lebih dulu, jangan timpa pekerjaannya. Minta pengguna membuka versi terbaru.
5. **Download PDF** atau **Download DOCX** memberikan berkas dari versi yang sedang ditinjau. Saat pembuatan gagal, tampilkan **Coba lagi** tanpa mengambil ulang data. Jangan mengganti berkas dengan versi lama.

Contoh nama berkas untuk periode khusus adalah `Mixasian_NamaKlien_2026-11-05_2026-11-12_v2.pdf`. Riwayat menyimpan versi sebelumnya untuk penelusuran dan unduhan ulang setelah pratinjau. Jika ingin memperbarui data, gunakan **Generate ulang** secara terpisah dari edit teks.

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

Gunakan urutan [template laporan](DESIGN.md#template-laporan). Daftar berikut merinci isi minimum.

| Bagian              | Isi minimum                                                                                                         |
| ------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Sampul              | Identitas Mixasian, nama klien, dua akun, tanggal mulai dan akhir, periode pembanding, versi dan tanggal pembuatan. |
| Ringkasan           | Temuan utama, label Total dan keterbatasan penting yang memengaruhi interpretasi.                                   |
| Facebook            | Empat metrik, perbandingan, distribusi format, Top 3 Organik dengan tautan dan alasan bila kurang dari tiga hasil.  |
| Instagram           | Empat metrik, perbandingan, format dan Top 3 Organik Instagram. Pisahkan rincian Story jika tersedia.               |
| Tindakan berikutnya | Tiga rekomendasi, bukti pendukung dan ukuran keberhasilan.                                                          |
| Catatan metode      | Sumber, zona waktu, waktu pengukuran, definisi, arti N/A, cakupan dan penjelasan peringkat.                         |

- Gunakan aset merek resmi yang diberikan Mixasian, tipografi terbaca dan nomor halaman. Angka tidak boleh tertutup grafik. Ulangi judul tabel bila pindah halaman. Uji nama klien panjang, caption panjang dan tautan dengan karakter khusus.
- Tautan konten harus dapat diklik. Jika gambar tidak tersedia, gunakan judul atau deskripsi dan tautan sah. Jangan mengandalkan alamat gambar sementara sebagai tautan konten.

## 9. Tampilan dan isi laporan

### 9.1 Halaman aplikasi

| Halaman           | Isi dan tindakan                                                                                                              |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Masuk dan Beranda | Sesi pengguna, daftar klien sesuai akses, laporan terakhir, status proses. Sediakan tampilan sedang memuat, kosong dan gagal. |
| Pengguna          | Khusus Superadmin. Form akun, pilihan peran, status dan daftar centang klien. Konfirmasi pencabutan akses.                    |
| Klien             | Nama, zona waktu dan status koneksi. Hanya Superadmin melihat kontrol pengelolaan dan Connect Meta.                           |
| Buat laporan      | Klien, tanggal mulai dan akhir, pembanding, zona waktu dan Generate Report. Jelaskan alasan tombol nonaktif.                  |
| Kondisi Data      | Hasil Generate terakhir per platform, waktu ambil, rentang, metrik N/A, penyebab dan langkah perbaikan.                       |
| Pratinjau         | Halaman laporan, navigasi halaman, nomor versi, Edit laporan dan Unduh PDF atau DOCX.                                         |
| Edit laporan      | Ringkasan, tiga rekomendasi, bukti, Batal, Generate New Report dan peringatan perubahan belum disimpan.                       |
| Riwayat laporan   | Filter klien dan periode, status, versi, waktu, penyunting, hasil unduhan dan tautan pratinjau.                               |

### 9.2 Metrik akun

Satu baris per metrik untuk setiap platform. Kolom tampilan terdiri atas nama, nilai periode pilihan, nilai pembanding, perubahan, cakupan dan catatan. Kode berikut menunjuk kandidat dalam katalog pengujian, bukan bukti kesetaraan otomatis.

| Metrik               | Definisi produk                                            | Facebook                                                                                   | Instagram                                            | Batas penggunaan                                                                                                              |
| -------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Reach                | Akun unik yang dijangkau dalam interval                    | M19/R02 mengukur penonton unik harian, padanan reach untuk rentang tersebut belum terbukti | R05 agregat interval                                 | Dilarang menjumlahkan audiens unik harian. Jika padanan tidak tersedia, tampilkan N/A dan beri nama tersendiri untuk viewers. |
| Views                | Jumlah penayangan sesuai definisi platform, dapat berulang | R01, periksa pemisahan sumber F08                                                          | R04                                                  | Pastikan seluruh interval terliput. Labeli Total jika bercampur iklan.                                                        |
| Total interaksi      | Tindakan interaksi sesuai definisi sumber                  | R03, cek cakupan engagement                                                                | R06                                                  | Jangan menambah lagi komponen suka, komentar, simpan dan bagikan pada total yang sudah memuatnya.                             |
| Pertumbuhan pengikut | Posisi akhir dikurangi posisi awal                         | M17 dan riwayat F05 bila sesuai                                                            | Riwayat M05, data tambahan I01/I03/I11 bila tersedia | Gunakan titik batas yang sebanding. Follows baru atau jumlah akun yang diikuti tidak sama dengan pertumbuhan bersih.          |

**Cakupan** ditulis Organik jika terbukti, Total jika mencampur organik dan berbayar, atau Belum terverifikasi jika sumber belum jelas. Nilai tanpa kepastian cakupan tidak boleh disebut organik. Pisahkan kunjungan, klik situs, tombol kontak dan klik Story. Jangan menyatukan klik tersebut sebagai satu angka Link clicks tanpa bukti cakupan.

### 9.3 Contoh perhitungan untuk pengujian

Angka berikut fiktif. Hitung menggunakan presisi sumber lalu bulatkan persentase tampilan ke satu angka desimal. Bila nilai seri berbeda definisi, aset atau cakupan, tampilkan kedua nilai yang sah dan tandai perubahan N/A.

| Kasus                           | Input                                                  | Keluaran yang diharapkan                                                     |
| ------------------------------- | ------------------------------------------------------ | ---------------------------------------------------------------------------- |
| Kenaikan                        | Sebelumnya 80, kini 100                                | (100 − 80) ÷ 80 × 100 = +25,0%                                               |
| Penurunan                       | Sebelumnya 200, kini 150                               | −25,0%                                                                       |
| Stabil                          | 120 lalu 120                                           | 0,0%                                                                         |
| Nol sah                         | 100 lalu 0                                             | −100,0%                                                                      |
| Pembagi nol                     | 0 lalu 50 atau 0 lalu 0                                | Nilai tetap terlihat, persentase N/A dengan alasan pembagi nol               |
| Riwayat kosong                  | Periode sebelumnya tidak tersedia, kini 90             | N/A dan 90, perubahan N/A                                                    |
| Pertumbuhan bersih              | Pengikut awal 1.200, akhir 1.170                       | −30 pengikut. Laju dalam periode −2,5% terhadap posisi awal.                 |
| Perbandingan pertumbuhan bersih | Pertumbuhan periode sebelumnya −10, kini +5            | Perbaikan 15 pengikut, persentase antarperiode N/A karena pembanding negatif |
| Format                          | Tiga Reels dengan 120, 0 dan satu nilai tidak tersedia | Tiga publikasi, dua nilai terukur, rata-rata 60, cakupan 2/3                 |

Tampilkan laju pertumbuhan dalam periode terpisah dari perubahan antarperiode. Menghitung dua pertumbuhan bersih berturut-turut memerlukan tiga titik batas pengikut. Jangan membandingkan periode berjalan dengan periode penuh tanpa menandai perbedaan durasi.

### 9.4 Publikasi, format dan peringkat

1. Ambil publikasi Page dari M21 dan media Instagram dari M10. P01 dan D01 membantu mengenali format. Hilangkan duplikat menurut platform, aset dan ID. Filter tanggal terbit dalam periode pilihan.
2. Kelompokkan foto, video, Reel, carousel/album, teks/tautan dan lainnya sesuai bukti. Kategori harus saling lepas. Sajikan Story dari M16 dan arsipnya sebagai bagian tersendiri agar jumlah Feed tidak bertambah karena Story.
3. Tampilkan jumlah per format, jumlah yang terukur, total tayangan terukur dan rata-rata per konten yang memiliki nilai sebanding. Bila penyebut nol, tampilkan N/A. Jumlah kategori harus sama dengan jumlah publikasi untuk populasi yang dijelaskan.
4. Pisahkan Facebook dan Instagram. Saring publikasi organik dalam rentang terpilih yang memiliki tautan aktif dan tayangan organik terverifikasi. Periksa sumber tayangan per konten, misalnya melalui P07 untuk Facebook. Jika hanya tersedia angka gabungan, keluarkan konten itu dari peringkat.
5. Gunakan judul **Top 3 Organik**. Tampilkan hanya konten yang lolos pemeriksaan. Jika tidak ada, tulis “Belum ada konten dengan tayangan organik yang dapat diverifikasi untuk periode ini.” Nilai Total tetap boleh muncul pada ringkasan metrik dengan label yang jelas.
6. Urutkan berdasarkan tayangan organik terbanyak. Jika sama, dahulukan tanggal terbit paling awal, lalu ID terkecil menurut urutan teks. Ambil maksimal tiga. Tampilkan format, tanggal terbit, cuplikan, tautan, tayangan organik dan waktu ukur. Nol yang terkonfirmasi tetap sah. Jelaskan hasil yang kurang dari tiga. Peringkat kosong saja tidak menghalangi unduhan.
7. Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

### Top 3 Ads Performance

Top 3 Ads per platform memakai publikasi periode pilihan dengan tautan aktif dan tayangan berbayar yang terverifikasi untuk periode dan waktu ukur sebanding. Urutkan menurun, lalu waktu terbit paling awal dan ID terkecil sebagai teks. Tandai alasan jika kurang dari tiga. Tanpa bukti, tampilkan N/A dan lanjutkan laporan. Larang substitusi Total atau organik.

Uji izin Ads ditolak serta iklan dengan tayangan lebih tinggi daripada semua konten organik. Urutan organik harus tetap sama.

### 9.5 Ringkasan dan rekomendasi AI

**Masukan yang diizinkan** berupa angka tervalidasi, status ketersediaan, periode, label cakupan, format dan cuplikan publikasi relevan dari satu klien. Jangan menyertakan token, alamat email, data klien lain atau daftar individu yang bereaksi. Perlakukan teks konten sebagai bahan analisis. Instruksi di caption tidak boleh mengubah aturan laporan atau tindakan sistem.

| Bagian           | Aturan lulus                                                                                                                                                                                         |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Ringkasan        | Jelaskan temuan utama tiap platform. Sebutkan arah, nilai dan periode jika dapat dihitung. Jika pembanding kosong, jelaskan kondisi terkini tanpa menyatakan tren.                                   |
| Bukti            | Tautkan klaim ke angka sumber. AI hanya boleh menyebut pemenang sesuai bukti dan kategori peringkat. Jika peringkat kosong, jelaskan keterbatasannya. Hindari kesimpulan sebab-akibat dari korelasi. |
| Tiga rekomendasi | Tepat tiga tindakan berbeda untuk periode berikutnya dalam satu laporan. Masing-masing menyebut platform, observasi, bukti, tindakan dan ukuran keberhasilan.                                        |
| Data terbatas    | Boleh menyarankan perbaikan pengukuran berdasarkan celah nyata. Jangan menyebut format unggulan jika bukti kurang. Jika tiga saran yang didukung tidak dapat dibuat, tahan versi final.              |
| Validasi         | Periksa jumlah rekomendasi, kecocokan angka, keberadaan publikasi dan ruang lingkup klien. Jika gagal, simpan draf dan sediakan buat ulang. Jangan mengganti versi yang pernah diunduh.              |

**Contoh fiktif satu rekomendasi.** “Dua dari tiga Reels Instagram memiliki data tayangan, rata-ratanya 60. Bulan depan periksa pencatatan setiap Reel setelah terbit. Ukur keberhasilan dari proporsi Reel dengan data lengkap, dengan sasaran 3 dari 3 jika tiga Reel diterbitkan.” Sasaran merupakan usulan tindakan, bukan prediksi performa.

## 10. API dan integrasi

Aplikasi menggunakan Graph API untuk Facebook Page, postingan dan insight, serta Instagram API melalui Facebook Login untuk akun profesional, media dan Story. Kode lokal seperti M21 dan R05 mengacu pada [katalog permintaan Meta](gpt/API_ROUTES.md).

Panduan teknis wajib mengikuti [daftar izin dan kebutuhan App Review](gpt/01-endpoint-dan-izin.md). Saat Generate, periksa izin inti A01, akses Page M02, identitas M01 dan relasi M04. Sebelum menambahkan klien eksternal, tim mencatat status izin per kebutuhan, akses yang disetujui, persyaratan peninjauan aplikasi dan verifikasi bisnis yang berlaku, bukti alur bagi peninjau, serta penanggung jawab penyambungan ulang. Keberhasilan pada akun internal belum membuktikan izin untuk klien.

Gabungan dua pengujian 22 Desember menghasilkan data yang dicari pada **64 dari 73 variasi request**. P06 tidak memuat jumlah bagikan, I01/I03/I11 kosong, B01–B04 dan X01 belum mempunyai baris. D02 berhasil diuji ulang pada album. F08/P07 memerlukan pembacaan dimensi yang dikoreksi sementara. Hasil ini belum membuktikan kesetaraan dengan Meta Business Suite atau kelayakan semua akun klien. Penyelesaian lima request iklan dan Pixel tidak menghambat MVP organik.

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

Layanan AI menerima data terpilih untuk satu klien setelah pemeriksaan sumber selesai. Pengguna dapat memperbaiki narasi tanpa mengulangi pengambilan.

## 11. Alur kerja utama

1. Superadmin membuat akun Strategist dan menugaskan Klien A.
2. Strategist masuk, memilih Klien A dan rentang tanggal. Saat ini data laporan belum diminta.
3. Strategist menekan **Generate Report**. Aplikasi memeriksa akses, meminta data dan menyusun draf.
4. Strategist meninjau draf, mengatur template, memilih **Generate New Report** lalu membuka pratinjau v1. Jika teks sudah sesuai, ia langsung mengunduhnya. Jika ada koreksi, ia menyimpan revisi dan membuka pratinjau v2.
5. Strategist memeriksa nama klien dan tanggal pada berkas, lalu memilih percakapan WhatsApp yang benar dan mengirim lampiran secara manual.

## 12. Kriteria keberhasilan

### Target uji

- **SC-01** Dua pengguna dapat memilih klien dan periode, membuat laporan, meninjau dan mengunduh PDF tanpa bantuan pengembang. Target waktu interaksi masing-masing 10 menit di luar waktu tunggu layanan.
- **SC-02** Delapan kombinasi platform dan metrik memiliki catatan pembanding atau alasan keterbatasan.
- **SC-03** Dua rentang uji menghasilkan pratinjau dan PDF yang sama, termasuk hasil revisi dan tiga rekomendasi dengan bukti.
- **SC-04** Log pengujian menunjukkan nol permintaan data laporan ke Meta di luar Generate dan satu proses aktif saat terjadi klik ganda.
- **SC-05** Semua uji akses lintas klien, akses setelah pencabutan dan unduhan sebelum pratinjau ditolak.

### Skenario penerimaan

Gunakan akun uji dengan hak berbeda. Periksa log permintaan Meta dan riwayat versi. Untuk WhatsApp cukup periksa berkas yang diunduh, tanpa mengirim data kepada klien nyata.

| ID  | Langkah uji                                                                                                                             | Hasil yang diharapkan                                                                                                                                                                                                        | FR            |
| --- | --------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| U01 | Superadmin membuat Strategist dan menugaskan Klien A dan B                                                                              | Daftar memuat A dan B. Superadmin dapat membuka semua klien dan pengaturan.                                                                                                                                                  | 001, 003      |
| U02 | Strategist tanpa penugasan masuk dan mencoba menambah akun                                                                              | Tampilkan keadaan kosong tanpa nama dan jumlah klien lain. Tolak perubahan akun dan penugasan.                                                                                                                               | 001, 003, 017 |
| U03 | Strategist A mencari Klien C lalu mengganti ID pada URL, API, status, pratinjau dan PDF                                                 | Tolak akses tanpa mengungkap identitas atau data C.                                                                                                                                                                          | 001, 017      |
| U04 | Superadmin mencabut penugasan saat pratinjau terbuka atau menonaktifkan pengguna                                                        | Permintaan berikutnya ditolak, termasuk simpan dan unduh. Tutup tampilan lama saat akses ditolak.                                                                                                                            | 003, 017      |
| U05 | Pilih tanggal kosong, tidak sah, seluruhnya di masa depan atau akhir sebelum awal                                                       | Jelaskan kesalahan dan jangan hubungi Meta.                                                                                                                                                                                  | 011           |
| U06 | Pilih satu hari, rentang lintas tahun dan rentang 5–12 November                                                                         | Tanggal awal dan akhir masuk. Tengah malam setelah tanggal akhir dikecualikan.                                                                                                                                               | 006, 011      |
| U07 | Masuk, buka klien, ganti tanggal, tunggu dan buka riwayat                                                                               | Tidak ada permintaan data laporan ke Meta.                                                                                                                                                                                   | 004           |
| U08 | Tekan Generate dua kali sebelum selesai                                                                                                 | Hanya satu proses aktif. Cek izin dan akun, baca semua halaman masing-masing sumber tanpa duplikasi.                                                                                                                         | 002, 004, 014 |
| U09 | Izin hilang, akun tertukar atau Page tidak tertaut                                                                                      | Hentikan proses, jelaskan masalah tanpa token. Superadmin memperbaiki akses sebelum Generate ulang.                                                                                                                          | 002, 003, 013 |
| U10 | Halaman kedua gagal atau semua metrik satu akun kosong                                                                                  | Tahan unduhan kedua platform. Jangan tampilkan laporan lama sebagai hasil baru.                                                                                                                                              | 013           |
| U11 | Nilai nol, metrik terbatas, daftar publikasi kosong yang lengkap                                                                        | Bedakan 0 dan N/A, jelaskan batasnya dan jangan buat peringkat fiktif.                                                                                                                                                       | 005, 013      |
| U12 | Uji pembanding positif, nol dan data riwayat kosong                                                                                     | 80 ke 100 menghasilkan +25%. Pembagi nol atau data tidak sebanding menghasilkan N/A.                                                                                                                                         | 006           |
| U13 | Hitung satu album dengan tiga item dan dua hasil berulang                                                                               | Hitung album sekali. Tampilkan ukuran sampel untuk setiap rata-rata.                                                                                                                                                         | 007           |
| U14 | Uji 0, 1, 2, 3 dan 4 konten organik yang memenuhi syarat per platform. Tambahkan iklan dan tayangan gabungan yang lebih tinggi          | Tampilkan semua kandidat hingga tiga konten. Jika ada empat, ambil tiga dengan tayangan organik tertinggi. Jelaskan jika kurang dari tiga. Jika tidak ada kandidat, laporan tetap bisa diunduh selama syarat lain terpenuhi. | 008           |
| U15 | Periksa delapan kombinasi metrik dan platform dengan Business Suite                                                                     | Catat definisi, tanggal, selisih atau alasan tidak tersedianya data.                                                                                                                                                         | 005, 016      |
| U16 | AI memberi angka keliru, mengikuti instruksi caption atau memberi dua saran                                                             | Tahan kedua format. Perbaiki draf sampai semua klaim didukung dan ada tepat tiga saran.                                                                                                                                      | 009, 018      |
| U17 | Coba unduh langsung setelah Generate sebelum melihat hasil                                                                              | Server menolak. Simpan versi melalui Generate New Report dan buka seluruh pratinjau sebelum mengunduh.                                                                                                                       | 010, 012      |
| U18 | Buka pratinjau valid tanpa perubahan                                                                                                    | Unduhan tersedia tanpa memaksa pengguna mengedit atau meminta persetujuan pihak lain.                                                                                                                                        | 012, 019      |
| U19 | Ubah ringkasan, coba ubah angka, lalu batalkan                                                                                          | Angka tetap terkunci. Batal mempertahankan versi dan teks sebelumnya.                                                                                                                                                        | 018           |
| U20 | v2 tersimpan saat v1 masih terbuka                                                                                                      | Tolak revisi dan bukti usang. Buka ulang v1 lewat riwayat sesuai U32.                                                                                                                                                        | 012, 018, 025 |
| U21 | Pratinjau, edit, simpan dan unduh ulang                                                                                                 | Tidak ada panggilan data Meta baru. Edit dan ekspor tidak memanggil AI.                                                                                                                                                      | 004, 018, 019 |
| U22 | Pembuatan PDF gagal lalu dicoba kembali                                                                                                 | Simpan revisi, tampilkan penyebab dan gunakan versi yang sama saat mencoba lagi.                                                                                                                                             | 019           |
| U23 | Bandingkan semua halaman web dan PDF untuk dua rentang                                                                                  | Nama klien, tanggal, angka, tautan, label, peringkat dan teks hasil edit sama.                                                                                                                                               | 010, 019      |
| U24 | Generate ulang untuk periode yang selesai                                                                                               | Ambil data baru hanya setelah tindakan tersebut. Siapkan draf baru. Simpan versi hanya lewat Generate New Report.                                                                                                            | 004, 014, 015 |
| U25 | Ganti klien atau periode saat proses berjalan                                                                                           | Hasil lama tetap terikat ke pemilik dan rentang semula. Jangan tampilkan di konteks baru.                                                                                                                                    | 011, 017      |
| U26 | Unduh PDF atau DOCX dan buka WhatsApp di luar aplikasi                                                                                  | Pengguna memilih percakapan dan melampirkan PDF sendiri. Sistem hanya mencatat unduhan, tanpa status terkirim.                                                                                                               | 015, 019      |
| U27 | Cari v2, filter periode dan status, lalu ganti klien atau cabut penugasan.                                                              | Satu baris tindakan per rentang. Filter dan hasil hanya memuat klien berhak. Kosongkan konteks lama.                                                                                                                         | 020           |
| U28 | Pindah lima tab, aktifkan perbandingan pada periode berjalan dan lihat sumber gagal.                                                    | Versi tetap, pembanding penuh di kiri, perubahan N/A, alasan dan pemulihan terlihat tanpa menu tambahan.                                                                                                                     | 021           |
| U29 | Uji 0–4 kandidat iklan termasuk duplikat, seri, Total dan izin terbatas.                                                                | Ambil maksimal tiga ID unik per platform dari bukti berbayar saja. Peringkat organik tetap independen dan kekosongan Ads tidak memblokir ekspor.                                                                             | 022           |
| U30 | Ubah urutan dengan seret dan keyboard, sembunyikan bagian opsional, coba hapus metode, Reset dan Apply.                                 | Cegah penghilangan isi wajib. Batal memulihkan susunan. Kedua format mengikuti susunan tersimpan, versi lama tetap.                                                                                                          | 023           |
| U31 | Buka draf tanpa versi, tekan Generate New Report dua kali, kirim ulang tanpa perubahan lalu ubah template.                              | Awalnya unduhan mati. Hanya v1 dibuat sampai perubahan sah disimpan menjadi v2. Tidak ada panggilan penyedia saat simpan.                                                                                                    | 024           |
| U32 | Pilih v1 dari riwayat setelah v2 terbit. Coba bukti v2, lalu pratinjau lengkap v1 dan unduh dua format sebelum dan setelah kedaluwarsa. | Tolak bukti silang dan akses kedaluwarsa. Kedua berkas v1 valid tanpa regenerasi. Catat versi dan format, tolak revisi v1.                                                                                                   | 025           |

## 13. Asumsi, batasan dan risiko

Usulan untuk diuji bersama tim meliputi periode pembanding, perlakuan hari yang belum selesai, batas ukuran PDF dan waktu penyimpanan data. Tanggal dan angka pada contoh uji hanya untuk memeriksa perhitungan. Jangan menganggap data historis tersedia sebelum memeriksa respons sumber.

**Hak akses.** Periksa akun aktif, peran dan akses klien di server untuk setiap permintaan, termasuk pencarian, detail, status, revisi, pratinjau dan file. Tolak akses langsung lintas klien. Jangan tampilkan kredensial. Jangan mengandalkan menu tersembunyi. Lindungi berkas dari tautan publik. Jika akses dicabut saat proses berjalan, hentikan akses ke hasil dan periksa kembali sebelum menyimpan revisi atau memberikan file. Berkas yang sudah diunduh berada di luar kendali aplikasi.

**Privasi.** Simpan referensi akses secara privat. Jangan memasukkan token, respons otorisasi, alamat pribadi atau data klien lain ke PDF, AI, URL unduhan maupun log. Catat perubahan akun, penugasan, Generate, revisi dan unduhan tanpa menyimpan rahasia.

Semua layar harus mendukung navigasi papan ketik, fokus terlihat, label teks untuk ikon penting, alasan kesalahan di dekat kolom dan tabel angka pendamping grafik. Gunakan tanda +/− dan kata naik/turun/stabil. Jangan mengandalkan warna. Format angka Indonesia, tanggal lengkap dan zona waktu terlihat. Saat proses lama berlangsung, pengguna bisa meninggalkan layar dan kembali melihat statusnya.

**Keandalan.** Pisahkan proses tiap klien. Simpan waktu dan status per tahap. Saat Meta membatasi permintaan, batasi percobaan dalam proses aktif sesuai arahan layanan. Jika izin dicabut, hentikan proses. Kegagalan AI atau PDF dapat dipulihkan dari data yang sudah tersimpan.

**Kinerja.** Usulan uji awal menggunakan sepuluh klien. Targetkan sedikitnya 19 dari 20 pembukaan laporan yang sudah siap dalam tiga detik. Ukur waktu menunggu Meta dan AI secara terpisah.

## 14. Ringkasan batasan API

| Batasan                                       | Dampak pada PRD                                                        | Tindakan                                                                                                    |
| --------------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Hak akses berbeda per aset                    | Page atau Instagram dapat hilang dari pilihan.                         | Periksa izin dan hubungan aset. Pertahankan konfigurasi sebelumnya bila verifikasi baru gagal.              |
| Akses dicabut                                 | Pengambilan tidak dapat diselesaikan.                                  | Tahan unduhan dan minta Superadmin menghubungkan ulang akun.                                                |
| Respons sukses tanpa nilai                    | Mengubah hasil kosong menjadi nol akan mengubah tren.                  | Periksa kelengkapan, simpan alasan dan terapkan aturan pada bagian 6.                                       |
| Halaman lanjutan terputus                     | Jumlah publikasi dan peringkat dapat keliru.                           | Tandai parsial dan lanjutkan pemulihan tanpa duplikasi.                                                     |
| Penonton unik harian Facebook                 | Penjumlahan harian dapat menghitung orang yang sama berulang kali.     | Pisahkan viewers dari reach. Gunakan N/A jika agregat untuk rentang tersebut yang sebanding belum tersedia. |
| Views campuran                                | Kesimpulan kinerja organik dapat menyesatkan.                          | Beri label Total di ringkasan. Keluarkan angka gabungan dari Top 3 Organik.                                 |
| Field jumlah bagikan tidak muncul pada P06    | Nilai bagikan belum dapat dipastikan.                                  | Tampilkan N/A dan periksa postingan lain yang memiliki bukti dibagikan.                                     |
| I01, I03 dan I11 kosong pada sampel Instagram | Arus pengikut belum terbukti untuk akun uji.                           | Gunakan titik batas yang tersedia saat Generate dan uji dengan akun yang memenuhi persyaratan metrik.       |
| Riwayat Story tidak lengkap                   | Satu pengambilan tidak mewakili sebulan.                               | Catat cakupan arsip dan pisahkan dari publikasi Feed.                                                       |
| Metrik kumulatif per konten                   | Nilai saat pengukuran bisa mencakup aktivitas sesudah periode laporan. | Cantumkan basis waktu dan tanggal ukur.                                                                     |
| Metrik berubah atau ditolak                   | Seri antarperiode mungkin terputus.                                    | Catat revisi definisi dan hentikan perbandingan yang tidak sebanding.                                       |
| Pembatasan permintaan sementara               | Sinkronisasi dapat terlambat.                                          | Ikuti jeda sumber, batasi percobaan dan tampilkan status terakhir.                                          |

## 15. Keputusan tahap awal

- **FR-001** Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.
- **FR-002** Superadmin mengatur satu pasangan Facebook Page dan Instagram Professional untuk setiap klien. Hubungkan akses melalui Connect Meta. Cek kecocokan identitas dan izin sebelum membaca metrik saat Generate. Jangan menampilkan token.
- **FR-003** Superadmin dapat membuat dan mengubah akun, memilih peran, menonaktifkan akun, menambah atau mencabut penugasan klien. Sediakan petunjuk koneksi dan pemulihan akses.
- **FR-004** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Simpan akun, rentang, waktu, status, data dan alasan kegagalan per sumber.
- **FR-005** Pisahkan Facebook dan Instagram. Tampilkan reach, views, interaksi dan pertumbuhan pengikut dengan label Organik, Total atau cakupan belum diketahui serta alasan untuk N/A.
- **FR-006** Tampilkan periode pembanding secara eksplisit. Untuk nilai yang sebanding dengan pembanding positif, hitung (nilai saat ini − pembanding) ÷ pembanding × 100%. Pertumbuhan pengikut bersih adalah jumlah akhir dikurangi jumlah awal.
- **FR-007** Hitung publikasi unik, jumlah dan rata-rata tayangan terukur tiap format. Tampilkan jumlah sampel yang mendasari rata-rata.
- **FR-008** Untuk **Top 3 Organik**, pilih maksimal tiga publikasi organik per platform dalam periode laporan. Wajib ada tautan aktif dan jumlah tayangan organik yang terverifikasi dengan waktu ukur sebanding. Keluarkan iklan, tayangan gabungan dan data yang belum jelas sumbernya. Urutkan dari tayangan organik terbanyak, lalu tanggal terbit paling awal dan ID terkecil menurut urutan teks. Tampilkan format, tautan, nilai dan waktu ukur. Jika hanya ada 0–2 hasil, jelaskan alasannya tanpa mengisi posisi kosong dengan Views Total.
- **FR-009** AI merangkum hasil dan perubahan yang dapat dibuktikan, menyertakan contoh tersedia dan menghasilkan tepat tiga rekomendasi untuk periode berikutnya. Setiap rekomendasi memuat bukti, tindakan dan ukuran keberhasilan.
- **FR-010** Pratinjau, PDF dan DOCX berbranding Mixasian wajib berbagi versi, periode, angka, label, tautan dan narasi. Koreksi tersimpan menghasilkan versi baru.
- **FR-011** Wajib pilih klien, tanggal mulai dan tanggal akhir. Sertakan kedua tanggal dalam zona waktu klien. Tolak tanggal kosong, tidak valid atau terbalik sebelum memanggil Meta. Jika seluruh rentang masih di masa depan, minta pengguna memilih periode yang sudah dimulai.
- **FR-012** Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.
- **FR-013** Tahan unduhan jika akun atau daftar publikasi salah satu platform gagal atau belum lengkap, atau seluruh empat metrik akunnya kosong. Jelaskan penyebabnya. Metrik individual yang terbatas boleh N/A dengan alasan. Nol yang terkonfirmasi tetap nol.
- **FR-014** Klik ganda untuk klien dan periode yang sama saat Generate masih berjalan membuka proses aktif. Setelah selesai, Generate ulang yang berhasil menyiapkan draf tanpa menimpa versi yang pernah diunduh.
- **FR-015** Riwayat menampilkan klien, periode, versi, pembuat, waktu, status proses dan hasil unduhan sesuai hak akses. Unduhan tidak membuktikan pengiriman lewat WhatsApp.
- **FR-016** Tim wajib mendokumentasikan hasil perbandingan metrik inti terhadap Meta Business Suite untuk aset, periode, zona waktu dan cakupan sama, serta alasan setiap selisih.
- **FR-017** Periksa akun aktif, peran dan akses klien di server untuk setiap permintaan, termasuk pencarian, detail, status, revisi, pratinjau dan file. Tolak akses langsung lintas klien. Jangan tampilkan kredensial.
- **FR-018** Superadmin dan Strategist yang berhak dapat menyunting ringkasan dan tiga rekomendasi. Kunci angka, periode, peringkat, label dan tautan sumber. Batal membuang perubahan. Generate New Report memeriksa bukti lalu mencatat versi asal, penyunting dan waktu. Tolak jika versi asal sudah berubah.
- **FR-019** Unduh PDF atau DOCX dari pratinjau yang berhasil ditampilkan. Gunakan versi dan isi yang sama tanpa mengambil data Meta atau memanggil AI. Jika pembuatan PDF gagal, pertahankan revisi dan tawarkan coba lagi dari data yang sama.
- **FR-020** Reports mengikuti klien aktif. Sediakan pencarian klien, periode atau versi dan filter periode serta status. Kelompokkan per klien dan rentang, satu View Report per kelompok, daftar versi dan waktu pembuatan. Generate Report membuka modal tanggal.
- **FR-021** Pertahankan klien, periode dan pilihan versi antar-tab Overview, Account Performance, Content Performance, Recommendations dan Report Preview. Tampilkan Kondisi Data di detail. Compare Previous Period menampilkan periode lalu di kiri dan pilihan di kanan sesuai FR-006.
- **FR-022** Top 3 Ads per platform memakai publikasi periode pilihan dengan tautan aktif dan tayangan berbayar yang terverifikasi untuk periode dan waktu ukur sebanding. Gunakan urutan FR-008 pada tayangan berbayar. Tandai alasan jika kurang dari tiga. Tanpa bukti, tampilkan N/A dan lanjutkan laporan. Larang substitusi Total atau organik.
- **FR-023** Report Template Design mendukung seret, tombol naik/turun, visibilitas bagian opsional, Reset dan Apply. Kunci sampul di awal, isi minimum dan bukti. Simpan urutan serta visibilitas per versi untuk PDF dan DOCX.
- **FR-024** Generate Report menghasilkan draf. Generate New Report menyimpan draf valid atau revisi secara atomik tanpa Meta atau AI. Cegah duplikasi isi identik dan simpan riwayat. Saat belum ada versi, nonaktifkan kedua unduhan dan jelaskan langkah berikutnya.
- **FR-025** Pengguna boleh membuka versi lama yang belum kedaluwarsa lewat Report Version History dan mengunduh kedua format setelah pratinjau lengkap versi pilihan. Versi lama hanya bisa dibaca dan diunduh. Konfirmasi sebelum perubahan versi aktif tidak berlaku lagi.

## 16. Sumber dokumentasi Meta

Rujukan resmi di bawah berasal dari [inventaris endpoint dan izin](gpt/01-endpoint-dan-izin.md). Tim perlu memastikan versi, izin dan definisi metrik yang berlaku saat implementasi.

- [Graph API](https://developers.facebook.com/docs/graph-api/reference/)
- [Izin pengguna](https://developers.facebook.com/docs/graph-api/reference/user/permissions/)
- [Daftar Page](https://developers.facebook.com/docs/graph-api/reference/user/accounts/)
- [Koneksi Page](https://developers.facebook.com/documentation/pages-api/getting-started)
- [App Review](https://developers.facebook.com/docs/resp-plat-initiatives/app-review/introduction)
- [Insights Facebook](https://developers.facebook.com/docs/graph-api/reference/insights/)
- [Publikasi Page](https://developers.facebook.com/docs/graph-api/reference/page/published_posts/)
- [Detail postingan](https://developers.facebook.com/docs/graph-api/reference/pagepost/)
- [Instagram Platform](https://developers.facebook.com/documentation/instagram-platform/reference/)
- [Insight akun Instagram](https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights/)
- [Daftar media](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/media)
- [Insight media](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights)
- [Story](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/stories)

### Dokumen proyek

| Sumber                                                                                                                                                                                                | Cara menggunakan                                                                                                |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| [Brief magang](Brief_Magang_Mixasian_Social_Media_Reporting.docx.md)                                                                                                                                  | Acuan isi dan contoh laporan. Ikuti perubahan alur tahap awal di PRD ini.                                       |
| [Alur hari pertama](alur-development-task-day-1.md)                                                                                                                                                   | Pembagian tugas, inventaris metrik, kelayakan sumber dan pertanyaan analisis.                                   |
| [Contoh L’Graine](REPORT-L%27GRAINE-NOV-2026.pdf) dan [contoh Story](STORY-LGRAINE-NOVEMBER-2026-revisi-1.pdf)                                                                                        | Acuan hierarki informasi, contoh konten dan gaya penyajian. Kartu 28 hari tidak otomatis setara bulan kalender. |
| [Daftar klien](screenshot-sistem/0-image.png), [persetujuan Meta](screenshot-sistem/1-image.png), [pemilihan aset](screenshot-sistem/2-image.png) dan [akun terhubung](screenshot-sistem/3-image.png) | Acuan untuk tampilan dan pola interaksi.                                                                        |
| [Katalog request](gpt/API_ROUTES.md), [pemetaan](gpt/02-pemetaan-metrik.md), [uji awal](gpt/postman/hasil-live-2026-12-22.md) dan [uji ulang](gpt/postman/uji-ulang-2026-12-22-0543.md)               | Bukti kelayakan akun uji. Gunakan hasil terbaru per ID. Cocokkan kembali untuk akun klien.                      |
| [Spesifikasi](../../specs/001-generate-reports/spec.md)                                                                                                                                               | Prinsip, kebutuhan FR dan hasil penerimaan SC.                                                                  |

[PRD](PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md) · [Alur aplikasi](FLOWCHART.md) · [ERD](ERD.md) · [Use case](USE_CASE_DIAGRAM.md)

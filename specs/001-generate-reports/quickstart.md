# Panduan validasi laporan

[Plan](plan.md) · [Web](contracts/web.md) · [Integrasi](contracts/integrations.md) · [Data](data-model.md)

**Status saat perencanaan.** Perintah pemeriksaan proyek sudah tersedia. Perintah
reports, rute dan tes Reports di bawah adalah target setelah implementasi.
Dokumen ini tidak memberi izin untuk migrasi, penghapusan data atau panggilan eksternal.

## Persiapan

1. Ikuti [panduan instalasi proyek](../../docs/PANDUAN-INSTALASI-MIXASIAN.md).
   Gunakan PHP 8.5, Composer, Node dan pnpm sesuai proyek. Pastikan dom, mbstring,
   gd, pdo_sqlite, direktori privat yang dapat ditulis dan font Unicode lokal tersedia.
   Paket PDF dan DOCX harus sudah disetujui serta masuk lockfile sebelum digunakan.
2. Periksa versi dan perintah dari akar proyek. Jika paket belum dipasang, ikuti
   prosedur persetujuan dependensi proyek. Jangan mengganti versi untuk menjalankan demo.
   Periksa ekstensi ZIP dan XML untuk DOCX. Uji lokal dengan mock response tidak
   memerlukan tunnel. Untuk OAuth pilot yang diizinkan, ikuti [panduan tunnel](../../README.md)
   melalui `rtk composer tunnel` atau `rtk pnpm run tunnel-ngrok` di lingkungan terpisah.

```powershell
rtk proxy php --version
rtk composer show --direct
rtk proxy pnpm list --depth 0
rtk proxy php artisan list --no-interaction
rtk proxy php artisan route:list --path=reports --no-interaction
rtk proxy php artisan route:list --name=clients.reports --no-interaction
```

3. Untuk uji otomatis gunakan proses PowerShell terpisah tanpa cache konfigurasi,
   SQLite sementara dan mock provider. Jangan gunakan kredensial nyata. Pastikan
   pengujian memblokir permintaan luar yang tidak didaftarkan. RefreshDatabase
   dapat membangun ulang tabel. Dapatkan persetujuan untuk database uji yang dituju
   sebelum menjalankannya. Hentikan jika konfigurasi tidak terisolasi.

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
rtk proxy php artisan config:show database.default --no-interaction
rtk proxy php artisan config:show database.connections.sqlite.database --no-interaction
```

Hasil harus sqlite dan :memory:. Jangan tampilkan seluruh konfigurasi database.
Setelah verifikasi, jalankan pengujian terarah berikut di sesi yang sama.

```powershell
rtk proxy php artisan test --compact tests/Unit/Reports
rtk proxy php artisan test --compact tests/Feature/Reports
rtk proxy php artisan test --compact tests/Feature/TeamAssignmentTest.php tests/Feature/DevelopmentWorkspaceAccessTest.php
rtk proxy php artisan test --compact tests/Feature/ClientMetaConnectionTest.php tests/Feature/ClientInsightsTest.php
rtk proxy php artisan test --compact tests/Feature/CronEndpointTest.php tests/Feature/ClientContentPublicationTest.php
rtk proxy php artisan test --compact tests/Feature/FacebookScheduleTest.php tests/Feature/RefreshPublicationStatusTest.php tests/Feature/RemoveContentTitlesTest.php
```

4. Uji lintas proses, browser dan scheduler memerlukan database persisten terpisah.
   Gunakan sesi terpisah dari pengaturan SQLite sebelumnya. Gunakan dua koneksi MySQL 8.4 pada database uji kosong dan ulangi uji penguncian
   pada PostgreSQL 17 jika profil Docker dipakai. SQLite di memori tidak cukup untuk menguji
   race condition antara dua koneksi. Minta izin terpisah dengan nama lingkungan, perintah migrasi,
   perubahan tabel dan risiko sebelum menyiapkan database tersebut.
5. Pada lingkungan uji persisten yang telah siap, gunakan Admin, Team A ditugaskan
   ke dua klien, Team B ke klien lain, dan akun tanpa tugas. Pakai data sintetis atau
   akun pilot yang sudah diizinkan. Jangan menghubungkan data klien eksternal pada demo awal.
   Pada lingkungan terisolasi, atur REPORTS_ENABLED dan REPORTS_CLIENT_IDS sesuai
   [kontrak pilot](contracts/integrations.md#trigger-dan-batas-waktu-proses). Jalankan aplikasi,
   frontend dan scheduler di terminal terpisah. Gunakan hanya satu
   pemicu laporan. Pastikan lingkungan tidak mengandung jadwal penerbitan nyata.

```powershell
rtk proxy php artisan serve --no-interaction
rtk proxy pnpm run dev
rtk proxy php artisan schedule:work --no-interaction
```

Untuk mengamati satu putaran, hentikan scheduler uji lalu jalankan
`rtk proxy php artisan reports:tick --budget=20 --no-interaction` setelah Generate.
Ulangi hingga proses selesai atau menunggu pengguna. Saat idle jumlah pengambilan
baru harus tetap nol. Validasi penghapusan memakai waktu simulasi dalam tes terisolasi.

## Skenario yang harus lulus

| Skenario      | Langkah dan hasil yang diperiksa                                                                                                                                                                                                                                                                                                                                                            |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| U01–U04       | Dengan modul mati, daftar kosong atau daftar salah, tolak semua akses laporan. Aktifkan hanya klien A. Uji Admin, Team dengan dan tanpa tugas, pengecualian lokal, sidebar, jumlah dan tautan langsung. Cabut akses atau keluarkan A saat proses berjalan dan saat preview terbuka. Tolak tindakan berikutnya, pertahankan riwayat dan pembersihan.                                         |
| U05–U07       | Uji kosong, terbalik, masa depan, sehari, lintas tahun dan Februari kabisat. 5–12 November mencakup 8 hari dan pembanding 28 Oktober–4 November. Buka halaman dengan cache avatar kosong, ganti tanggal dan muat ulang. Jumlah permintaan laporan ke Meta tetap nol.                                                                                                                        |
| U06 sementara | Majukan jam uji ke 12 November, pilih November penuh. Periksa label dan waktu tiap halaman, pembanding Oktober penuh, perubahan N/A tanpa tren. Unduh sementara lalu buat versi akhir setelah bulan berakhir.                                                                                                                                                                               |
| U08–U10       | Dua pengguna yang memiliki akses mengirim kunci berbeda untuk periode sama. Hanya satu run. Kirim kembali kunci kedua setelah selesai dan ketika run baru aktif. Keduanya menuju hasil asal tanpa panggilan tambahan. Uji konflik kunci lintas pelaku, cursor berulang, klaim kedaluwarsa, pembatasan layanan, izin dicabut, salah akun, halaman gagal dan empat nilai kosong per platform. |
| U11–U13       | Uji 0 sah, pembanding 0, data terbatas, daftar lengkap kosong, album dan duplikasi. 80 ke 100 memberi +25,0%. Posisi 1.200 ke 1.170 memberi −30 dan −2,5%. Reel 120, 0, N/A memberi rata-rata 60 dengan sampel 2/3.                                                                                                                                                                         |
| U14–U15       | Uji 0–4 kandidat dan seri. Masukkan organik 90 dan 70 pada awal dan +30 menit, nilai lebih tinggi pada +30 menit 1 detik, total 400 dan iklan 900. Hanya 90 dan 70 lolos. Tolak tautan palsu, konten tak dapat dibaca dan waktu tidak diketahui. Gunakan contoh tersensor untuk delapan kombinasi lokal.                                                                                    |
| U16           | Simulasikan AI mati, lambat, perintah di caption, dua saran dan angka keliru. Uji kedua peran, penulisan manual, percobaan ulang dan pembatalan draf. Saat batal dan coba lagi bersamaan, hanya satu tindakan yang boleh berhasil. Tolak hasil terlambat tanpa mengubah versi terdahulu.                                                                                                    |
| U17–U20       | Tolak unduhan PDF dan DOCX tanpa pembukaan inline, halaman hilang atau ganda, sesi lain, render berubah, konfirmasi kedaluwarsa dan tab lama. Pastikan tombol mati selama perubahan lokal, Batal memulihkan teks dan v2 memerlukan konfirmasi baru. Uji render gagal di browser.                                                                                                            |
| U21–U23       | Paksa kegagalan penyimpanan PDF lalu ulangi. Bandingkan byte preview dan unduhan PDF satu versi, semua halaman dua rentang, teks, tautan, urutan, font dan nomor. Pastikan tidak ada panggilan Meta atau AI tambahan.                                                                                                                                                                       |
| U24–U26       | Generate ulang dan ganti klien saat berjalan. Versi lama dapat ditelusuri, hasil tidak berpindah klien. Simulasikan v1 habis, v2 masih berlaku, kemudian keduanya habis. Periksa akses, objek privat dan bukti bersama. Riwayat hanya menyatakan unduhan.                                                                                                                                   |

### Batas masa simpan

Dalam tes waktu simulasi U24, periksa tepat sebelum dan saat 30 hari untuk draf tanpa
versi, run gagal dan dibatalkan. Polling tidak menunda penghapusan. Ulangi permintaan
setelah proses dihapus namun audit masih ada. Harus ditolak tanpa Generate baru.
Periksa akhir 12 bulan kalender untuk audit dan kunci permintaan secara terpisah dari
usia setiap versi. Keluarkan klien dari pilot dan pastikan pembersihan tetap berjalan.

### Uji cakupan akun dan perubahan klien

1. Untuk U06 dan U13, pilih 5–12 November di zona klien dengan daftar lokal kosong.
   Pada setiap platform, simulasikan dua ID berbeda yang terbit 5 November pukul 00.00
   dari aplikasi Meta dan alat lain. Ulangi satu ID pada halaman kedua. Tambahkan satu
   publikasi pada 12 November pukul 23.59 dan satu pada 13 November pukul 00.00.
   Harapkan tiga publikasi per platform pada preview, PDF dan DOCX. Ulangi dengan
   satu ID tercatat di Mixasian. Hasil harus sama, termasuk saat caption kosong.
2. Pastikan publikasi 4 November masuk pembanding saja. Jadwal yang belum terbit
   dan percobaan gagal tidak menambah jumlah. Bila Meta memastikan konten terbit,
   hitung meski status lokal masih menunggu. Jangan jalankan `content:reconcile`.
3. Untuk U09, nonaktifkan klien lewat tiap jalur atau ganti salah satu akun saat
   respons tertunda. Setelah perubahan tersimpan, tolak respons lama. Simulasikan
   kegagalan pembatalan jadwal saat menghapus klien. Riwayat dan PDF harus tetap
   tersedia bagi pengguna yang memiliki akses. Ulangi hingga berhasil dan periksa pembersihan
   file setelah transaksi selesai.

## Bukti siap rilis

- **SC-01 dan SC-07** Dua pengguna masing-masing selesai dalam 10 menit aktif.
  Ulangi dengan keyboard, periksa fokus, pembaca layar, tabel dan bukti tiga saran.
- **SC-02** Untuk T068 gunakan delapan contoh tersensor dalam tes PHPUnit lokal.
  Sesudah pilot internal diizinkan, T092 memerlukan delapan catatan langsung sesuai
  FR-016 pada [lembar validasi](../../docs/fitur-laporan/gpt/05-metrik-dan-validasi.xlsx).
  Sertakan keterbatasan yang benar-benar teramati. Tanpa izin, tandai validasi langsung
  tertunda dan tahan rilis eksternal. Jangan menyimpan rahasia dalam bukti.
- **SC-03** Periksa dua rentang dan seluruh halaman, termasuk narasi sesudah revisi.
  Pastikan PDF identik dengan preview dan lakukan pemeriksaan DOCX di bawah.
- **SC-04** Catat nol pembacaan data laporan di luar Generate dan satu proses aktif
  untuk permintaan serentak. Pisahkan aktivitas penerbitan yang sudah berjalan.
- **SC-05** Seluruh percobaan lintas klien, setelah pencabutan, sebelum preview
  dan dengan konfirmasi yang sudah tidak berlaku harus ditolak tanpa membocorkan identitas klien.
- **SC-06** Dengan sepuluh klien, buka masing-masing dua laporan siap pada kondisi
  perangkat dan jaringan yang dicatat. Ukur sejak membuka hingga halaman pertama
  tampil, termasuk pemeriksaan akses. Sedikitnya 19/20 dalam 3 detik. Catat juga waktu
  seluruh halaman lengkap dan pisahkan dari waktu tunggu Meta, AI serta pembuatan PDF.
- Verifikasi disk menolak akses anonim, log tersensor, pemicu aman, pembersihan tepat waktu,
  dan antrean penerbitan tetap berjalan ketika laporan gagal. Lakukan simulasi rollback
  dengan menutup akses fitur dan menjaga pemicu pembersihan tetap berjalan.
- Jalankan `rtk composer ci:check` dan `rtk composer ci:check-local` dalam lingkungan
  uji yang telah disetujui. Perintah kedua dapat memformat file. Periksa perubahan Git.
  Cantumkan versi perangkat lunak, hasil, jumlah dilewati dan kegagalan yang tersisa.

## Uji dua format per versi (U17–U26 dan SC-03)

1. Selesaikan satu preview PDF, unduh PDF dan DOCX. Cek nama, ekstensi, tipe media,
   format di riwayat dan nol panggilan tambahan ke Meta atau AI. Tolak format kosong
   atau tidak dikenal dengan 422.
2. Buka DOCX di editor dokumen. Bandingkan seluruh bagian, angka, tiga saran, tautan
   dan label sementara di setiap halaman dengan PDF. Jumlah halaman boleh berbeda.
   Edit teks dan tabel, simpan lokal dan pastikan unduhan baru tetap memakai isi asli.
3. Paksa penulisan DOCX gagal. Pastikan tidak ada lampiran parsial, PDF tetap tersedia
   dan percobaan ulang DOCX berhasil tanpa versi baru. Periksa pembersihan file
   sementara setelah sukses, gagal dan koneksi terputus.
4. Cabut akses, simpan revisi lain atau majukan jam melewati batas sesi dan retensi
   saat DOCX disusun. Uji tiap kondisi terpisah. Pastikan tidak ada byte yang dikirim.

## Penerimaan desain dan versi

Gunakan Admin dan Team dengan dua klien uji. Siapkan dua rentang untuk satu klien, dua versi di rentang pertama dan satu draf tanpa versi di rentang kedua. Pakai mock provider dan catat jumlah panggilan sebelum tiap tindakan.

- **U27** Cari v2 dan ubah filter periode serta keempat status. Periksa satu View Report per kelompok. Hapus penugasan saat filter terbuka dan pastikan opsi serta hasil lama hilang.
- **U28** Uji lima tab pada lebar 360, 768 dan 1280 piksel dalam kedua tema. Periksa fokus keyboard, panel kondisi gagal, perbandingan kiri/kanan dan periode berjalan tanpa tren.
- **U29** Sediakan 4 ID berbayar dengan nilai 90, 80, 80, 10, satu ID duplikat dan Total 900. Harapkan 90, 80, 80 dengan seri sesuai FR-008. Ulangi tanpa izin, dengan nol dan data parsial. Organik tidak berubah.
- **U30** Seret Reels, pindahkan dengan tombol, sembunyikan penutup, uji Reset, Batal dan Apply. Kirim sampul ganda dan metode hilang. Harapkan penolakan. Periksa urutan yang sama di kedua format setelah simpan.
- **U31** Pastikan draf awal tidak bisa diunduh. Simpan serentak di dua tab. Periksa satu v1, satu job render PDF, nol panggilan Meta dan AI tambahan. Simpan ulang tanpa perubahan, lalu ubah template untuk mendapat v2.
- **U32** Tolak bukti lama setelah v2 dibuat. Buka kembali v1, pastikan kedua format sesuai v1 dan riwayat mencatat format. Tolak bukti v2, revisi v1, akses dicabut dan akses setelah 12 bulan.

# Riset keputusan teknis laporan Mixasian

**Tanggal** 28 Desember 2026 · [Spesifikasi](spec.md) · [Rencana](plan.md)

## Dasar keputusan

Prioritas berurutan ialah isolasi klien dan kebenaran angka, kesamaan PDF dengan preview,
kemudian jumlah komponen yang harus dibuat dan dioperasikan. Audit awal konstitusi
v1.0.0 lulus untuk tahap desain. Riset ini tidak menjalankan permintaan Meta atau AI
menggunakan data klien. Nama sumber M/R/P berikut adalah kode katalog internal.

## 1. Batas aplikasi dan pilihan stack

**Keputusan.** Tambahkan modul dalam aplikasi yang ada. Gunakan PHP 8.5, Laravel 13,
Inertia 3, React 19, TypeScript, Tailwind 4 dan Wayfinder. Tetap gunakan sesi Fortify,
database yang sedang dipakai dan komponen lokal. Tes laporan menggunakan PHPUnit 12
sesuai dependensi yang terpasang. Khusus laporan, buat kelas tes dengan
`rtk php artisan make:test --phpunit Reports/{name} --no-interaction` mengikuti pola
Feature yang ada. Tambahkan `--unit` untuk tes unit. Aturan ini tetap berlaku pada
salinan proyek yang tidak menyertakan AGENTS.md lokal. Tidak perlu paket tes baru.

**Alasan.** [UserRole](../../app/UserRole.php), [Client](../../app/Models/Client.php),
penugasan, status klien, pengaturan koneksi, formulir dan navigasi sudah tersedia.
Tambahkan pembatasan khusus laporan karena pengecualian akses lokal di
[AppServiceProvider](../../app/Providers/AppServiceProvider.php) bisa melonggarkan
akses workspace. Batasi juga daftar klien yang dibagikan lewat
[HandleInertiaRequests](../../app/Http/Middleware/HandleInertiaRequests.php).
Gunakan [polling Inertia](https://inertiajs.com/docs/v3/data-props/polling)
hanya untuk status aktif. Pertahankan riwayat dengan pagination dan muat PDF viewer saat perlu.

**Alternatif.** Layanan API terpisah, autentikasi kedua, WebSocket dan aplikasi frontend
terpisah menambah kontrak, pengelolaan akses dan proses deployment tanpa kebutuhan
waktu nyata pada skala evaluasi sepuluh klien.

## 2. Menjalankan pekerjaan tanpa membebani penerbitan

**Keputusan.** Gunakan status proses tersimpan sebagai daftar pekerjaan laporan.
Satu pemroses mengambil langkah siap dari database. Scheduler menjalankannya lewat
perintah Artisan pada VPS. Pada hosting tanpa daemon, cron terautentikasi memanggil
pemroses yang sama lewat jalur khusus. Aktifkan satu pemicu per lingkungan.
Hanya permintaan Generate pengguna yang menciptakan pengambilan baru.

**Alasan.** [Compose](../../compose.yaml) mengkhususkan worker untuk publikasi.
[CronController](../../app/Http/Controllers/CronController.php) memiliki anggaran sendiri
25 detik dan kunci 55 detik. [Runner](../../scripts/cron-runner.mjs) menangani tantangan
hosting. Gunakan panggilan laporan terpisah dari jalur kritis publikasi, tanpa mengirim
data laporan ke runner. Pemroses menyimpan posisi setiap halaman dan batas waktu klaim,
sehingga penghentian proses tidak memaksa pengguna mulai dari awal.
[Transaksi dan kunci baris Laravel](https://laravel.com/docs/13.x/queries#pessimistic-locking)
melindungi klaim dan penomoran versi. Pencegahan tumpang tindih
[scheduler](https://laravel.com/docs/13.x/scheduling#preventing-task-overlaps)
hanya mengurangi kontensi. Ketepatan tetap bergantung pada transaksi.

**Alternatif.** Satu request panjang gagal jika browser ditutup. Worker antrean khusus
layak saat volume naik dan server menyediakan daemon. Menambah worker, Redis dan
pemroses HTTP sekaligus memberi dua jalur pemulihan. Evaluasi worker jika antrean
menunggu lebih dari dua interval pemicu selama tiga pengamatan beruntun pada uji beban.

## 3. Mengambil data yang dapat dibuktikan

ClientInsights membaca publikasi yang tercatat di Mixasian. Daftar itu melewatkan
unggahan langsung dan publikasi dari alat lain. Karena itu, baca daftar dari akun
Meta untuk kedua rentang meski klien baru tersambung. Nyatakan batas riwayat yang
dapat dibaca. Jangan mengisi bagian yang hilang dengan statistik lokal.

Dua publikasi dapat memiliki jadwal yang sama. Gunakan ID dari Meta untuk membedakan
keduanya dan waktu terbit aktual untuk memilih periode. Gunakan cuplikan caption
yang disaring. Kolom judul konten lokal sudah dihapus.

**Keputusan.** Gunakan kembali koneksi terenkripsi dan
[MetaGraph::authenticatedRequest](../../app/Services/MetaGraph.php) dengan versi dari
[services.php](../../config/services.php). Pembaca laporan memiliki daftar izin dan
pemetaan tersendiri. Jangan mengubah izin minimum untuk publikasi. Matikan pemuatan
avatar jaringan pada seluruh kunjungan laporan, termasuk permintaan tertunda.
Pisahkan pemeriksaan izin laporan dari tindakan menyambungkan akun.

**Alasan.** [ClientInsights](../../app/Services/ClientInsights.php) membaca publikasi
milik aplikasi. Klien dapat menerbitkan langsung di Meta. Laporan harus membaca
semua halaman sumber yang relevan, dua rentang dan dua akun pada waktu Generate.
Hasil uji [22 Desember](../../docs/fitur-laporan/gpt/postman/hasil-live-2026-12-22.md)
dan [uji ulang](../../docs/fitur-laporan/gpt/postman/uji-ulang-2026-12-22-0543.md)
memberikan data yang dicari pada 64 dari 73 variasi menurut
[PRD](../../docs/fitur-laporan/PRD.md). Ini belum membuktikan kesetaraan metrik,
akses semua akun atau dukungan versi yang akan dipakai.

**Alternatif.** Mengisi kekosongan menggunakan statistik publikasi lokal, menjumlahkan
reach harian atau mengambil data berkala akan mengubah definisi laporan. Pilih N/A
beralasan dan bedakan sumber gagal dari metrik yang memang terbatas. Pada pilot internal berizin,
cocokkan delapan kombinasi dengan [lembar validasi](../../docs/fitur-laporan/gpt/05-metrik-dan-validasi.xlsx).

## 4. Data dan biaya penyimpanan

**Keputusan.** Lima tabel domain untuk identitas laporan, proses beserta bukti akun,
publikasi unik, versi, dan aktivitas. Simpan hasil terukur yang dinormalisasi sekali
per proses. Setiap permintaan Generate yang diterima mendapat satu entri audit
dengan kunci unik, termasuk saat dua permintaan berbagi proses. Dengan demikian
permintaan kedua yang dikirim ulang tetap menuju hasil awal tanpa tabel keenam.
Revisi menyimpan teks, template, referensi bukti dan file versi tersebut.
Gunakan disk privat tersendiri pada volume persisten satu server. Bila penyimpanan lokal
bersifat sementara atau server lebih dari satu, gunakan bucket R2 privat terpisah melalui
adapter S3 yang sudah tersedia. Wajib uji bahwa objek tidak dapat dibaca anonim.

**Alasan.** Pagination dan pengulangan memerlukan deduplikasi per publikasi. Nilai akun
yang selalu dibaca bersama cocok disimpan sebagai satu dokumen terstruktur berversi.
[Konfigurasi media](../../config/filesystems.php) melayani publikasi sehingga disk publik
dan URL media tidak cocok untuk PDF. Estimasi kapasitas = jumlah versi 12 bulan × ukuran
rata-rata PDF + bukti setiap Generate yang masih dirujuk + cadangan. Ukur pada pilot.

**Alternatif.** Satu JSON besar per revisi menggandakan bukti dan menyulitkan pemulihan.
Gudang data, tabel per metrik dan salinan respons mentah menambah biaya dan risiko privasi.

## 5. Narasi berbukti dalam bahasa Indonesia

**Keputusan.** Usulkan satu panggilan OpenAI Responses API menggunakan HTTP client Laravel,
keluaran terstruktur dan model awal [GPT-5.4 mini](https://developers.openai.com/api/docs/models/gpt-5.4-mini).
Model ditentukan lewat konfigurasi, catat identitas model dan versi instruksi.
[Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs)
membatasi bentuk keluaran. Pemeriksaan sumber, angka dan kewenangan tetap di aplikasi.
Kirim bahan minimum, tanpa alat eksternal, tanpa percakapan berkelanjutan, dengan
`store=false`. Pengaturan ini tidak menjamin tanpa retensi pada penyedia.
Periksa [kebijakan data penyedia](https://developers.openai.com/api/docs/guides/your-data),
izin penggunaan data klien dan anggaran sebelum mengaktifkannya. Jika tidak diizinkan
atau layanan gagal, gunakan jalur manual yang telah disetujui.

**Alasan.** Dua platform dan tiga saran dapat diproses bersama. Batasi masukan pada agregat
dan paling banyak tiga contoh terpilih per platform. Uji model dengan kasus Indonesia
yang sama untuk kesalahan angka, saran berulang, larangan tren dan caption berbahaya.
Sebagai ilustrasi, 4.000 token masukan dan 1.000 token keluaran pada tarif USD 0,75 dan
USD 4,50 per sejuta token menghasilkan USD 0,0075 per panggilan sebelum pengulangan.
Verifikasi tarif dan pemakaian aktual sebelum menetapkan anggaran.

**Alternatif.** Model lebih kecil dapat mengganti pilihan awal bila lolos evaluasi yang sama
dengan biaya lebih rendah. SDK tambahan, fitur untuk memilih beberapa provider dan pencarian vektor
belum diperlukan. Teks manual tersedia tanpa biaya panggilan AI.

## 6. Satu preview PDF untuk dua format unduhan

**Keputusan.** Usulkan tiga dependensi langsung baru, belum dipasang.
[dompdf/dompdf](https://github.com/dompdf/dompdf#limitations-known-issues) membuat
PDF dari Blade, sedangkan [pdfjs-dist](https://mozilla.github.io/pdf.js/examples/)
menampilkan file tersebut di browser. Gunakan worker PDF.js lokal dari versi yang sama.
Usulkan phpoffice/phpword untuk menyusun DOCX dengan paragraf dan tabel yang bisa
diedit. Kunci versi stabil kompatibel dan periksa advisori saat pengajuan instalasi.

**Alasan.** Satu file memberi kesamaan halaman dan tautan tanpa Chromium di hosting.
Uji ekstensi DOM, mbstring, GD, direktori font sementara, font Unicode lokal serta logo.
Batasi [opsi Dompdf](https://github.com/dompdf/dompdf/blob/master/src/Options.php)
untuk membaca direktori aset khusus, matikan sumber jarak jauh, PHP dan JavaScript.
Gunakan tabel sederhana, baris pendek, potong paragraf panjang antarblok, hindari Grid
dan Flexbox. Lepas canvas di luar layar sesuai [panduan memori PDF.js](https://github.com/mozilla/pdf.js/wiki/Frequently-Asked-Questions).
Sediakan text layer, tautan dan tabel HTML pendamping yang mengambil angka versi sama.

**Batas produk.** Browser menerima byte PDF untuk menampilkan preview. Konfirmasi halaman
mengendalikan tombol dan endpoint unduh resmi. Aplikasi tidak dapat membuktikan manusia
membaca atau mencegah penyalinan dari browser berizin. Jika distribusi byte sebelum tinjauan
dilarang kelak, perlukan keputusan produk baru untuk rasterisasi di server.

**DOCX sesuai permintaan.** Susun langsung dari ReportDocument agar teks, urutan,
angka dan tautan konsisten. Konversi dari PDF berisiko menghilangkan struktur tabel.
Pembuatan ulang menambah waktu setiap unduhan DOCX, tetapi tidak memerlukan salinan
permanen atau tabel baru. Uji waktu, ruang sementara dan memori pada hosting target.

**Alternatif.** PDF viewer bawaan browser tidak memberi konfirmasi per halaman yang andal.
Cetak HTML di browser berisiko berbeda antarperangkat. Chromium menjadi opsi cadangan
jika uji tata letak Dompdf gagal dan tersedia lingkungan eksekusi yang sesuai.

## 7. Adaptasi Google Stitch

[Alur Stitch](../../docs/fitur-laporan/google-stitch/system_flow_actors_ui_context.md) menetapkan lima tab. Contoh pembanding terpisah dipakai untuk susunan kolom dalam Account Performance. Gunakan tema aplikasi untuk menjaga keterbacaan di kedua mode. Gunakan daftar bagian berurutan dengan tombol pindah dan drag-and-drop. Editor bebas per halaman berisiko menghilangkan bukti atau memotong tabel saat ekspor DOCX.

Simpan konfigurasi bersama isi versi agar perubahan bawaan tidak mengubah laporan lama. Memisahkan nomor versi terbaru dari versi pilihan memungkinkan unduhan historis tanpa menerima bukti tab lama. Pemeriksaan duplikat berada di bawah kunci laporan agar klik serentak tidak menghasilkan dua PDF.

Gunakan tayangan berbayar terverifikasi sebagai ukuran distribusi iklan. Jangan menyimpulkan efektivitas biaya dari peringkat ini. Belum ada jaminan sumber Ads tersedia bagi setiap klien. Terapkan [syarat bukti](contracts/integrations.md#bukti-ads-dan-batas-proses) sebelum menampilkan angka.

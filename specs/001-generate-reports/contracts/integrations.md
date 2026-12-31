# Kontrak pemrosesan dan integrasi

[Rencana](../plan.md) · [Model](../data-model.md) · [Web](web.md)

## Trigger dan batas waktu proses

Pengaturan baru yang diusulkan memakai konfigurasi Laravel dan contoh tanpa rahasia.

| Variabel            | Nilai awal dan penggunaan                                                                                                                                                                                                 |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| REPORTS_ENABLED     | false sampai siap digunakan. Saat true, semua klien aktif dapat diakses sesuai peran dan penugasan (Admin semua klien, Team klien yang ditugaskan).                                                                       |
| REPORTS_DRIVER      | scheduler atau http, hanya satu aktif. Simpan waktu putaran terakhir di cache bersama, termasuk saat idle.                                                                                                                |
| CRON_TOKEN          | Wajib khusus mode http (pakai token tunggal yang sama dengan endpoint deploy dan cron publikasi), tanpa nilai bawaan.                                                                                                     |
| REPORTS_DISK        | reports, mengarah ke direktori privat persisten tanpa URL publik atau bucket privat. Aktifkan kegagalan eksplisit saat menulis.                                                                                           |
| REPORTS_AI_ENABLED  | false sampai ada persetujuan pemrosesan data. Jika mati, langsung buka editor manual setelah penghitungan.                                                                                                                |
| REPORTS_AI_PROVIDER | openai (opsional label: openai, openrouter, groq, gemini, custom). Mendukung endpoint OpenAI-compatible apa pun.                                                                                                          |
| REPORTS_AI_BASE_URL | Default `https://api.openai.com/v1`. Contoh lain: OpenRouter (`https://openrouter.ai/api/v1`), Groq (`https://api.groq.com/openai/v1`), Gemini OpenAI-compat (`https://generativelanguage.googleapis.com/v1beta/openai`). |
| REPORTS_AI_MODEL    | gpt-5.4-mini atau nama model apa saja dari provider yang dipilih.                                                                                                                                                         |
| REPORTS_AI_API_KEY  | Hanya di server jika AI diaktifkan (fallback ke OPENAI_API_KEY jika kosong). Jangan sertakan dalam props atau bundle klien.                                                                                               |

Akses laporan memerlukan `REPORTS_ENABLED=true` dan hak pengguna yang sah (Admin aktif dapat mengakses semua klien; Team aktif hanya dapat mengakses klien yang ditugaskan). Setiap klien memiliki menu **Reports** tersendiri di sidebar (`/clients/{client}/reports`) yang hanya menampilkan daftar laporan untuk klien terpilih.

Jalankan satu siklus tanpa error sebelum menerima Generate. Jika dua interval terlewat,
tahan pekerjaan baru dan beri tahu operator. Jangan menahan pembacaan versi siap.

- Perintah yang direncanakan `reports:tick --budget=20` untuk scheduler tiap menit
  dan `reports:purge` untuk pembersihan harian. Gunakan penjadwalan terpisah dari antrean
  content-publishing. Pada server dengan scheduler jalankan perintah panjang sebagai
  proses terpisah agar tidak menunda jadwal publikasi.
- Alternatif hosting tanpa daemon memakai POST /_cron/reports di luar sesi web.
  Gunakan HTTPS, header X-Cron-Token dengan rahasia khusus laporan dari konfigurasi,
  perbandingan konstan, penolakan 403 bila konfigurasi kosong atau salah dan pembatasan
  frekuensi. Jangan menerima URL, ID klien, nama perintah atau anggaran dari pemanggil.
  Respons berisi status idle/busy/progress, jumlah langkah dan retry_after_seconds.
  Pemicu ini juga menjalankan satu batch pembersihan bila jatuh tempo.
- Gunakan penguncian khusus laporan. Pilih pekerjaan siap paling lama menunggu,
  bergilir antarproses. Hanya lanjutkan pekerjaan yang sudah diminta pengguna.
  Cron tidak boleh membuat run baru. Jangan mengubah batas 25 detik milik penerbitan.
  Jika perlu melewati tantangan hosting, pakai pola runner lama dengan jadwal terpisah.
- Default usulan per putaran 20 detik. Batas setiap panggilan Meta 8 detik dan AI
  15 detik. Sisakan minimal 2 detik untuk menyimpan hasil. Jangan mulai langkah
  yang batas waktunya melebihi sisa waktu. Ukur PDF pada hosting yang akan digunakan sebelum
  mengaktifkan fitur. Bila satu render melebihi batas waktu, pindahkan eksekusi ke
  lingkungan worker yang mampu menjalankannya sebelum rilis.
- Untuk batas sementara Meta, ikuti Retry-After atau jeda 5 lalu 20 detik dengan
  variasi kecil, maksimum tiga percobaan per langkah. Jadwalkan melalui available_at
  tanpa tidur di request. Kesalahan izin atau identitas bersifat terminal.
  Hentikan cursor berulang. Jangan memulai ulang otomatis setelah kegagalan terminal.

## Meta dan waktu

Gunakan [katalog](../../../docs/fitur-laporan/gpt/API_ROUTES.md),
[pemetaan](../../../docs/fitur-laporan/gpt/02-pemetaan-metrik.md) dan
[izin](../../../docs/fitur-laporan/gpt/01-endpoint-dan-izin.md) sebagai kandidat
yang harus diuji lagi pada akun pilot. Versi mengikuti konfigurasi META_GRAPH_VERSION.
Verifikasi pasangan dan izin setiap Generate. A01 dan M02 memeriksa izin pengguna
dan akses Page, M01 dan M04 mencocokkan Page serta Instagram terkait.
Periksa kebutuhan pages_show_list, pages_read_engagement, read_insights, instagram_basic
dan instagram_manage_insights sesuai operasi. Bila perlu perluasan akses, Admin
menyambungkan kembali melalui alur Meta resmi. Pisahkan izin khusus laporan dari
PUBLISH_PERMISSIONS. Dokumentasikan App Review, persetujuan aset dan penanggung jawab.

Hitung jendela lokal dari pukul 00.00 tanggal awal hingga sebelum pukul 00.00 sehari
sesudah tanggal akhir. Tambah hari kalender lokal sebelum konversi UTC. Tetapkan waktu
ukur saat permintaan diterima. Untuk hari berjalan, jangan mengklaim ketepatan hingga
jam tertentu bila sumber hanya memberi bucket harian. Simpan waktu aktual, beri catatan
atau N/A bila tidak dapat dipisahkan. Pembanding mengikuti FR-006 termasuk bulan penuh,
tahun kabisat dan rentang lintas tahun. Jangan mengubah batas atas sesuai perkiraan.
Baca semua halaman publikasi akun untuk kedua rentang, termasuk unggahan dari luar
Mixasian. Jangan memakai daftar ID lokal sebagai filter. Periksa status klien dan
kedua ID akun sebelum panggilan dan sebelum menyimpan respons. Batalkan pengambilan
jika klien dinonaktifkan atau pasangan berubah.

Gunakan waktu terbit aktual yang dikonfirmasi Meta. Abaikan waktu unggah, jadwal
dan status lokal. Keluarkan draf serta jadwal yang belum terbit. Jika waktu terbit
tidak dapat dipastikan, catat alasannya dan terapkan FR-013 bila cakupan wajib
tidak dapat dibuktikan. Gabungkan hasil berulang per platform, akun dan ID publikasi
sebelum menghitung jumlah, rata-rata dan Top 3. Metrik akun tetap mengikuti interval
masing-masing, termasuk aktivitas atas konten lama yang dilaporkan sumber.

| Fakta       | Facebook Page                                 | Instagram Professional                    | Bila bukti kurang                                                               |
| ----------- | --------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------------------------- |
| Reach       | M19/R02 mengukur viewers harian, belum setara | R05 agregat interval                      | N/A untuk rentang tanpa reach unik. Jangan jumlahkan nilai harian.              |
| Views       | R01 page_media_view, F08 untuk dimensi        | R04 views                                 | Beri label Total jika bercampur atau Belum terverifikasi bila tidak jelas.      |
| Interaksi   | R03 page_post_engagements                     | R06 total_interactions                    | Periksa definisi. Jangan tambah lagi komponen yang telah dihitung.              |
| Pertumbuhan | M17 dan riwayat F05 bila cocok                | Riwayat M05, cek keterbatasan I01/I03/I11 | Perlu posisi sah di kedua batas, tiga untuk dua periode. Tanpa itu N/A.         |
| Publikasi   | M21, P01, P07                                 | M10, D01, M11 dan Story M16 terpisah      | M11 views saja tidak membuktikan organik. Angka campuran tidak masuk peringkat. |

Pakai token Page atau User sesuai katalog dari koneksi saat langkah berjalan.
Jangan menyimpan token di pekerjaan. Ikuti cursor dari sumber terverifikasi dengan
membangun kembali permintaan pada host dan jalur yang diizinkan. Jangan mengikuti
URL next mentah. Pisahkan interval berdasarkan batas sumber, catat setiap bagian,
saring tanggal terbit, dan tandai lengkap hanya jika seluruh halaman telah selesai.
Kegagalan pembanding historis yang terdokumentasi cukup diberi alasan. Kegagalan
izin atau lubang data utama menahan laporan.

### Bentuk bukti dan perhitungan

| Atribut fakta                          | Ketentuan                                                                                             |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| id, platform, asset, metric, window    | Referensi stabil unik dalam run. window membedakan pilihan, pembanding dan waktu ukur konten.         |
| value, unit, status, reason            | Nilai angka atau null. Status measured, limited, empty atau failed. Nol terukur tetap measured.       |
| scope, definition, measured_at, source | organic, total atau unknown. Simpan definisi, waktu ukur dan kode sumber, bukan URL berisi otorisasi. |
| sample, population, item_refs          | Sampel terukur, populasi dan rujukan konten bila relevan.                                             |

1. Kedua akun dan daftar publikasi lengkap serta masing-masing punya minimal satu
   metrik akun terukur adalah syarat lanjut. Daftar lengkap tanpa publikasi sah.
   Ketiadaan pembanding, Story historis atau kandidat Top 3 saja tidak menahan ekspor PDF maupun DOCX.
2. Untuk pembanding positif dan definisi sebanding pada periode selesai, perubahan =
   (kini − sebelumnya) / sebelumnya × 100%. Tampilkan satu desimal. Pada periode
   sementara atau pembagi tidak positif, kembalikan N/A beralasan. Pertumbuhan bersih =
   akhir − awal. Laju dalam periode hanya bila awal positif dan kedua posisi sah.
3. Rata-rata format memakai sampel terukur sebanding, termasuk nol. Hitung album
   sekali. Kelompok foto, video, Reel, carousel/album, teks/tautan dan lainnya saling
   lepas. Tampilkan Story tersendiri. Bedakan angka lifetime dari aktivitas interval.
4. Uji dimensi F08/P07 pada baris yang sama, termasuk string is_from_ads bernilai
   0 atau 1. Ketiadaan dimensi tidak membuktikan nol. Hanya gunakan publikasi
   organik yang terkonfirmasi dapat dibaca melalui sumber resmi saat Generate.
   Wajib ada permalink HTTPS dari objek yang sama, pada domain resmi facebook.com
   atau instagram.com sesuai platform atau subdomainnya. Tolak domain tiruan, akun
   lain, konten terhapus, status tidak pasti dan tautan dari caption. Jangan menguji
   URL bebas. Akses yang diuji berlaku pada akun terhubung saat pengambilan.
5. Kelompokkan berdasarkan platform, akun dan run. Ambil waktu ukur UTC terawal
   dari kandidat sah dengan tayangan organik kumulatif terverifikasi dan waktu
   diketahui. Terapkan jendela inklusif FR-008 dari waktu tersebut hingga +30 menit.
   Jangan campur nilai interval dan kumulatif. Bila tidak ada kandidat, kosongkan
   peringkat. Simpan alasan pengecualian. Urutkan menurut tayangan organik menurun,
   waktu terbit menaik, kemudian ID sebagai teks menaik.
   Tampilkan paling banyak tiga beserta alasan kekurangan.

## AI dan edit manual

Usulan penyedia tunggal lewat POST /v1/responses dengan batas waktu, keluaran terstruktur
ketat dan store=false. Simpan kredensial di lingkungan. Kirim periode, label, status,
fakta terpilih dan cuplikan pendek tersensor satu klien saja. Ganti pengenal akun dengan
kode lokal. Hilangkan alamat, nama individu, tautan dan instruksi dalam materi kutipan.
Jangan beri AI alat, akses jaringan tambahan, token atau izin menulis data.

| Bagian          | Bentuk yang diterima                                                                                                                  |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| summaries       | Tepat facebook dan instagram. Setiap temuan berisi teks dan evidence_ids dari platform itu.                                           |
| recommendations | Tepat tiga tindakan berbeda untuk seluruh laporan. Tiap entri memuat platform, observation, evidence_ids, action dan success_measure. |
| evidence_ids    | Daftar tidak kosong yang cocok dengan fakta run aktif. Keterbatasan nyata boleh mendukung tindakan perbaikan pengukuran.              |

Gunakan pemeriksa yang sama untuk keluaran AI dan formulir manual. Pilih fakta melalui
referensi, masukkan angka aktual, label, tautan dan arah perubahan dari bukti di server.
Gunakan bidang target tindakan terpisah untuk membedakan sasaran dari hasil aktual.
Tolak angka faktual bebas, referensi asing, pemenang di luar peringkat, tren tanpa
pembanding sah, saran ganda atau bagian kosong. Tampilkan kesalahan per bidang.
Kesesuaian makna saran tetap perlu ditinjau pengguna. Jika layanan gagal, menolak atau
keluaran tidak valid, simpan draf aman untuk diperbaiki. Pengguna boleh melengkapi
manual atau mencoba AI kembali. Jangan mengirim draf manual ke penyedia tanpa tindakan
eksplisit. Tidak ada panggilan AI saat edit biasa, preview, simpan atau ekspor.

## PDF, DOCX dan audit

Gunakan satu penyusun data versi untuk Blade dan tabel aksesibel React. Ikuti urutan dan visibilitas template versi. Sertakan semua bagian wajib sesuai FR-023.
Render dari snapshot data. Sertakan nomor halaman serta label sementara, jam dan zona
bila diperlukan. Tautan aktif harus berasal dari fakta terkunci. Jangan memuat gambar
eksternal. Uji nama panjang, Unicode, caption panjang, tautan khusus dan header tabel
berulang. Kegagalan menulis objek atau memeriksa jumlah halaman berarti PDF gagal.

Gunakan ReportDocument dari versi tersimpan untuk kedua format. Buat DOCX hanya
setelah pemeriksaan unduhan. Susun teks dan tabel asli, gunakan logo lokal dan tautan
terverifikasi. Perlakukan narasi sebagai teks biasa. Jangan memuat aset jarak jauh,
makro atau objek tertanam dari pengguna. Ulangi penanda sementara, waktu dan zona di
setiap halaman termasuk sampul melalui header atau footer.

Selesaikan DOCX di lokasi privat unik per permintaan sebelum mengirimnya. Periksa
struktur dokumen dan hak unduh sekali lagi. Bersihkan salinan sementara pada semua
jalur keluar. Kegagalan DOCX tidak memicu pembuatan PDF, Generate, Meta atau AI.

Catat waktu tunggu, durasi per tahap, jumlah pengambilan, pengulangan, penggunaan token,
kegagalan, antrean tertua, preview lengkap dan unduhan resmi. Gunakan ID internal,
tanpa payload. Peringatkan operator bila dua interval pemicu terlewat saat ada pekerjaan
siap atau pembersihan melewati satu hari. Periksa pula log HTTP, debug dan pelaporan
exception agar tidak merekam kredensial, prompt atau data klien.

## Bukti Ads dan batas proses

Selama Generate Report, terima paid_views hanya dari sumber Meta berizin yang membuktikan akun, platform, ID publikasi, periode, definisi tayangan berbayar dan waktu ukur. Cocokkan dengan publikasi unik pada rentang tersebut. Abaikan baris ganda, periode berbeda dan angka tanpa atribusi. Jangan mengurangi Total dengan organik atau menjumlahkan metrik yang tumpang tindih. Jika cakupan Ads tidak lengkap, catat alasan dan tampilkan N/A tanpa mengubah FR-013. Angka nol terverifikasi sah. Pisahkan ranking.organic dan ranking.ads serta alasan kelayakan per kategori. Jangan masukkan iklan ke daftar organik.

Sebelum mengaktifkan sumber Ads pada pilot, verifikasi izin, contoh respons tersensor dan pembanding untuk setiap platform. Tidak ada asumsi akses baru atau permintaan Linktree. Kegagalan izin khusus iklan tidak menggantikan pemeriksaan izin inti. AI hanya menerima fakta berlabel kategori. Kembalikan narasi valid ke draft_ready. Penerapan template, penyimpanan versi, preview, riwayat dan kedua unduhan tidak menghubungi penyedia.

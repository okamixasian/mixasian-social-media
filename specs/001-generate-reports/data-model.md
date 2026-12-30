# Model data dan siklus hidup

[Spesifikasi](spec.md) · [Kontrak web](contracts/web.md) · [Integrasi](contracts/integrations.md)

Ini rancangan untuk migrasi mendatang. Penamaan mengikuti Eloquent. Gunakan kunci utama
bigint, waktu kejadian UTC, tanggal pilihan lokal bertipe date, identitas Meta sebagai
teks, nilai hitung bilangan bulat dan pembagian presisi penuh sebelum pembulatan.
Setiap tabel memiliki waktu pembuatan. Tabel yang dapat berubah juga mencatat waktu ubah.

## Entitas lama

| Entitas                 | Perubahan minimum                                                                                                                           | Aturan                                                                                                                                                                             |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| users                   | Tambah `is_active` boolean, nilai awal true untuk kompatibilitas                                                                            | Gunakan `role` admin/team. Periksa status saat login serta setiap permintaan. Saat dinonaktifkan, putus sesi dan ingatan login. Tolak pengguna nonaktif meski sesi lama masih ada. |
| clients                 | Tambah `report_timezone` berupa nama zona IANA yang boleh kosong untuk data lama                                                            | Pakai `is_active` yang sudah ada. Admin wajib mengonfirmasi zona sebelum Generate pertama. Jangan mengubah zona penjadwalan publikasi.                                             |
| client_user             | `user_id` dan `client_id` adalah FK wajib dan kunci primer gabungan yang sudah ada.                                                         | Periksa penugasan terbaru. Team tanpa baris tidak mendapat akses. Konfirmasikan perubahan peran dan penugasan bersama.                                                             |
| client_meta_connections | `client_id` FK wajib unik. `access_token` teks wajib dan `instagram_user_access_token` teks nullable. Kedua token memakai cast terenkripsi. | Pakai koneksi yang ada tanpa menyalin token ke laporan. Tahan pengambilan jika token yang diperlukan tidak tersedia atau pasangan berubah.                                         |

Pengaturan peran dan status hanya untuk Admin aktif. Kunci perubahan administratif
bersamaan agar tidak menonaktifkan atau menurunkan Admin aktif terakhir.
Lepaskan penugasan lama yang tidak lagi disetujui ketika peran berubah.
Tidak ada salinan tabel pengguna atau koneksi untuk modul ini.

## Relasi

```mermaid
erDiagram
    CLIENTS ||--o{ REPORTS : memiliki
    REPORTS ||--o{ REPORT_RUNS : proses
    REPORT_RUNS ||--o{ REPORT_ITEMS : publikasi
    REPORT_RUNS ||--o{ REPORT_VERSIONS : bukti
    REPORTS ||--o{ REPORT_EVENTS : aktivitas
    USERS o|--o{ REPORT_EVENTS : pelaku
```

## Lima tabel baru

### reports

- `client_id` FK, `start_date`, `end_date`. Kunci unik gabungan ketiganya.
  Simpan satu identitas meski dua pengguna menekan Generate pada waktu bersamaan.
- `last_version_no` integer mulai 0, hanya bertambah, dan `latest_version_no` nullable
  untuk versi terkini. Jangan memakai nomor yang sudah kedaluwarsa lagi.
- Zona waktu dan akun disalin saat proses dimulai. Perubahan pengaturan tidak menulis
  ulang versi lama. Indeks unik juga mendukung daftar per klien dan tanggal mulai.

### report_runs

- `id` kunci utama, `report_id` FK, `requested_by` FK pengguna nullable jika pengguna
  dihapus, `base_version_no` nullable saat belum ada versi terkini. Satu proses dapat
  menerima beberapa permintaan. Setiap kuncinya dicatat di report_events.
- `timezone`, `client_name`, `page_id`, `instagram_id`, label kedua akun,
  `comparison_start`, `comparison_end`, `cutoff_at`, `is_provisional`, `started_at`,
  `finished_at`. Nama, waktu dan identitas dikunci agar hasilnya bisa dibuat ulang.
- `state`, `stage`, `available_at`, `lease_id` UUID nullable, `lease_until`,
  `attempts` per langkah, `error_code` tersensor, `checkpoint` JSON terenkripsi.
  `created_at` waktu pembuatan UTC wajib. Indeks (state, available_at) dan (report_id, created_at). Checkpoint hanya memuat sumber,
  rentang bagian, cursor dan posisi item berikutnya. Bersihkan saat terminal.
- `evidence` JSON berversi memuat metrik akun per platform dan rentang, status setiap
  sumber, cakupan waktu, format, peringkat, waktu ukur dan alasan N/A.
  `draft` nullable menyimpan teks aman untuk ditinjau atau diperbaiki, tanpa keluaran mentah.
  Setelah perhitungan, bukti tidak berubah. Koreksi angka membutuhkan Generate ulang.
- `work_actor_id` FK nullable untuk pengguna yang meminta percobaan AI berikutnya.
  Tetap pertahankan peminta awal. Periksa kembali kewenangan pelaku langkah aktif.

### report_items

- `run_id` FK, `platform`, `asset_id`, `external_id`, unik sebagai satu gabungan.
  Indeks (run_id, platform, published_at). Identitas akun dan publikasi tidak dikonversi
  ke angka JavaScript. Pengulangan halaman memperbarui entri yang sama.
  Gunakan ID publikasi Meta tanpa syarat relasi ke konten lokal. Dua ID berbeda
  pada waktu yang sama tetap dua publikasi. Tentukan rentang dari waktu terbit
  aktual Meta dalam UTC dan batas kalender klien yang disalin ke proses.
- `published_at`, `format`, `permalink` nullable, `excerpt` tersensor, `measured_at`,
  `views` nullable, `scope`, `organic_views` nullable, `paid_views` bilangan bulat nonnegatif nullable, `eligibility_reason`,
  `source_status`. Bedakan nilai nol dari null. Setiap null metrik memiliki alasan.
  Jangan simpan URL gambar sementara. Album diwakili induk. Story terpisah dari Feed.
  Isi excerpt dari caption yang disaring. Jika kosong, tampilkan format dan tanggal
  tanpa mencari kolom title lokal atau mengarang judul.
- Simpan nilai konten selama pengambilan, hitung agregat dari baris unik setelah lengkap.
  Saat membuat snapshot, simpan urutan ID pemenang dan fakta ringkas di evidence.
  Hanya materi yang dibutuhkan sebagai bukti dipertahankan.

### report_versions

- `report_id` dan `run_id` FK yang harus merujuk laporan sama. Terapkan FK gabungan
  (report_id, run_id) ke pasangan unik (report_id, id) di report_runs.
  `version_no` unik per laporan, `parent_version_no` nullable sebagai asal historis.
  Revisi berbagi run dengan induknya. Generate ulang memiliki run sendiri.
- `created_by` FK nullable, `origin` bernilai ai/manual/revision, `narrative` JSON
  tervalidasi dengan referensi fakta. `model_name` dan `prompt_version` nullable.
  `layout_version` dan `expires_at` wajib. Indeks pada expires_at.
- `template` JSON wajib memuat daftar berurutan pasangan id dan visible sesuai [katalog](../../docs/fitur-laporan/DESIGN.md#template-laporan). Validasi ID unik, lengkap, status boolean dan posisi sampul. Simpan dan kunci bersama layout_version.
- `pdf_state`, `file_key` privat unik nullable, `page_count`, `file_size`,
  `render_id` UUID, `render_until`, `error_code`, `created_at` waktu pembuatan UTC wajib. Indeks (pdf_state, created_at).
  Hanya metadata pembuatan file yang dapat berubah. Isi versi bersifat tetap.
  Kolom file, jumlah halaman dan status render hanya merujuk PDF. DOCX dibuat dari
  versi yang sama saat diunduh. Tidak ada status, nomor versi atau file permanen baru.
- Setiap penulisan sukses menetapkan nomor berikutnya dan memperbarui nomor versi terbaru pada laporan
  dalam satu transaksi. Bila pembuatan PDF gagal, versi tetap terkini. Jangan kembali ke PDF lama.

### report_events

- `actor_id`, `client_id`, `report_id`, `run_id`, `version_id` nullable sesuai
  jenis kegiatan. Catat `kind`, `outcome`, `occurred_at`, `duration_ms` nullable,
  `context` terbatas pada kode tahap, nama kolom yang berubah, jumlah, alasan aman dan
  identitas internal yang diperlukan. Indeks (report_id, occurred_at), (actor_id, occurred_at).
- `request_id` UUID unik, wajib hanya untuk peristiwa generate_requested dan null
  untuk jenis lain. Satu baris per permintaan yang diterima, termasuk yang bergabung.
  Ikat pelaku, laporan dan proses saat pembuatan. Jika proses dihapus lebih dahulu,
  kosongkan referensinya tanpa menghapus jejak permintaan sebelum masa audit berakhir.
- Catat perubahan akses, Generate, percobaan layanan, revisi, preview, penolakan dan
  penyajian unduhan. Untuk unduhan simpan format terverifikasi (pdf atau docx) dalam
  context dan hasil dalam outcome. Jangan menyimpan narasi, kredensial, cursor, isi respons atau URL
  privat di log. Penghapusan pengguna mengosongkan FK pelaku tanpa menghapus laporan.

## Transisi dan konsistensi

| Entitas | Transisi yang diizinkan                                   | Kondisi                                                                                                     |
| ------- | --------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Run     | queued → verifying → collecting → calculating → narrating | Setiap langkah mengulang pemeriksaan akses. Proses aktif mencakup jeda pembatasan layanan.                  |
| Run     | verifying atau collecting → failed                        | Izin salah, data utama gagal atau percobaan habis. Pengambilan baru perlu Generate ulang.                   |
| Run     | calculating → failed                                      | Salah satu platform tidak memenuhi FR-013. Tampilkan status sumber.                                         |
| Run     | calculating → awaiting_text                               | AI dimatikan. Langsung buka jalur manual tanpa permintaan AI.                                               |
| Run     | narrating → awaiting_text                                 | AI gagal, izin pemrosesan berubah atau narasi tidak valid. Bukti tetap tersedia.                            |
| Run     | awaiting_text → narrating atau completed                  | Coba AI lagi secara eksplisit atau simpan teks manual valid.                                                |
| Run     | narrating → completed                                     | Simpan versi dan tandai PDF pending.                                                                        |
| Run     | awaiting_text atau draft_ready → cancelled                | Pengguna yang memiliki akses mengonfirmasi pembatalan draf. Batalkan klaim dan pertahankan versi terdahulu. |
| Run     | aktif → cancelled                                         | Sistem membatalkan bila akses dicabut atau konteks tidak sah. Tolak hasil terlambat.                        |
| Versi   | pending → rendering → ready atau failed                   | Hanya file lengkap dan jumlah halaman positif boleh ready.                                                  |
| Versi   | failed → pending                                          | Coba lagi pada versi pilihan yang belum kedaluwarsa. Tidak membaca Meta atau meminta AI.                    |
| Versi   | setiap status → expired → terhapus                        | Akses berhenti tepat di batas waktu meskipun pembersihan terlambat.                                         |

1. Periksa akses dan keikutsertaan klien, lalu kunci induk laporan dalam transaksi
   singkat. Cari peristiwa berdasarkan request_id **sebelum** mencari run aktif.
   Kunci yang dikenal mengarah ke proses asal, termasuk bila telah selesai atau
   dibatalkan. Tolak bila pelaku atau laporan berbeda. Jangan mengganti hasil yang
   sudah dihapus. Untuk kunci baru, gunakan proses aktif termasuk awaiting_text dan draft_ready atau
   buat satu bila tidak ada. Simpan peristiwa dan keputusan itu dalam transaksi sama.
   Jika indeks unik berbenturan, batalkan transaksi yang kalah dan baca ulang pemenang.
   Periksa akses lagi sebelum mengembalikan hasil. Rincian respons ada di [web](contracts/web.md).
2. Klaim pekerjaan siap dengan pembaruan bersyarat pada status, waktu siap dan klaim
   yang bebas atau kedaluwarsa. Satu langkah mendapat lease 45 detik. Jaringan dan
   pembuatan PDF berlangsung di luar transaksi. Simpan hasil, posisi berikut dan status
   sekaligus hanya jika lease masih sah. Jika lease sudah berakhir, worker membuang hasilnya.
3. Pagination dapat diulang setelah putus. Gunakan upsert untuk publikasi dan ganti hasil
   interval yang sama tanpa menambahkannya dua kali. Setelah 3 kegagalan langkah,
   hentikan atau pindah ke jalur manual untuk AI. Jika status panggilan AI tidak pasti,
   minta keputusan pengguna sebelum menagih panggilan baru.
4. Saat mengedit atau menyelesaikan run, kunci induk lalu bandingkan nomor asal dengan
   versi terkini. Tolak revisi ketika Generate masih aktif. Tolak hasil dari tab lama.
   Tulis PDF ke objek baru per render_id, lalu terbitkan referensi hanya setelah sukses.
   Bersihkan objek gagal dan yatim. Jangan menimpa file siap.
5. Simpan tanda preview sementara dalam sesi server per pengguna, versi dan render_id.
   Setiap percobaan memiliki pengenal acak, jumlah halaman dari server dan waktu kedaluwarsa
   30 menit. Pembaruan versi atau file membatalkan hak unduh berdasarkan tanda lama.
   Tanda yang sah berlaku untuk kedua format. Kegagalan DOCX tidak mengubah tanda.

Pembatalan manual, percobaan AI dan penyimpanan draf memerlukan status asal yang sesuai. Kedua status tunggu tidak dijalankan background worker.
Hanya satu perubahan bersyarat yang boleh berhasil. Tolak tindakan lain dari tampilan
usang. Jangan terima hasil AI setelah pembatalan atau setelah klaimnya berubah.

### Pemulihan setelah proses berhenti

- Bila pengambilan terputus, lanjutkan dari checkpoint terakhir setelah klaim habis.
  Jika cursor ditolak sumber, hentikan dengan alasan aman dan tawarkan Generate ulang.
- Jika waktu klaim AI habis tanpa hasil, pindahkan ke awaiting_text. Jangan mengirim
  permintaan AI kedua secara otomatis. Periksa klaim saat respons terlambat tiba.
- Jika render_until terlewati sebelum metadata lengkap tersimpan, tandai PDF gagal.
  Hapus hanya objek yatim milik render_id tersebut setelah memeriksa ulang referensinya.
  Pengulangan eksplisit membuat render_id baru untuk versi yang sama.
- Jika pengguna yang meminta pengambilan kehilangan akses, batalkan pekerjaan aktif
  pada pemeriksaan berikutnya. Permintaan baru dari pengguna yang memiliki akses harus dapat berjalan
  setelah pembatalan. Jangan menghapus versi valid karena perubahan penugasan.
- Periksa klien aktif dan kedua ID akun terhadap salinan awal sebelum membaca Meta
  dan saat menyimpan hasil pengambilan. Jika berubah, batalkan run dan tolak hasil
  terlambat. Pertahankan versi terdahulu beserta identitas akun pada saat dibuat.

## Retensi dan penghapusan

- Hitung expires_at tepat 12 bulan kalender sejak versi dibuat menurut zona waktu yang tercatat pada versi itu.
  Jepit tanggal ke akhir bulan bila diperlukan, simpan hasil UTC. Unduhan tidak menggeser batas.
  Terapkan batas yang sama untuk kedua format. Hapus DOCX sementara setelah respons
  selesai, gagal atau terputus. Sapu sisa proses yang terhenti saat membersihkan objek yatim.
- Pembersihan harian mengambil versi kedaluwarsa bertahap. Putus akses, hapus objek,
  lalu hapus versi. Jika objek belum berhasil dihapus, pertahankan penanda dan coba lagi.
  Hapus bukti, item dan proses ketika tidak lagi dirujuk. Jangan menghapus bukti v2
  ketika v1 habis. Jangan mengaktifkan versi lama bila versi terbaru dihapus.
- Tutup akses draf tanpa versi serta run gagal atau dibatalkan tepat 30 hari setelah
  perubahan status atau isi terakhir. Hapus bersama bukti eksklusifnya pada putaran
  pembersihan pertama setelah jatuh tempo. Polling, pembacaan dan pengulangan
  permintaan tidak memperbarui waktu tersebut. Jangan pilih draf kedaluwarsa sebagai run
  aktif, sekalipun pembersihan belum berjalan.
- Simpan audit minimum selama 12 bulan kalender dari occurred_at dalam UTC, termasuk
  kunci permintaan. Sesudah itu jaminan pengenalan kunci berakhir. Lepas referensi objek
  yang terhapus tanpa menyimpan isi atau identitas eksternalnya. Bersihkan induk kosong
  bila tidak ada referensi. Permintaan penghapusan sah mendahului semua jadwal.
- Saat menghapus klien, tunggu pembatalan jadwal Facebook berhasil. Ambil kunci objek
  privat dalam transaksi yang sama sebelum FK terputus. Hapus objek
  hanya setelah commit. Jika transaksi batal, pertahankan data dan file laporan.
  Jika penghapusan objek gagal, pembersihan harian mencari objek yatim pada disk
  laporan dan memeriksa ulang referensinya. Bedakan pemutusan koneksi Meta,
  pembersihan konten publikasi dan penghapusan seluruh data klien. Selaraskan pemberitahuan
  privasi dan prosedur penghapusan sebelum melayani akun eksternal.

## Identitas versi dan preview

Saat Generate New Report, kunci laporan induk lalu periksa hak akses dan versi asal. Terima draf AI di draft_ready atau teks manual lengkap di awaiting_text. Untuk revisi, wajib memakai run versi terkini dan nomor asal yang sama. Bandingkan identitas sumber, periode, waktu ukur, bukti, teks ternormalisasi, layout_version dan template terurut dengan versi terkini. Abaikan ID permintaan, waktu simpan dan pelaku. Isi identik tidak menaikkan nomor dan tidak memicu pembuatan PDF. Kembalikan versi identik untuk pengiriman berulang yang sah. Bila run baru identik, tandai completed tanpa menyalin versi. Tolak perubahan jika isinya berbeda dan versi asalnya sudah tidak berlaku. Simpan perubahan, nomor versi terbaru, audit dan status dalam transaksi yang sama.

Ikat preview sesi pada versi pilihan, render_id dan nilai latest_version_no saat dibuka. Perubahan nomor versi terbaru membatalkan konfirmasi terbuka, termasuk pada tab lain. Pengguna boleh membuka kembali v1 meski versi terbaru sudah v2. Periksa nomor versi terbaru saat membuka, menyelesaikan, sebelum dan sesudah ekspor. Jangan mengubah nomor versi terbaru ketika pengguna memilih versi lama.

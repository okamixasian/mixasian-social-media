# Kontrak web dan interaksi pengguna

[Rencana](../plan.md) · [Data](../data-model.md) · [Integrasi](integrations.md)

## Batas akses

Rute internal memakai sesi web, proteksi CSRF untuk mutasi, pengikatan model bertingkat
dan pemeriksaan server. Nama rute dalam tabel adalah usulan, buat fungsi TypeScript lewat
Wayfinder. Jangan membuat API publik baru. Admin aktif dapat mengelola semua klien.
Team aktif hanya boleh mengolah klien yang sedang ditugaskan. Periksa akses untuk
permintaan penuh, parsial, latar, revisi dan file. Terapkan juga [daftar klien pilot](integrations.md#trigger-dan-batas-waktu-proses) pada setiap jalur. Abaikan pengecualian akses lokal
untuk hak laporan. Semua daftar, filter, jumlah dan properti bersama harus mengikuti aturan ini.

Gunakan kembali halaman Pengguna, Klien, Connect Meta serta penugasan yang ada.
Tambahkan pada formulir Admin pengubahan peran, penonaktifan, zona waktu dan konfirmasi
selisih penugasan. Pertahankan kontrak pemanggil lama, termasuk pembuatan pengguna
tanpa atribut laporan. Perubahan hak baru wajib memerlukan Admin sebenarnya.
Admin tidak boleh menaikkan kewenangan lewat data masukan yang tidak divalidasi.
Pengguna yang sudah tidak aktif harus keluar pada permintaan selanjutnya.

## Permukaan rute

Awalan `C` berarti `/clients/{client}/reports`. Awalan `V` berarti
`C/{report}/versions/{version}`. Pada URL gunakan kunci rekaman, tampilkan nomor
versi bisnis kepada pengguna. Seluruh ID wajib berada dalam rantai kepemilikan yang sama.

| Metode dan jalur                  | Nama                               | Masukan dan keluaran sukses                                                                                                                                                                |
| --------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| GET /reports                      | reports.index                      | Filter client, from, to, q, period, status, page. Daftar klien yang bisa diakses pengguna, laporan terakhir, proses aktif dan riwayat 20 kelompok per halaman. Filter hanya dalam cakupan. |
| GET C                             | clients.reports.index              | Filter q, period, status, page. Klien, zona, status lokal koneksi, tanggal dan pembanding, Kondisi Data, status proses terakhir. Perubahan tanggal tidak mengambil metrik.                 |
| POST C                            | clients.reports.store              | start_date, end_date, request_id. Gunakan aturan pengulangan di bawah. Redirect 303 ke proses asal atau proses baru.                                                                       |
| GET C/runs/{run}                  | clients.reports.runs.show          | Status, tahap, waktu, kondisi tiap sumber, kesalahan aman, tindakan sah dan versi hasil bila tersedia.                                                                                     |
| POST C/runs/{run}/retry-ai        | clients.reports.runs.retry-ai      | Hanya awaiting_text. Klaim satu percobaan dan redirect ke proses.                                                                                                                          |
| POST C/runs/{run}/cancel          | clients.reports.runs.cancel        | Hanya dari awaiting_text atau draft_ready setelah konfirmasi. Redirect 303 ke proses cancelled. Tolak jika status telah berubah. Versi sebelumnya tetap utuh.                              |
| POST C/runs/{run}/versions        | clients.reports.versions.store     | base_version_no, narrative, template. Generate New Report dari draf valid atau revisi sesuai run. Redirect 303 ke versi baru setelah validasi.                                             |
| GET V                             | clients.reports.versions.show      | Identitas, periode, sumber, batasan, narasi, bukti, status PDF dan tindakan. Versi lama dapat ditinjau dan diunduh tanpa revisi.                                                           |
| POST V/retry-pdf                  | clients.reports.versions.retry-pdf | Hanya PDF gagal pada versi pilihan yang masih berlaku. Kembalikan ke pending lalu redirect.                                                                                                |
| POST V/preview                    | clients.reports.versions.preview   | Setelah validasi, berikan preview_id, render_id, page_count dan waktu kedaluwarsa.                                                                                                         |
| GET V/preview/{preview}           | clients.reports.versions.inline    | Validasi sesi preview, lalu alirkan application/pdf inline dari disk privat.                                                                                                               |
| POST V/preview/{preview}/complete | clients.reports.versions.complete  | Setelah preview inline dibuka, terima render_id dan pages persis 1…N tanpa duplikat. Cocokkan dengan jumlah halaman dari server. Simpan konfirmasi dan balas 204.                          |
| POST V/download                   | clients.reports.versions.download  | preview_id, render_id dan format wajib (pdf atau docx). Validasi ulang lalu kirim lampiran privat. Catat format dan hasil.                                                                 |
| PATCH /users/{user}               | users.update                       | Admin mengubah data akun, role, is_active. Kirim hanya atribut diizinkan. Pertahankan PUT /users/{user}/clients untuk penugasan.                                                           |

Gunakan rute Laravel yang ada untuk status dan perubahan data klien, perluas formulir
dengan report_timezone. Hubungkan pengaturan zona ke pembuatan klien melalui koneksi.
Tidak ada endpoint status yang menjalankan pekerjaan atau menghubungi penyedia.

Di date picker, jelaskan bahwa laporan mencakup publikasi dari semua kanal
unggah di akun yang terhubung. Izinkan Generate meski daftar konten lokal kosong.
Jika klien tidak aktif, tolak Generate dan Generate ulang. Jika akun berubah saat
pengambilan, jelaskan alasan penghentian dan minta pengguna memeriksa pasangan
sebelum memulai lagi. Jangan menjalankan rekonsiliasi publikasi.

Pertahankan pesan kegagalan pembatalan jadwal pada formulir klien dan Meta.
Jika transaksi gagal, muat ulang status tersimpan. Jangan menandai klien terhapus,
mengakhiri proses laporan atau menghapus file berdasarkan perubahan yang batal.

## Pengulangan Generate

- Buat UUID baru hanya untuk tindakan Generate yang disengaja. Gunakan UUID yang sama
  saat mengirim ulang setelah koneksi putus. Periksa akses, klien dan tanggal sebelum
  memeriksa kunci. Jangan mempercayai identitas pelaku dari formulir.
- Ikuti [transaksi permintaan](../data-model.md#transisi-dan-konsistensi). Kunci yang
  sudah diterima tidak mengonsumsi kuota Generate baru. Bila proses telah dihapus atau tidak lagi berlaku,
  jawab 404 generik. Bila kunci dipakai oleh pelaku atau periode lain, tolak dengan
  konflik generik tanpa memberi tautan. Pengulangan tidak boleh memicu Meta atau AI.
- Sesudah pemeriksaan kunci, gabungkan permintaan baru jika sudah ada proses aktif.
  Periksa kesehatan pemicu dan kuota sebelum membuat proses baru. Kunci baru diperlukan
  untuk Generate ulang. Masa pengenalan mengikuti [retensi audit](../data-model.md#retensi-dan-penghapusan).

## Bentuk data

- **Periode** Tanggal lokal ISO YYYY-MM-DD, zona IANA, awal dan akhir pembanding,
  is_provisional dan waktu ukur ISO 8601 dengan offset. Tampilkan format Indonesia.
  Hitung preview rentang di server pada kunjungan parsial setelah kedua tanggal valid,
  lalu hitung ulang ketika Generate. Abaikan zona dan pembanding yang dikirim pemakai.
- **Status** run_id, report_id, state, stage, updated_at, sources, reason_code, actions,
  version_id opsional. Satu sumber menampilkan platform, periode, status, waktu terakhir,
  alasan dan langkah pemulihan. Jangan menampilkan persentase kemajuan rekaan.
- **Versi** version_no, parent_version_no, created_at, expires_at, author,
  summary, recommendations, metrics, formats, ranking, template, file_size, pdf_state, page_count, can_edit,
  can_preview, can_download. Tidak ada file_key, token, alamat unduhan publik atau
  respons mentah dari provider. Bentuk narasi mengikuti [kontrak bukti](integrations.md).
- **Riwayat** Satu entri per versi atau percobaan yang belum menghasilkan versi.
  Tampilkan klien, periode, status, nomor versi, waktu, pembuat, editor bila ada
  serta format dan hasil unduhan. Pengunduhan tidak menghasilkan status pengiriman WhatsApp.

## Preview, konflik dan kegagalan

1. Gunakan Inertia untuk halaman dan formulir. Saat status aktif, muat ulang hanya
   properti status setiap 3 detik. Hentikan pada awaiting_text, draft_ready, status terminal, berpindah klien atau halaman
   ditutup. Abaikan jawaban terlambat dengan identitas proses berbeda.
2. Gunakan permintaan biasa dengan sesi dan CSRF untuk kontrol preview serta file,
   sehingga respons biner tidak diproses sebagai halaman Inertia. Tampilkan halaman
   pertama dahulu. Lanjutkan halaman lain secara bertahap. Hitung halaman hanya setelah
   render berhasil, bukan setelah file selesai diambil. Kegagalan halaman tidak membuka
   unduhan. Tampilkan navigasi, nomor, teks dan tabel yang dapat diakses dengan keyboard.
3. Konfirmasi mencatat keberhasilan render yang dilaporkan PDF viewer untuk unduhan
   resmi. Server memeriksa pembukaan inline, kumpulan halaman dan ikatan sesi, tanpa
   menganggapnya bukti bahwa manusia membaca isi atau jaminan pencegahan salinan.
   Izinkan complete dan download untuk versi pilihan yang masih berlaku. Tanda sesi tidak dapat dipakai di akun
   atau sesi lain. Periksa kembali izin, kepemilikan, usia, versi, render_id dan bukti
   kelengkapan pada setiap unduhan PDF atau DOCX. Izinkan unduh ulang selama bukti masih sah.
4. Ketika ada perubahan lokal, matikan unduh, peringatkan saat keluar. Batal memulihkan
   teks dan mengaktifkan lagi hanya jika bukti masih sah. Simpan memeriksa versi asal
   dan validitas bukti. Teks yang belum dikirim hanya diketahui browser. Server hanya
   menerbitkan isi tersimpan yang sudah ditinjau. Gunakan nama file aman
   `Mixasian_Klien_2026-11-05_2026-11-12_v2.pdf` atau nama yang sama dengan ekstensi `.docx`.
5. Gunakan respons privat tanpa cache untuk halaman sensitif dan kedua format, larang penyimpanan
   di cache publik. Saat akses ditolak kosongkan data, lepaskan canvas dan URL objek.
   Periksa kembali saat halaman dipulihkan dari riwayat browser. Jangan menyimpan PDF, DOCX
   atau narasi di localStorage.

| Kondisi                                                                                                              | Respons dan tindakan                                                                                                                                      |
| -------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tidak masuk atau nonaktif                                                                                            | Sesi berakhir. Arahkan ke login atau 401 untuk permintaan data.                                                                                           |
| Klien di luar hak akses pengguna, versi milik laporan lain, akses dicabut atau kedaluwarsa                           | 404 generik tanpa identitas. Kontrol Admin tanpa hak mengembalikan 403.                                                                                   |
| Input salah, akun belum siap atau bukti lemah                                                                        | Form Inertia kembali dengan errors per kolom. Permintaan JSON menerima 422. Jangan memulai pengambilan.                                                   |
| Konfirmasi yang sudah tidak berlaku, halaman belum lengkap, token sesi yang sudah tidak berlaku atau keadaan berubah | 409 untuk kontrol JSON atau file. Pada formulir Inertia kembalikan kesalahan konflik. Tawarkan versi terbaru hanya untuk konflik revisi dengan akses sah. |
| Terlalu sering                                                                                                       | 429 dengan waktu tunggu. Batasi Generate baru dan coba AI per pengguna serta klien. Gabungkan klik ganda sebelum menghitung permintaan baru.              |
| Gagal Meta, AI, PDF atau DOCX                                                                                        | Tampilkan tahap, alasan aman dan tindakan yang tersedia. Pertahankan masukan serta bukti yang masih sah.                                                  |

### Pilihan format unduhan

Tampilkan **Unduh PDF** dan **Unduh DOCX** setelah preview PDF lengkap. Gunakan
satu konfirmasi untuk keduanya. Tolak format kosong atau di luar daftar dengan 422.
Server menentukan ekstensi dan Content-Type dari format yang divalidasi.

- `pdf` mengirim byte preview dengan `application/pdf`.
- `docx` mengirim dokumen yang dapat diedit dengan
  `application/vnd.openxmlformats-officedocument.wordprocessingml.document`.
  Periksa ulang semua syarat sebelum mengirim byte pertama, termasuk bila versi
  berubah selama ekspor. Jika pembuatan gagal, balas 500 tanpa lampiran, tampilkan
  pesan aman dan tawarkan Coba lagi untuk DOCX. PDF tetap dapat diunduh.

**Kriteria UI.** Keadaan memuat, kosong, gagal dan siap memiliki teks serta fokus jelas.
Gunakan pesan kosong U02, label naik/turun/stabil, sumber di samping editor dan nomor versi.
Tampilkan label Sementara, waktu dan zona di setiap halaman versi sementara termasuk sampul.

## Reports dan detail

Reports memerlukan klien aktif untuk Generate. GET /reports menyediakan daftar pilihan klien yang bisa diakses pengguna. Terapkan pembatasan akses sebelum pencarian, hitung jumlah dan pagination.

- q mencari nama klien, tanggal atau nomor versi. period memilih rentang tanggal yang sama persis dari kelompok laporan yang bisa diakses pengguna. Default All Periods dan All Statuses. Satu kelompok per klien dan rentang, satu View Report, daftar ringkas nomor versi dan waktu. Jangan pecah kelompok saat pagination.
- Urutan status kelompok mengikuti pekerjaan terakhir. Processing saat pengambilan data atau pembuatan PDF berlangsung. Needs Review untuk sumber gagal, draf menunggu tindakan atau pembuatan PDF gagal. Ready to Download untuk PDF siap, tetap wajib preview per sesi. No Report Yet untuk klien tanpa hasil atau proses. Pembatalan mengembalikan status versi sebelumnya bila ada. Riwayat versi siap tetap dapat dibuka selama proses baru.
- View Report membuka Overview untuk proses aktif atau hasil terakhir. Pertahankan konteks saat berpindah lima tab sesuai [desain](../../../docs/fitur-laporan/DESIGN.md#navigasi-reports). Tampilkan kegagalan di Overview. Modal Generate Report hanya mengirim kedua tanggal dan request_id ke POST C. Pada rentang yang sudah ada, konfirmasi Generate ulang.
- GET run menyediakan draft, evidence, template bawaan dan actions sesuai hak. Jangan tampilkan PDF lama sebagai hasil draf baru. Apply hanya mengubah tampilan kerja. Tanpa versi, tampilkan No PDF Generated dan arahkan ke Generate New Report. Nonaktifkan dua unduhan sampai semua halaman versi tersimpan tampil.
- POST versions.store mengikuti [aturan versi](../data-model.md#identitas-versi-dan-preview). Tolak bagian asing, berulang, hilang, wajib yang disembunyikan dan perubahan angka. Kembalikan kesalahan per bidang. Duplikat sah diarahkan ke versi yang sama dengan pesan tanpa perubahan. Perbarui pilihan versi, riwayat, ringkasan perubahan dan filter periode sesudah transaksi.
- Memilih versi historis membuka GET V dan preview baru. Cocokkan nomor versi terbaru saat konfirmasi dibuat dan saat menyajikan file. Jangan mensyaratkan nomor pilihan sama dengan nomor versi terbaru. Jangan gunakan bukti v2 untuk v1.

# Kontrak web dan interaksi pengguna

[Rencana](../plan.md) · [Data](../data-model.md) · [Integrasi](integrations.md)

## Batas akses

Rute internal memakai sesi web, proteksi CSRF untuk mutasi, pengikatan model bertingkat
dan pemeriksaan server. Nama rute dalam tabel adalah usulan, buat fungsi TypeScript lewat
Wayfinder. Jangan membuat API publik baru. Admin aktif dapat mengelola semua klien.
Team aktif hanya boleh mengolah klien yang sedang ditugaskan. Periksa akses untuk
permintaan penuh, parsial, latar, revisi dan berkas. Terapkan juga [daftar klien pilot](integrations.md#pemicu-dan-anggaran-proses) pada setiap jalur. Abaikan pengecualian akses lokal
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

| Metode dan jalur                  | Nama                               | Masukan dan keluaran sukses                                                                                                                                         |
| --------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET /reports                      | reports.index                      | Filter client, from, to, page. Daftar klien berhak, laporan terakhir, proses aktif dan riwayat 20 entri per halaman. Filter hanya dalam cakupan.                    |
| GET C                             | clients.reports.index              | Klien, zona, status lokal koneksi, tanggal dan pembanding, Kondisi Data, status proses terakhir. Perubahan tanggal tidak mengambil metrik.                          |
| POST C                            | clients.reports.store              | start_date, end_date, request_id. Gunakan aturan pengulangan di bawah. Redirect 303 ke proses asal atau proses baru.                                                |
| GET C/runs/{run}                  | clients.reports.runs.show          | Status, tahap, waktu, kondisi tiap sumber, kesalahan aman, tindakan sah dan versi hasil bila tersedia.                                                              |
| POST C/runs/{run}/retry-ai        | clients.reports.runs.retry-ai      | Hanya awaiting_text. Klaim satu percobaan dan redirect ke proses.                                                                                                   |
| POST C/runs/{run}/cancel          | clients.reports.runs.cancel        | Hanya dari awaiting_text setelah konfirmasi. Redirect 303 ke proses cancelled. Tolak jika status telah berubah. Versi sebelumnya tetap utuh.                        |
| POST C/runs/{run}/versions        | clients.reports.versions.store     | base_version_no, narrative. Draf manual atau revisi sesuai run. Redirect 303 ke versi baru setelah validasi.                                                        |
| GET V                             | clients.reports.versions.show      | Identitas, periode, sumber, batasan, narasi, bukti, status PDF dan tindakan. Versi lama hanya untuk penelusuran.                                                    |
| POST V/retry-pdf                  | clients.reports.versions.retry-pdf | Hanya PDF gagal pada versi terkini. Kembalikan ke pending lalu redirect.                                                                                            |
| POST V/preview                    | clients.reports.versions.preview   | Setelah validasi, berikan preview_id, render_id, page_count dan waktu kedaluwarsa.                                                                                  |
| GET V/preview/{preview}           | clients.reports.versions.inline    | Validasi sesi pratinjau, lalu alirkan application/pdf inline dari disk privat.                                                                                      |
| POST V/preview/{preview}/complete | clients.reports.versions.complete  | Setelah pratinjau inline dibuka, terima render_id dan pages persis 1…N tanpa duplikat. Cocokkan dengan jumlah halaman dari server. Simpan konfirmasi dan balas 204. |
| POST V/download                   | clients.reports.versions.download  | preview_id, render_id dan format wajib (pdf atau docx). Validasi ulang lalu kirim lampiran privat. Catat format dan hasil.                                          |
| PATCH /users/{user}               | users.update                       | Admin mengubah data akun, role, is_active. Kirim hanya atribut diizinkan. Pertahankan PUT /users/{user}/clients untuk penugasan.                                    |

Gunakan rute Laravel yang ada untuk status dan penyuntingan klien, perluas formulir
dengan report_timezone. Hubungkan pengaturan zona ke pembuatan klien melalui koneksi.
Tidak ada endpoint status yang menjalankan pekerjaan atau menghubungi penyedia.

Pada pemilih tanggal, jelaskan bahwa laporan mencakup publikasi dari semua kanal
unggah di akun yang terhubung. Izinkan Generate meski daftar konten lokal kosong.
Jika klien tidak aktif, tolak Generate dan Generate ulang. Jika akun berubah saat
pengambilan, jelaskan alasan penghentian dan minta pengguna memeriksa pasangan
sebelum memulai lagi. Jangan menjalankan rekonsiliasi publikasi.

Pertahankan pesan kegagalan pembatalan jadwal pada formulir klien dan Meta.
Jika transaksi gagal, muat ulang status tersimpan. Jangan menandai klien terhapus,
mengakhiri proses laporan atau menghapus berkas berdasarkan perubahan yang batal.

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
  Hitung pratinjau rentang di server pada kunjungan parsial setelah kedua tanggal valid,
  lalu hitung ulang ketika Generate. Abaikan zona dan pembanding yang dikirim pemakai.
- **Status** run_id, report_id, state, stage, updated_at, sources, reason_code, actions,
  version_id opsional. Satu sumber menampilkan platform, periode, status, waktu terakhir,
  alasan dan langkah pemulihan. Jangan menampilkan persentase kemajuan rekaan.
- **Versi** version_no, parent_version_no, created_at, expires_at, author,
  summary, recommendations, metrics, formats, ranking, pdf_state, page_count, can_edit,
  can_preview, can_download. Tidak ada file_key, token, alamat unduhan publik atau
  respons penyedia mentah. Bentuk narasi mengikuti [kontrak bukti](integrations.md).
- **Riwayat** Satu entri per versi atau percobaan yang belum menghasilkan versi.
  Tampilkan klien, periode, status, nomor versi, waktu, pembuat, penyunting bila ada
  serta format dan hasil unduhan. Pengunduhan tidak menghasilkan status pengiriman WhatsApp.

## Pratinjau, konflik dan kegagalan

1. Gunakan Inertia untuk halaman dan formulir. Saat status aktif, muat ulang hanya
   properti status setiap 3 detik. Hentikan ketika terminal, berpindah klien atau halaman
   ditutup. Abaikan jawaban terlambat dengan identitas proses berbeda.
2. Gunakan permintaan biasa dengan sesi dan CSRF untuk kontrol pratinjau serta berkas,
   sehingga respons biner tidak diproses sebagai halaman Inertia. Tampilkan halaman
   pertama dahulu. Lanjutkan halaman lain secara bertahap. Hitung halaman hanya setelah
   render berhasil, bukan setelah berkas selesai diambil. Kegagalan halaman tidak membuka
   unduhan. Tampilkan navigasi, nomor, teks dan tabel yang dapat diakses dengan papan ketik.
3. Konfirmasi mencatat keberhasilan render yang dilaporkan penampil untuk unduhan
   resmi. Server memeriksa pembukaan inline, kumpulan halaman dan ikatan sesi, tanpa
   menganggapnya bukti bahwa manusia membaca isi atau jaminan pencegahan salinan.
   Untuk pratinjau lama berikan akses baca selama belum kedaluwarsa. Endpoint complete
   dan download hanya menerima versi terkini. Tanda sesi tidak dapat dipakai di akun
   atau sesi lain. Periksa kembali izin, kepemilikan, usia, versi, render_id dan bukti
   kelengkapan pada setiap unduhan PDF atau DOCX. Izinkan unduh ulang selama bukti masih sah.
4. Ketika ada perubahan lokal, matikan unduh, peringatkan saat keluar. Batal memulihkan
   teks dan mengaktifkan lagi hanya jika bukti masih sah. Simpan memeriksa versi asal
   dan validitas bukti. Teks yang belum dikirim hanya diketahui browser. Server hanya
   menerbitkan isi tersimpan yang sudah ditinjau. Gunakan nama berkas aman
   `Mixasian_Klien_2026-11-05_2026-11-12_v2.pdf` atau nama yang sama dengan ekstensi `.docx`.
5. Gunakan respons privat tanpa cache untuk halaman sensitif dan kedua format, larang penyimpanan
   di cache publik. Saat akses ditolak kosongkan data, lepaskan canvas dan URL objek.
   Periksa kembali saat halaman dipulihkan dari riwayat browser. Jangan menyimpan PDF, DOCX
   atau narasi di localStorage.

| Kondisi                                                                   | Respons dan tindakan                                                                                                                                        |
| ------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tidak masuk atau nonaktif                                                 | Sesi berakhir. Arahkan ke login atau 401 untuk permintaan data.                                                                                             |
| Klien asing, versi salah induk, akses dicabut atau kedaluwarsa            | 404 generik tanpa identitas. Kontrol Admin tanpa hak mengembalikan 403.                                                                                     |
| Input salah, akun belum siap atau bukti lemah                             | Form Inertia kembali dengan errors per kolom. Permintaan JSON menerima 422. Jangan memulai pengambilan.                                                     |
| Versi usang, halaman belum lengkap, tanda sesi usang atau keadaan berubah | 409 untuk kontrol JSON atau berkas. Pada formulir Inertia kembalikan kesalahan konflik. Tawarkan versi terbaru hanya untuk konflik revisi dengan akses sah. |
| Terlalu sering                                                            | 429 dengan waktu tunggu. Batasi Generate baru dan coba AI per pengguna serta klien. Gabungkan klik ganda sebelum menghitung permintaan baru.                |
| Gagal Meta, AI, PDF atau DOCX                                             | Tampilkan tahap, alasan aman dan tindakan yang tersedia. Pertahankan masukan serta bukti yang masih sah.                                                    |

### Pilihan format unduhan

Tampilkan **Unduh PDF** dan **Unduh DOCX** setelah pratinjau PDF lengkap. Gunakan
satu konfirmasi untuk keduanya. Tolak format kosong atau di luar daftar dengan 422.
Server menentukan ekstensi dan Content-Type dari format yang divalidasi.

- `pdf` mengirim byte pratinjau dengan `application/pdf`.
- `docx` mengirim dokumen yang dapat disunting dengan
  `application/vnd.openxmlformats-officedocument.wordprocessingml.document`.
  Periksa ulang semua syarat sebelum mengirim byte pertama, termasuk bila versi
  berubah selama ekspor. Jika pembuatan gagal, balas 500 tanpa lampiran, tampilkan
  pesan aman dan tawarkan Coba lagi untuk DOCX. PDF tetap dapat diunduh.

**Kriteria UI.** Keadaan memuat, kosong, gagal dan siap memiliki teks serta fokus jelas.
Gunakan pesan kosong U02, label naik/turun/stabil, sumber di samping editor dan nomor versi.
Tampilkan label Sementara, waktu dan zona di setiap halaman versi sementara termasuk sampul.

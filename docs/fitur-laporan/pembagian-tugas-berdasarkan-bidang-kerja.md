# Pembagian tugas laporan berdasarkan bidang kerja

Kedua developer mengerjakan backend Laravel dan frontend React. A fokus pada data dan keamanan, sedangkan B fokus pada tampilan dan ekspor laporan. Jika masing-masing ingin menangani fitur dari awal sampai akhir, lihat [pembagian berdasarkan fitur](pembagian-tugas-berdasarkan-fitur.md).

- **Developer A (50 tugas)** mengambil data dari Meta, menghitung metrik, menyiapkan analisis AI, dan memeriksa siapa yang boleh melihat atau mengunduh laporan.
- **Developer B (43 tugas)** membuat halaman laporan, editor narasi, editor template, riwayat versi, serta file PDF dan DOCX.

Buat estimasi waktu setelah B menguji pembuatan dokumen (T003) dan A memeriksa data yang tersedia dari Meta (T004). Jumlah tugas saja belum cukup untuk memperkirakan beban kerja. Misalnya, T075 mencakup pembuatan PDF sekaligus DOCX.

## Pembagian tugas per fase

Lihat [daftar tugas](../../specs/001-generate-reports/tasks.md) untuk petunjuk teknis dan catat progres di sana. Setiap tugas punya satu penanggung jawab. Rekan satu tim melakukan code review dan mencoba satu skenario dari sisi pengguna. Sebagai contoh, T018–T020 mencakup T018, T019, dan T020.

| Fase                   | Developer A                                  | Developer B                                       | Hasil yang perlu diperiksa                                                                                                                                                                                        |
| ---------------------- | -------------------------------------------- | ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Persiapan           | T001, T004–T005                              | T002–T003, T006                                   | A memeriksa konfigurasi dan data Meta. B menguji dokumen panjang dan penyimpanan file di lokasi yang hanya bisa diakses pengguna berwenang. Tunggu persetujuan sebelum memasang paket.                            |
| 2. Fondasi             | T007, T009–T012, T015–T017                   | T008, T013–T014, T018–T020                        | A menyiapkan tabel untuk hak akses, laporan, status proses, dan publikasi. B menyiapkan tabel versi, catatan aktivitas, dan data uji. Pastikan data tiap klien terpisah dan log bebas dari informasi rahasia.     |
| 3. Akses klien         | T021, T023–T027, T031, T033                  | T022, T028–T030, T032                             | A mengatur hak pengguna dan koneksi klien. B menampilkan daftar klien yang ditangani tiap pengguna dan daftar laporan. Cabut akses saat halaman terbuka dan pastikan pengguna tidak bisa membuka kembali laporan. |
| 4. Generate Report     | T034, T036–T039, T041–T045, T050, T052       | T035, T040, T046–T049, T051                       | A mengambil data Meta dan menampilkan kondisi tiap sumber. B memvalidasi input pengguna, menghubungkan halaman ke backend, dan memperbarui status. Pastikan klik ganda hanya memulai satu proses.                 |
| 5. Analisis dan draf   | T053, T055, T057–T058, T061–T062, T065, T068 | T054, T056, T059–T060, T063–T064, T066–T067       | A menghitung metrik dan peringkat, lalu meminta analisis AI. B memeriksa narasi dan menyediakan editor di halaman detail. Jika AI gagal, pastikan Superadmin dan Strategist bisa menulis narasi secara manual.    |
| 6. Preview dan unduhan | T070, T072, T076, T078–T079, T082            | T069, T071, T073–T075, T077, T080–T081, T083–T084 | B membuat editor template, riwayat versi, PDF viewer, serta fitur ekspor PDF dan DOCX. A menjalankan proses render PDF dan memeriksa izin sebelum mengirim file. Uji kegagalan PDF dan DOCX secara terpisah.      |
| 7. Validasi rilis      | T085, T087–T089, T092                        | T086, T090–T091, T093                             | A memeriksa masa simpan, penghapusan data, jadwal proses, dan kecocokan angka dengan Meta. B menguji alur pengguna, privasi, aksesibilitas, dan kecepatan aplikasi.                                               |

## Kapan A dan B bisa bekerja bersamaan?

Ikuti [urutan kerja](../../specs/001-generate-reports/tasks.md#parallel-opportunities) dari T001 sampai T093. Setelah tugas di kolom pertama selesai, A dan B bisa mulai mengerjakan bagian masing-masing. Tunggu sampai keduanya selesai sebelum melanjutkan ke tugas berikutnya. Jalankan pengujian yang memakai database atau sesi yang sama secara bergantian.

Contohnya, setelah struktur data laporan siap di T064, A bisa membuat tabel metrik (T065) sementara B membuat editor narasi (T066).

| Tugas yang harus selesai | Developer A            | Developer B |
| ------------------------ | ---------------------- | ----------- |
| T002                     | T004                   | T003        |
| T006                     | T007                   | T008        |
| T014                     | T015, T016, T017       | T018, T019  |
| T020                     | T021, T023             | T022        |
| T029                     | T031                   | T030, T032  |
| T033                     | T034, T036, T037, T038 | T035        |
| T044                     | T045                   | T046        |
| T048                     | T050                   | T049        |
| T052                     | T053, T055             | T054, T056  |
| T064                     | T065                   | T066        |
| T068                     | T070, T072             | T069, T071  |
| T080                     | T082                   | T081        |
| T084                     | T085                   | T086        |

## Koordinasi antara A dan B

1. **Data uji.** Setelah T014, cocokkan hubungan antartabel dengan [model data](../../specs/001-generate-reports/data-model.md). B menyiapkan data uji di T020. A memakainya untuk memastikan setiap pengguna hanya melihat klien yang boleh diakses.
2. **Data Meta.** A memberikan empat contoh respons sesuai [kontrak integrasi](../../specs/001-generate-reports/contracts/integrations.md). Sertakan contoh data lengkap, sebagian, kosong, dan gagal diambil. B mendefinisikan struktur data di `report.ts` sesuai [kontrak web](../../specs/001-generate-reports/contracts/web.md). A memakai struktur yang sama untuk panel Kondisi Data dan tabel metrik.
3. **Draf laporan.** A memberi status `draft_ready` jika narasi AI lolos pemeriksaan. Jika pengguna perlu menulis sendiri, A memberi status `awaiting_text` dan menyediakan data acuan. B menyimpan versi saat pengguna memilih **Generate New Report**. Pastikan dua klik tidak membuat dua versi dan revisi dari tab lama tidak menimpa versi terbaru.
4. **Dokumen.** B membuat `ReportDocument`, `ReportPdf`, dan `ReportDocx` di T073–T075. A menjalankan proses render PDF melalui `AdvanceReport.php` di T076. Setelah B menyelesaikan PDF viewer (T081) dan A menyelesaikan pemeriksaan sesi (T082), B menghubungkan keduanya di T083.

Untuk `routes/web.php`, ikuti urutan **A** (T026) → **B** (T029, T046, T047, T063, T067) → **A** (T076 dan T079). Sebelum T079, tunggu B menyelesaikan pengelolaan versi di T077.

Gabungkan perubahan rekan sebelum mengedit file yang sama. Jika format data berubah, sepakati dulu contoh respons untuk kondisi sukses dan gagal.

## Pengujian bersama sebelum rilis

| Yang diuji                                   | Langkah dan hasil yang diharapkan                                                                                                                                                                                                                                                                                        |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Akses dicabut                                | Hapus pengguna dari daftar tim klien saat laporan masih terbuka. Pastikan laporan hilang dari hasil pencarian dan tautan lama tidak bisa dibuka. Ulangi dengan akun yang dinonaktifkan.                                                                                                                                  |
| Klien belum pernah mengunggah lewat Mixasian | Pilih rentang tanggal yang mencakup konten yang dipublikasikan langsung di Facebook atau Instagram maupun lewat aplikasi lain. Pastikan setiap postingan yang bisa diakses lewat Meta dihitung sekali berdasarkan waktu terbit di zona waktu klien. Cocokkan tanggal dan periode pembanding di layar dengan isi dokumen. |
| Data iklan tidak tersedia                    | Tampilkan N/A beserta alasannya. Pastikan peringkat organik tetap tampil. Jangan gunakan tayangan total untuk menggantikan tayangan organik atau berbayar. Jika data utama salah satu platform gagal diambil, nonaktifkan unduhan PDF dan DOCX.                                                                          |
| AI gagal                                     | Tulis satu ringkasan per platform dan tepat tiga rekomendasi yang didukung data. Simpan sebagai v1. Pastikan aplikasi tidak memanggil Meta atau AI lagi saat pengguna menyimpan versi, membuka preview PDF, atau mengunduh file.                                                                                         |
| Susunan laporan berubah                      | Uji Reset, Batal, dan Apply. Simpan perubahan sebagai v2. Periksa urutan bagian dan isi PDF serta DOCX. Jumlah halaman boleh berbeda. Jika pembuatan DOCX gagal, PDF tetap bisa diunduh.                                                                                                                                 |
| v1 masih terbuka setelah v2 disimpan         | Pastikan unduhan dari tab lama ditolak. Pilih v1 dari riwayat, lalu buka semua halaman di preview PDF. Pastikan pengguna bisa mengunduh PDF dan DOCX versi v1. Di aplikasi, v1 hanya bisa dibaca. Periksa masa simpan 12 bulan untuk setiap versi.                                                                       |

B menjalankan skenario U01–U26 pada T086. A dan B menguji U27–U32 pada T091. Ikuti [panduan pengujian](../../specs/001-generate-reports/quickstart.md) dan [panduan desain](DESIGN.md#navigasi-reports) untuk memeriksa lima tab, tema terang dan gelap, tiga ukuran layar, serta navigasi dengan keyboard.

**Uji dua request bersamaan (T038).** Minta persetujuan khusus sebelum menjalankan tes ini. Gunakan dua koneksi ke satu database khusus pengujian agar keduanya bisa membaca data yang sama. SQLite `:memory:` tidak cocok untuk skenario ini.

**Keputusan rilis.** A mencocokkan angka laporan dengan Meta pada akun uji yang diizinkan (T092). B menjalankan CI (T093). Jika izin untuk menguji akun Meta belum tersedia, lanjutkan pengujian lokal dan CI. Tunda rilis ke klien sampai hasil verifikasi Meta (T092) tersedia dan tim sudah memeriksa [kriteria SC-01 sampai SC-08](../../specs/001-generate-reports/spec.md).

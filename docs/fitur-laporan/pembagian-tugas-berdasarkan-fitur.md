# Pembagian tugas laporan berdasarkan fitur

Setiap developer bertanggung jawab atas backend Laravel, frontend React, dan pengujian untuk fitur yang ia tangani. Jika tim ingin membagi pekerjaan sesuai keahlian, lihat [pembagian berdasarkan bidang kerja](pembagian-tugas-berdasarkan-bidang-kerja.md).

- **Developer A (47 tugas)** menangani akses klien, pemilihan tanggal, perhitungan metrik, riwayat versi, dan unduhan.
- **Developer B (46 tugas)** menangani akun pengguna, pengambilan data Meta, analisis AI, editor laporan, preview PDF, dan pembuatan file PDF serta DOCX.

## Tanggung jawab developer A

| Fitur                    | Backend (Laravel)                                                                                                                                        | Frontend (React)                                                                                               |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Akses klien              | Periksa penugasan, zona waktu, dan akun Meta yang terhubung.                                                                                             | Buat pengaturan klien, sidebar, dan daftar laporan.                                                            |
| Pembuatan laporan        | Periksa tanggal, tentukan periode pembanding, dan cegah dua proses untuk permintaan yang sama.                                                           | Sediakan pilihan klien, rentang tanggal, dan filter. Tampilkan status proses.                                  |
| Performa akun dan konten | Hitung metrik, jumlah sampel, dan peringkat organik serta iklan secara terpisah.                                                                         | Tampilkan data acuan, perbandingan periode, dan peringkat tiap platform.                                       |
| Riwayat dan unduhan      | Pastikan pengguna masih punya akses dan sudah melihat seluruh halaman di preview PDF sebelum mengirim file. Hapus versi yang sudah melewati masa simpan. | Buat daftar dan filter versi. Aktifkan unduhan setelah semua halaman versi yang dipilih tampil di preview PDF. |

## Tanggung jawab developer B

| Fitur                  | Backend (Laravel)                                                                                             | Frontend (React)                                                                                                     |
| ---------------------- | ------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Pengguna dan penugasan | Periksa status akun saat masuk dan simpan perubahan peran serta penugasan.                                    | Tampilkan perubahan hak akses dan minta konfirmasi sebelum mencabutnya.                                              |
| Data Meta              | Ambil data dari Meta sampai halaman terakhir. Catat bagian yang gagal dan lanjutkan proses jika memungkinkan. | Tampilkan status tiap platform, penyebab kegagalan, dan cara memperbaikinya di panel Kondisi Data.                   |
| Narasi dan revisi      | Minta analisis AI, cocokkan setiap klaim dengan data acuan, dan simpan versi baru jika ada perubahan.         | Buat lima tab detail laporan. Sediakan editor manual dan tombol untuk mencoba AI lagi.                               |
| Template dan dokumen   | Buat PDF dengan akses terbatas dan DOCX yang bisa diedit dari versi laporan yang sama.                        | Sediakan kontrol untuk mengurutkan dan menyembunyikan bagian laporan. Tambahkan PDF viewer dan panel informasi file. |

## Pembagian tugas per fase

Lihat [daftar tugas](../../specs/001-generate-reports/tasks.md) untuk petunjuk teknis dan catat progres di sana. Setiap tugas punya satu penanggung jawab. Rekan satu tim melakukan code review dan mencoba satu skenario dari sisi pengguna. Sebagai contoh, T018–T020 mencakup T018, T019, dan T020.

| Fase                   | Developer A                                      | Developer B                            |
| ---------------------- | ------------------------------------------------ | -------------------------------------- |
| 1. Persiapan           | T001, T004–T005                                  | T002–T003, T006                        |
| 2. Fondasi             | T007, T009–T010, T012, T015, T017, T020          | T008, T011, T013–T014, T016, T018–T019 |
| 3. Akses klien         | T022–T024, T027–T029, T031–T033                  | T021, T025–T026, T030                  |
| 4. Generate Report     | T034–T035, T038–T041, T045, T047–T049, T051–T052 | T036–T037, T042–T044, T046, T050       |
| 5. Analisis dan draf   | T053, T057–T058, T064–T065, T068                 | T054–T056, T059–T063, T066–T067        |
| 6. Preview dan unduhan | T070, T072, T078–T080, T082                      | T069, T071, T073–T077, T081, T083–T084 |
| 7. Validasi rilis      | T085, T087–T088, T092                            | T086, T089–T091, T093                  |

## Kapan A dan B bisa bekerja bersamaan?

Ikuti [urutan kerja](../../specs/001-generate-reports/tasks.md#parallel-opportunities) dari T001 sampai T093. Setelah tugas di kolom pertama selesai, A dan B bisa mulai mengerjakan bagian masing-masing. Tunggu sampai keduanya selesai sebelum melanjutkan ke tugas berikutnya. Jalankan pengujian yang memakai database atau sesi yang sama secara bergantian.

Contohnya, setelah struktur data laporan siap di T064, A bisa membuat tabel metrik (T065) sementara B membuat editor narasi (T066).

| Tugas yang harus selesai | Developer A     | Developer B     |
| ------------------------ | --------------- | --------------- |
| T002                     | T004            | T003            |
| T006                     | T007            | T008            |
| T014                     | T015, T017      | T016, T018–T019 |
| T020                     | T022–T023       | T021            |
| T029                     | T031–T032       | T030            |
| T033                     | T034–T035, T038 | T036–T037       |
| T044                     | T045            | T046            |
| T048                     | T049            | T050            |
| T052                     | T053            | T054–T056       |
| T064                     | T065            | T066            |
| T068                     | T070, T072      | T069, T071      |
| T080                     | T082            | T081            |
| T084                     | T085            | T086            |

## Koordinasi antara A dan B

1. **Penugasan klien.** B menyimpan perubahan penugasan. A memeriksa hak akses terbaru saat pengguna mencari klien atau membuka laporan lewat tautan langsung. Gunakan data uji T020 untuk memastikan kedua jalur menerapkan izin yang sama.
2. **Status pengambilan data.** A mengirim permintaan pembuatan laporan. B memperbarui status proses dan membuat panel Kondisi Data (T050). A memasang panel itu pada halaman laporan (T051). Uji data lengkap, sebagian, kosong, dan gagal diambil sesuai [kontrak web](../../specs/001-generate-reports/contracts/web.md).
3. **Angka dan narasi.** B menyerahkan daftar publikasi tanpa duplikat beserta waktu terbit dan sumbernya. A menghitung metrik untuk kedua periode dan menyiapkan struktur data di `report.ts`. B memakai angka yang sama untuk analisis AI dan editor manual sesuai [kontrak integrasi](../../specs/001-generate-reports/contracts/integrations.md). Setelah perubahan A di T051 digabungkan, B menggabungkan tabel dan editor di `show.tsx` pada T067.
4. **Preview dan unduhan.** B membuat PDF viewer (T081) yang mencatat setiap halaman yang berhasil ditampilkan. A memastikan semua halaman berasal dari file, versi, dan sesi pengguna yang sama (T082). B menghubungkan keduanya di T083. A memeriksa ulang izin sebelum mengirim PDF atau DOCX.

Ikuti urutan berikut saat mengedit file yang sama.

- `routes/web.php` — B (T026) → A (T029) → B (T046) → A (T047) → B (T063, T067, T076) → A (T079).
- `routes/console.php` — A (T045 dan T088) → B (T089).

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

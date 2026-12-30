# Pembagian tugas Generate Reports untuk dua pengembang

Kedua pengembang perlu bisa bekerja di Laravel dan React. Gunakan [tasks.md](../../specs/001-generate-reports/tasks.md) untuk detail berkas, urutan pengerjaan dan status tugas. Setiap tugas memiliki satu penanggung jawab. Rekannya meninjau perubahan dan menguji hasil integrasi.

| Penanggung jawab | Fokus                                                                      | Jumlah |
| ---------------- | -------------------------------------------------------------------------- | -----: |
| Pengembang A     | Hak akses, sumber Meta, perhitungan, AI, proses latar dan keamanan unduhan |     50 |
| Pengembang B     | Alur pengguna, penyuntingan, versi laporan, template, PDF dan DOCX         |     43 |

A bertanggung jawab atas kebenaran angka dan siapa yang dapat mengaksesnya. B memastikan isi yang disunting, ditinjau dan diunduh konsisten. Jumlah tugas berbeda karena T075 mencakup dua format dokumen dan T083 menggabungkan editor, riwayat serta pratinjau. Sepakati estimasi setelah uji kelayakan T003 dan T004.

## Pembagian per fase

| Fase                     | Pengembang A                                 | Pengembang B                                      | Hasil yang diperiksa bersama                                                                                                                                                                                               |
| ------------------------ | -------------------------------------------- | ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Persiapan             | T001, T004–T005                              | T002–T003, T006                                   | A memeriksa lingkungan, bukti Meta dan konfigurasi. B menguji PDF panjang, DOCX yang bisa disunting dan penyimpanan privat. Pasang paket hanya setelah disetujui.                                                          |
| 2. Fondasi               | T007, T009–T012, T015–T017                   | T008, T013–T014, T018–T020                        | A menyiapkan skema akses, laporan, proses dan publikasi. B menyiapkan versi, audit dan data uji bersama. Periksa relasi lintas klien serta penyensoran log.                                                                |
| 3. Akses klien           | T021, T023–T027, T031, T033                  | T022, T028–T030, T032                             | A mengerjakan otorisasi, pengguna dan pengaturan klien. B menghubungkan data halaman, kontrol penugasan, sidebar dan daftar Reports. Cabut akses saat halaman terbuka dan pastikan data tidak lagi tersedia.               |
| 4. Generate Report       | T034, T036–T039, T041–T045, T050, T052       | T035, T040, T046–T049, T051                       | A menangani periode, pembacaan Meta, pencegahan proses ganda, pemroses latar dan panel Kondisi Data. B mengerjakan validasi permintaan, pemicu HTTP, rute, modal tanggal, filter dan pembaruan status.                     |
| 5. Analisis dan draf     | T053, T055, T057–T058, T061–T062, T065, T068 | T054, T056, T059–T060, T063–T064, T066–T067       | A menghitung metrik dan peringkat, memanggil AI dan menampilkan bukti. B memvalidasi narasi, menyusun lima tab dan menyimpan versi. Saat AI gagal, kedua peran dapat menyelesaikan draf secara manual.                     |
| 6. Pratinjau dan unduhan | T070, T072, T076, T078–T079, T082            | T069, T071, T073–T075, T077, T080–T081, T083–T084 | A menghubungkan antrean cetak, sesi pratinjau, pemeriksaan akses dan pengiriman berkas. B mengerjakan editor template, revisi, riwayat, PDF, DOCX dan penampil PDF. Uji konfirmasi lintas versi dan kegagalan tiap format. |
| 7. Validasi rilis        | T085, T087–T089, T092                        | T086, T090–T091, T093                             | A menguji retensi, pembersihan, pemicu dan pembuktian metrik Meta. B menguji perjalanan pengguna, privasi, aksesibilitas, kinerja dan CI. Keduanya memeriksa bukti sebelum rilis.                                          |

## Pekerjaan paralel

Ikuti urutan T001 sampai T093. Untuk setiap baris di bawah, kedua orang dapat mulai setelah prasyarat selesai. Tunggu hasil kedua kolom sebelum melanjutkan. Jalankan tes yang memakai database atau sesi yang sama secara bergantian.

| Setelah | Pengembang A           | Pengembang B |
| ------- | ---------------------- | ------------ |
| T002    | T004                   | T003         |
| T006    | T007                   | T008         |
| T014    | T015, T016, T017       | T018, T019   |
| T020    | T021, T023             | T022         |
| T029    | T031                   | T030, T032   |
| T033    | T034, T036, T037, T038 | T035         |
| T044    | T045                   | T046         |
| T048    | T050                   | T049         |
| T052    | T053, T055             | T054, T056   |
| T064    | T065                   | T066         |
| T068    | T070, T072             | T069, T071   |
| T080    | T082                   | T081         |
| T084    | T085                   | T086         |

Saat menunggu dependensi, tinjau perubahan rekan atau siapkan contoh kasus uji dari [quickstart](../../specs/001-generate-reports/quickstart.md).

## Serah terima dan berkas bersama

1. **Fondasi dan akses.** Setelah T014, cocokkan hubungan laporan, proses, publikasi, versi dan audit dengan [model data](../../specs/001-generate-reports/data-model.md). B menyediakan data uji T020 untuk kedua orang. A memeriksa penugasan dan isolasi klien.
2. **Pengambilan dan tampilan data.** A menyerahkan contoh hasil lengkap, parsial, kosong dan gagal sesuai [kontrak integrasi](../../specs/001-generate-reports/contracts/integrations.md). B memetakan hasil ke `report.ts` dan halaman Reports sesuai [kontrak web](../../specs/001-generate-reports/contracts/web.md). A memakai tipe yang sama untuk panel sumber dan tabel bukti.
3. **Draf dan versi.** A menyerahkan draf AI valid dalam status `draft_ready` atau bukti untuk jalur manual dalam `awaiting_text`. B menyimpan versi hanya saat pengguna memilih Generate New Report. Uji dua klik serentak dan penolakan revisi usang sebelum menghubungkan cetak.
4. **Cetak dan unduhan.** B menyelesaikan `ReportDocument`, `ReportPdf` dan `ReportDocx` pada T073–T075. A menghubungkan cetak melalui `AdvanceReport.php` di T076. B menyelesaikan rute versi di T077, lalu A menambahkan rute berkas di `routes/web.php` pada T079. B mengintegrasikan penampil T081 dengan kontrol sesi T082 milik A di T083.

B memegang perubahan `routes/web.php` sampai T077. A meninjau otorisasi sebelum penggabungan. Hindari menyunting berkas yang sama bersamaan. Jika kontrak berubah, sepakati contoh respons dan uji kegagalannya sebelum memperbarui kedua sisi.

## Uji penerimaan bersama

| Skenario                              | Pemeriksaan A                                                                                                                                      | Pemeriksaan B                                                                                                        |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Riwayat unggahan Mixasian kosong      | Ambil semua publikasi Meta yang terbaca dalam tanggal lokal pilihan, termasuk unggahan langsung dan pihak ketiga. Hitung ID yang sama sekali saja. | Pastikan laporan tetap dapat dibuat. Periksa batas tanggal, zona dan pembanding di layar serta berkas.               |
| Izin Ads hilang atau data utama gagal | Pisahkan Top 3 Organik dan Ads. Bedakan izin iklan terbatas dari halaman publikasi wajib yang gagal.                                               | Tampilkan Ads N/A dengan alasan jika hanya data iklan yang kurang. Tahan kedua unduhan jika sumber wajib gagal.      |
| AI gagal dan template diubah          | Pastikan penyimpanan, pratinjau dan ekspor tidak memanggil Meta atau AI lagi.                                                                      | Lengkapi dua ringkasan dan tiga rekomendasi berbukti. Uji Reset, Batal, Apply dan urutan bagian pada PDF serta DOCX. |
| v2 terbit saat v1 masih terbuka       | Tolak konfirmasi usang, bukti silang dan akses yang dicabut. Uji kedaluwarsa tiap versi setelah 12 bulan.                                          | Buka ulang v1 lewat riwayat, tampilkan seluruh halaman dan unduh kedua format v1. Pastikan v1 tidak bisa disunting.  |

Gunakan [panduan desain](DESIGN.md#navigasi-reports) untuk memeriksa lima tab, dua tema, keyboard dan tiga ukuran layar. T086 mencakup U01–U26. B melengkapi U27–U32 melalui T091 bersama A. Periksa seluruh [kriteria SC-01 sampai SC-08](../../specs/001-generate-reports/spec.md) sebelum menyatakan fitur siap.

**Batas pengujian.** T038 memerlukan dua koneksi ke database uji persisten yang terisolasi dan persetujuan terpisah. SQLite di memori tidak membuktikan konkurensi tersebut. Jika izin pilot Meta belum tersedia, lanjutkan pengujian lokal dan CI T093. Tunda rilis eksternal sampai A melengkapi bukti T092 dan kedua pengembang memeriksa hasilnya.

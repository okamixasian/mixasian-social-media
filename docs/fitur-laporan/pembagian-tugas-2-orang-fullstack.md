# Generate Reports · Pembagian kerja dua pengembang full-stack

Kedua pengembang mengerjakan Laravel, React dan pengujian untuk alur yang mereka pegang. Gunakan versi ini sebagai alternatif [pembagian pertama](pembagian-tugas-2-orang.md). Pilih satu pembagian untuk tim dan catat progres di [tasks.md](../../specs/001-generate-reports/tasks.md).

- **Pengembang A · 47 tugas.** Pengguna memilih klien dan tanggal, melihat angka serta bukti, lalu menemukan dan mengunduh versi yang diinginkan.
- **Pengembang B · 46 tugas.** Admin mengatur pengguna. Tim memeriksa kondisi sumber, menyusun narasi, mengatur template dan meninjau dokumen yang dihasilkan.

## Siapa mengerjakan apa?

| Alur                         | Backend Laravel                                                         | Frontend React                                                   | Uji utama                                                                                                  |
| ---------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| A · Klien dan akses          | Kebijakan akses, cakupan klien, zona waktu dan pasangan akun Meta       | Pengaturan klien, koneksi Meta, sidebar dan daftar Reports       | Cabut penugasan saat laporan terbuka. Pastikan daftar dan akses langsung ikut tertutup.                    |
| A · Periode dan pengajuan    | Validasi tanggal, pembanding, pencegahan proses ganda dan rute Generate | Modal tanggal, pilihan klien, filter dan pembaruan status        | Dua klik pada rentang sama mengarah ke satu proses. Mengganti tanggal tidak memanggil Meta.                |
| A · Performa akun dan konten | Perhitungan metrik, ukuran sampel, kelayakan Organik dan Ads            | Tabel bukti, perbandingan periode dan peringkat per platform     | Bedakan nol dari N/A. Jangan mengganti tayangan organik atau berbayar dengan Total.                        |
| A · Riwayat dan unduhan      | Riwayat berizin, validasi sesi, pengiriman berkas dan retensi           | Filter riwayat, daftar versi dan kontrol sesi unduhan            | Tolak bukti lintas versi. Izinkan unduh v1 setelah pratinjau ulang yang sah.                               |
| B · Pengguna dan penugasan   | Status akun, autentikasi dan transaksi perubahan peran                  | Form pengguna, pratinjau perubahan dan konfirmasi pencabutan     | Pastikan akun nonaktif tidak bisa melanjutkan sesi.                                                        |
| B · Pengambilan data         | Pembaca Meta, paginasi, pemroses latar dan pemulihan                    | Panel Kondisi Data per platform beserta alasan dan tindakan      | Ambil unggahan langsung dan pihak ketiga meski daftar lokal kosong. Tahan ekspor saat halaman wajib gagal. |
| B · Narasi dan revisi        | Analisis AI, pemeriksaan bukti dan penyimpanan versi                    | Lima tab detail, editor narasi, jalur manual dan pemulihan AI    | Uji dua ringkasan, tepat tiga rekomendasi, penyimpanan identik dan konflik revisi.                         |
| B · Template dan dokumen     | Penyusun dokumen, render PDF privat dan ekspor DOCX                     | Pengurutan bagian, visibilitas, penampil PDF dan panel informasi | Bandingkan susunan dan isi kedua format. Kegagalan DOCX tetap memungkinkan unduhan PDF.                    |

## Pemilik tugas per fase

Setiap ID memiliki satu penanggung jawab. Rekannya meninjau perubahan dan menjalankan satu skenario dari sisi pengguna. Jumlah tugas hampir sama, tetapi waktu pengerjaan dapat berbeda. Tinjau kembali beban setelah uji dokumen T003 dan pemeriksaan data Meta T004.

| Fase                     | Pengembang A                                     | Pengembang B                           |
| ------------------------ | ------------------------------------------------ | -------------------------------------- |
| 1. Persiapan             | T001, T004–T005                                  | T002–T003, T006                        |
| 2. Fondasi               | T007, T009–T010, T012, T015, T017, T020          | T008, T011, T013–T014, T016, T018–T019 |
| 3. Akses klien           | T022–T024, T027–T029, T031–T033                  | T021, T025–T026, T030                  |
| 4. Generate Report       | T034–T035, T038–T041, T045, T047–T049, T051–T052 | T036–T037, T042–T044, T046, T050       |
| 5. Analisis dan draf     | T053, T057–T058, T064–T065, T068                 | T054–T056, T059–T063, T066–T067        |
| 6. Pratinjau dan unduhan | T070, T072, T078–T080, T082                      | T069, T071, T073–T077, T081, T083–T084 |
| 7. Validasi rilis        | T085, T087–T088, T092                            | T086, T089–T091, T093                  |

## Kapan bisa bekerja paralel?

Ikuti urutan dan dependensi di [tasks.md](../../specs/001-generate-reports/tasks.md#parallel-opportunities). Setiap baris berikut menunjukkan pekerjaan yang bisa dimulai setelah prasyaratnya selesai. Selesaikan kedua kolom sebelum melanjutkan. Jalankan tes yang berbagi database atau sesi secara bergantian.

| Setelah | A               | B               |
| ------- | --------------- | --------------- |
| T002    | T004            | T003            |
| T006    | T007            | T008            |
| T014    | T015, T017      | T016, T018–T019 |
| T020    | T022–T023       | T021            |
| T029    | T031–T032       | T030            |
| T033    | T034–T035, T038 | T036–T037       |
| T044    | T045            | T046            |
| T048    | T049            | T050            |
| T052    | T053            | T054–T056       |
| T064    | T065            | T066            |
| T068    | T070, T072      | T069, T071      |
| T080    | T082            | T081            |
| T084    | T085            | T086            |

T015–T019 dapat dikerjakan paralel setelah T014. Tugas yang berada di tangan orang yang sama tetap dikerjakan bergiliran. T065 dan T066, misalnya, memakai tipe bersama dari T064 sehingga keduanya bisa dikembangkan tanpa menunggu komponen rekan selesai.

## Serah terima yang perlu disepakati

1. **Klien dan pengguna.** B menyimpan perubahan penugasan. A membaca hak terbaru melalui kebijakan akses. Gunakan data uji T020 untuk membuktikan bahwa hasil pencarian dan akses lewat URL memberi keputusan yang sama.
2. **Generate dan Kondisi Data.** A membuat permintaan dan menangani status halaman. B memperbarui status proses serta menyediakan komponen Kondisi Data. Sepakati contoh data kosong, parsial, gagal dan lengkap sesuai [kontrak web](../../specs/001-generate-reports/contracts/web.md). A memasang komponen B ke halaman pada T051.
3. **Metrik dan narasi.** B memberikan publikasi unik beserta waktu terbit aktual dan cakupan sumber. A menghitung metrik periode pilihan dan pembanding. B memakai bukti yang sama untuk AI dan editor manual sesuai [kontrak integrasi](../../specs/001-generate-reports/contracts/integrations.md). A menyiapkan tipe di `report.ts` dan tabel bukti, lalu B menyatukannya di `show.tsx` pada T067 setelah perubahan A di T051 masuk.
4. **Pratinjau dan unduhan.** B menyediakan berkas PDF dan melaporkan halaman yang berhasil tampil dari penampil T081. A mengikat konfirmasi T082 pada sesi, versi dan hasil cetak. B menggabungkan keduanya di T083. A memeriksa izin kembali sebelum mengirim PDF tersimpan atau DOCX yang dibuat dari versi yang sama.
5. **Berkas bersama.** Serahkan `routes/web.php` mengikuti urutan B pada T026, A pada T029, B pada T046, A pada T047, B pada T063 dan T076, lalu A pada T079. Untuk `routes/console.php`, A menyelesaikan T045 dan T088 sebelum B memeriksa profil pemicu T089. Gabungkan perubahan sebelumnya sebelum menyunting berkas yang sama.

## Demo bersama sebelum rilis

Gunakan satu klien uji tanpa riwayat unggahan lokal. A memilih rentang tanggal dan memeriksa perbandingan. B menunjukkan publikasi eksternal, menyimulasikan AI gagal, lalu melengkapi narasi secara manual. Simpan v1, ubah susunan template dan simpan v2. A memastikan tab lama tidak bisa langsung mengunduh, membuka kembali v1 lewat riwayat dan mengunduh kedua format setelah seluruh halaman tampil. B mencabut akses, lalu A mencoba lagi melalui URL lama.

B mencatat U01–U26 pada T086 dan menjalankan U27–U32 bersama A pada T091. Gunakan [quickstart](../../specs/001-generate-reports/quickstart.md) dan [panduan desain](DESIGN.md#navigasi-reports) untuk memeriksa kedua tema, tiga ukuran layar dan navigasi keyboard.

A memeriksa retensi 12 bulan dan bukti Meta T092. B menjalankan CI T093. Jika izin pilot tertunda, lanjutkan pengujian lokal dan tunda rilis eksternal. Uji konkurensi T038 memerlukan dua koneksi ke database uji persisten yang terisolasi dan persetujuan tersendiri.

# Feature Specification: Laporan Facebook dan Instagram Mixasian

**Feature Branch** `main` (cabang saat penyusunan, fitur `001-generate-reports`)

**Created** 2026-12-28

**Status** Siap untuk perencanaan

**Input** [PRD tahap awal](../../docs/fitur-laporan/PRD.md) dan
[spesifikasi asal](../../docs/fitur-laporan/specs/001-generate-reports/spec.md).

Tim Mixasian perlu menjelaskan performa dua akun kepada satu klien untuk periode yang
diminta. Pengguna memilih klien dan tanggal, menekan **Generate Report**, meninjau hasil,
menyunting narasi bila perlu, lalu mengunduh PDF atau DOCX dari versi yang sudah ditinjau.

Laporan mencakup seluruh publikasi yang dapat dibaca dari Facebook Page dan Instagram
Professional klien dalam rentang tanggal pilihan. Waktu terbit aktual di zona waktu
klien menentukan periode. Unggahan langsung, lewat Meta Business Suite, Mixasian
atau alat lain diperlakukan sama, termasuk saat riwayat unggahan Mixasian kosong.

Tahap ini berakhir di **Unduh PDF** atau **Unduh DOCX**. Pengguna sendiri memeriksa tujuan dan melampirkan
berkas di WhatsApp. Pengambilan laporan berkala, persetujuan PIC, email, akses kontak,
konfirmasi pengiriman dan portal klien berada di luar cakupan.
Penjadwalan publikasi dan pembaruan statistik publikasi yang sudah berjalan tetap berlaku.

## Clarifications

### Session 2026-12-28

- Q: Siapa dari pengguna Admin dan Team yang sudah ada yang boleh mengakses laporan? → A: Admin menjadi Superadmin laporan. Setiap anggota Team menjadi Strategist hanya untuk klien yang ditugaskan.
- Q: Kapan PDF boleh diunduh jika periode laporan mencakup hari ini atau beberapa hari mendatang? → A: PDF sementara boleh diunduh jika periode sudah dimulai dan syarat lain terpenuhi. Setiap halaman menyatakan batas waktu data.
- Q: Bagaimana laporan sementara membandingkan periode yang belum selesai dengan periode sebelumnya? → A: Tampilkan pembanding penuh, tandai perubahan antarperiode N/A dan jelaskan perbedaan durasi tanpa klaim tren.
- Q: Berapa lama Mixasian perlu menyimpan setiap versi laporan, bukti angka, dan salinan PDF di aplikasi? → A: 12 bulan sejak tiap versi dibuat, kecuali ada permintaan penghapusan sah lebih awal. Bukti bersama mengikuti versi terakhir yang memerlukannya.
- Q: Jika data Meta lengkap tetapi AI gagal menghasilkan narasi yang valid, bagaimana tim boleh menyelesaikan laporan? → A: Superadmin dan Strategist yang berhak boleh menulis manual atau mencoba AI lagi. Validasi dan pratinjau tetap wajib.

## User Scenarios & Testing _(mandatory)_

### User Story 1 - Menetapkan akses klien (Priority: P1)

Sebagai Superadmin, saya ingin mengatur akun dan penugasan agar hanya petugas yang
berwenang dapat melihat laporan.

**Alasan prioritas** Kesalahan penugasan dapat membuka data milik klien lain.

**Uji mandiri** Siapkan tiga klien dan dua pengguna. Bandingkan daftar dan akses langsung
sebelum dan sesudah penugasan berubah, tanpa perlu mengambil laporan baru.

| ID  | Kondisi dan tindakan                                                                                  | Hasil yang diterima                                                                                                         |
| --- | ----------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| U01 | Admin membuat akun Team dan menugaskan A serta B.                                                     | Perubahan terlihat sebelum disimpan. Strategist melihat A dan B. Superadmin melihat semua klien dan pengaturan.             |
| U02 | Strategist tanpa penugasan masuk dan mencoba menambah akun atau penugasan.                            | Tampil “Belum ada klien yang ditugaskan. Hubungi Superadmin.” Perubahan ditolak. Nama dan jumlah klien lain tidak terlihat. |
| U03 | Strategist mencari C atau mengakses langsung detail, status, pratinjau, riwayat, revisi dan berkas C. | Semua akses ditolak tanpa petunjuk identitas C atau isi laporannya.                                                         |
| U04 | Superadmin mencabut penugasan atau menonaktifkan pengguna saat hasil terbuka.                         | Permintaan berikutnya ditolak, termasuk simpan dan unduh. Tampilan lama ditutup saat penolakan diterima. Riwayat tetap ada. |

### User Story 2 - Membuat laporan untuk periode pilihan (Priority: P1)

Sebagai Strategist, saya ingin melihat periode dan akun sebelum meminta laporan agar
waktu pengambilan dan sumber data sesuai dengan kebutuhan klien.

**Alasan prioritas** Salah akun atau satu hari terlewat dapat mengubah seluruh kesimpulan.

**Uji mandiri** Gunakan satu pasangan akun uji. Bandingkan periode, jumlah proses,
status tiap sumber dan waktu pengambilan sebelum serta sesudah Generate.

| ID  | Kondisi dan tindakan                                                                                         | Hasil yang diterima                                                                                                                                                                                 |
| --- | ------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| U05 | Pengguna mengosongkan klien atau tanggal, memilih tanggal tidak sah, terbalik atau seluruhnya di masa depan. | Tunjukkan kolom bermasalah dan alasan Generate tidak tersedia. Tidak ada pengambilan data.                                                                                                          |
| U06 | Pilih satu hari, rentang lintas tahun, 5–12 November atau bulan November penuh.                              | Kedua tanggal masuk sesuai zona klien. Tengah malam berikutnya tidak masuk. Untuk dua contoh terakhir tampil pembanding 28 Oktober–4 November dan 1–31 Oktober.                                     |
| U07 | Pengguna membuka beranda, mengganti tanggal, menunggu, kembali atau melihat riwayat.                         | Tidak ada pembacaan data laporan dari Meta. Status dan hasil tersimpan tetap terlihat.                                                                                                              |
| U08 | Dua pengguna meminta klien dan periode sama. Permintaan kedua dikirim kembali setelah proses selesai.        | Keduanya memperoleh proses yang sama. Pengiriman ulang kembali ke hasil asal tanpa pengambilan, analisis atau versi tambahan. Izin dan pasangan diperiksa, semua halaman dibaca tanpa hitung ganda. |
| U09 | Izin hilang, pasangan berubah tanpa konfirmasi atau Page tidak tertaut.                                      | Hentikan proses, jelaskan langkah pemulihan kepada Superadmin tanpa rahasia dan jangan pilih akun pengganti.                                                                                        |
| U10 | Halaman kedua gagal, interval wajib berlubang atau satu platform kehilangan keempat metrik.                  | Tahan kedua format laporan. Tampilkan sumber, alasan dan tindakan perbaikan. Hasil lama tidak muncul sebagai hasil baru.                                                                            |
| U24 | Setelah selesai, pengguna menekan Generate ulang.                                                            | Hanya tindakan ini memulai pengambilan baru. Keberhasilan menghasilkan draf terpisah. Kegagalan mempertahankan riwayat.                                                                             |
| U25 | Saat proses berjalan, pengguna mengganti periode atau klien.                                                 | Proses tetap terikat ke pilihan awal. Jangan tampilkan hasilnya dalam pilihan baru. Pergantian klien menutup pratinjau dan mengosongkan tanggal.                                                    |

### User Story 3 - Memeriksa angka dan saran (Priority: P1)

Sebagai Strategist, saya ingin memeriksa bukti setiap kesimpulan sebelum membagikannya.

**Alasan prioritas** Angka total yang dianggap organik bisa mengarahkan klien pada keputusan keliru.

**Uji mandiri** Gunakan hasil pengambilan tersimpan dengan angka yang sudah diketahui.
Hitung ulang perubahan, rata-rata dan peringkat tanpa membuat PDF atau DOCX.

| ID  | Kondisi dan tindakan                                                                                     | Hasil yang diterima                                                                                                                                                                                             |
| --- | -------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| U11 | Satu nilai nol sah, metrik lain terbatas dan daftar publikasi lengkap tetapi kosong.                     | Tampilkan 0, N/A dengan alasan, nol publikasi dan peringkat kosong. Kelayakan data tetap terpenuhi.                                                                                                             |
| U12 | Pada periode selesai, bandingkan 80 ke 100, 100 ke 0, 0 ke 50, riwayat kosong dan pertumbuhan −10 ke +5. | Perubahan berturut-turut +25,0%, −100,0%, N/A, N/A dan N/A. Kasus terakhir membaik 15 pengikut. Posisi 1.200 ke 1.170 berarti −30 atau −2,5% dalam periode.                                                     |
| U13 | Satu album berisi tiga item muncul berulang. Tiga Reel memiliki 120, 0 dan satu nilai tidak tersedia.    | Album dihitung sekali. Reel berjumlah tiga, terukur 2/3, total 120 dan rata-rata 60. Story terpisah.                                                                                                            |
| U14 | Uji 0 sampai 4 kandidat per platform, seri, iklan dan angka gabungan yang lebih tinggi.                  | Ambil paling banyak tiga sesuai urutan FR-008. Tampilkan 90 lalu 70 tayangan organik. Keluarkan 400 tayangan gabungan dan iklan dengan 900 tayangan. Jelaskan kekurangan kandidat tanpa memblokir kedua format. |
| U15 | Tim memeriksa empat metrik pada masing-masing platform terhadap Meta Business Suite.                     | Delapan catatan memuat bukti dan hasil pemeriksaan. Selisih yang belum dijelaskan tidak dinyatakan cocok.                                                                                                       |
| U16 | AI tidak merespons, mengarang angka, mengikuti perintah dalam caption atau hanya memberi dua saran.      | Uji kedua peran dengan data lengkap. Izinkan tulis manual atau coba AI lagi. Tahan kedua unduhan sampai kedua ringkasan dan tepat tiga saran lolos pemeriksaan bukti serta pratinjau.                           |

### User Story 4 - Meninjau, menyunting dan mengunduh (Priority: P1)

Sebagai pengguna yang berhak, saya ingin memastikan PDF dan DOCX memuat teks dan angka yang baru
saya tinjau sebelum mengirimnya sendiri.

**Alasan prioritas** Berkas yang telanjur dibagikan berada di luar kendali aplikasi.

**Uji mandiri** Gunakan satu laporan valid, dua tab dan dua pengguna. Periksa setiap
halaman sebelum dan sesudah revisi, lalu ulangi ekspor yang gagal.

| ID  | Kondisi dan tindakan                                                                                                                    | Hasil yang diterima                                                                                                                                                                         |
| --- | --------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| U17 | Pengguna mencoba unduh resmi tanpa pratinjau lengkap, setelah satu halaman gagal atau memakai konfirmasi rekan.                         | Tolak semua percobaan. Terima hanya konfirmasi lengkap peminta sesuai FR-012.                                                                                                               |
| U18 | Pengguna membuka seluruh pratinjau valid tanpa menyunting.                                                                              | Tampilkan Unduh PDF dan Unduh DOCX tanpa wajib menyunting atau meminta persetujuan lain. Keduanya dapat diunduh dengan satu pratinjau yang masih sah.                                       |
| U19 | Pengguna mengubah ringkasan, mencoba mengubah angka lalu membatalkan.                                                                   | Angka terkunci. Tombol unduh nonaktif selama ada perubahan lokal. Batal memulihkan teks dan versi semula.                                                                                   |
| U20 | Satu tab menyimpan v2 saat tab lain masih membuka v1.                                                                                   | Tolak simpan dan unduh dengan konfirmasi tab usang. Izinkan pemilihan ulang v1 melalui U32.                                                                                                 |
| U21 | Pengguna melihat pratinjau, mengedit, menyimpan, membuka kembali lalu mengunduh PDF dan DOCX.                                           | Tidak ada pengambilan laporan baru atau permintaan analisis baru. Riwayat mencatat revisi, format dan hasil setiap unduhan.                                                                 |
| U22 | Pembuatan PDF atau DOCX gagal lalu pengguna memilih Coba lagi.                                                                          | Pertahankan revisi dan jelaskan penyebabnya. Jika PDF gagal, pulihkan pratinjau sebelum mengunduh. Jika DOCX gagal, PDF tetap tersedia. Ulangi hanya format yang gagal untuk versi pilihan. |
| U23 | Bandingkan pratinjau, PDF dan DOCX pada satu bulan penuh dan satu rentang khusus, termasuk nama panjang dan tautan berkarakter khusus.  | Identitas, tanggal, angka, label, peringkat, tautan aktif dan narasi sama, tanpa teks atau tabel terpotong. Teks dan tabel DOCX dapat disunting. Pemenggalan halaman DOCX boleh berbeda.    |
| U26 | Pengguna mengunduh dan melampirkan PDF atau DOCX di WhatsApp.                                                                           | Riwayat hanya membuktikan unduhan. Aplikasi tidak mengakses kontak atau memberi status terkirim.                                                                                            |
| U27 | Cari v2, filter periode dan status, lalu ganti klien atau cabut penugasan.                                                              | Satu baris tindakan per rentang. Filter dan hasil hanya memuat klien berhak. Kosongkan konteks lama.                                                                                        |
| U28 | Pindah lima tab, aktifkan perbandingan pada periode berjalan dan lihat sumber gagal.                                                    | Versi tetap, pembanding penuh di kiri, perubahan N/A, alasan dan pemulihan terlihat tanpa menu tambahan.                                                                                    |
| U29 | Uji 0–4 kandidat iklan termasuk duplikat, seri, Total dan izin terbatas.                                                                | Ambil maksimal tiga ID unik per platform dari bukti berbayar saja. Peringkat organik tetap independen dan kekosongan Ads tidak memblokir ekspor.                                            |
| U30 | Ubah urutan dengan seret dan keyboard, sembunyikan bagian opsional, coba hapus metode, Reset dan Apply.                                 | Cegah penghilangan isi wajib. Batal memulihkan susunan. Kedua format mengikuti susunan tersimpan, versi lama tetap.                                                                         |
| U31 | Buka draf tanpa versi, tekan Generate New Report dua kali, kirim ulang tanpa perubahan lalu ubah template.                              | Awalnya unduhan mati. Hanya v1 dibuat sampai perubahan sah disimpan menjadi v2. Tidak ada panggilan penyedia saat simpan.                                                                   |
| U32 | Pilih v1 dari riwayat setelah v2 terbit. Coba bukti v2, lalu pratinjau lengkap v1 dan unduh dua format sebelum dan setelah kedaluwarsa. | Tolak bukti silang dan akses kedaluwarsa. Kedua berkas v1 valid tanpa regenerasi. Catat versi dan format, tolak revisi v1.                                                                  |

### Edge Cases

- **U06 dan U13** Tanpa unggahan di Mixasian, dua publikasi berbeda dari akun yang sama
  terbit bersamaan pada awal periode. Satu muncul lagi di halaman berikutnya. Hitung dua.
  Keluarkan publikasi tepat tengah malam setelah tanggal akhir. Gunakan aturan yang sama
  untuk pembanding. Konten yang diunggah lebih awal dan terbit dalam periode tetap masuk.
- **U09** Jika klien dinonaktifkan atau pasangan akun berubah saat pengambilan, hentikan
  proses dan abaikan respons terlambat. Pertahankan versi yang sudah sah. Jika pembatalan
  jadwal menghalangi penghapusan klien, riwayat, bukti dan berkas tetap utuh.
- **U10 dan U11** Draf, jadwal yang belum terbit dan upaya gagal tanpa bukti terbit
  tidak dihitung. Jika Meta mengonfirmasi publikasi, status lokal yang tertinggal tidak
  menggugurkannya. Saat halaman wajib gagal dibaca, tampilkan data belum lengkap.

- **U08 dan U24** Kenali permintaan yang pernah diterima selama 12 bulan sejak diterima.
  Periksa hak akses terlebih dahulu. Jika hasil sudah dihapus, nyatakan tidak tersedia.
  Pengiriman ulang tidak boleh membuat laporan pengganti.
- **U16** Saat AI gagal atau dinonaktifkan, izinkan pembatalan draf yang menunggu teks
  setelah konfirmasi. Batalkan tindakan jika percobaan AI baru sudah dimulai. Abaikan
  hasil lama yang datang setelah draf dibatalkan. Versi terdahulu tetap utuh.
- **U17** Konfirmasi halaman hanya mengatur unduhan resmi. Browser menerima berkas untuk
  pratinjau. Sistem tidak dapat memastikan isi dibaca atau mencegah penyalinan oleh
  pengguna berizin. Perubahan lokal yang belum dikirim hanya diketahui penampil.

- Jika pengguna kembali setelah koneksi terputus, tampilkan status tahap terakhir. Saat
  Meta membatasi permintaan, ikuti waktu tunggu yang diberikan dan batasi percobaan dalam
  proses aktif. Setelah proses berhenti, tunggu tindakan Generate ulang.
- **U24 (draf dan audit)** Tutup akses draf tanpa versi dan proses gagal atau dibatalkan
  tepat 30 hari sejak perubahan status atau isi terakhir. Hapus pada pembersihan harian
  berikutnya. Simpan audit
  minimum selama 12 bulan sejak kejadian. Dahulukan penghapusan sah. Pembacaan status
  tidak memperpanjang masa simpan.
- **U24 (masa simpan)** Jika v1 dibuat pada 5 Januari dan v2 pada 5 Februari, maka
  pada 5 Januari tahun berikutnya kedua format v1 sudah tidak tersedia, termasuk lewat
  tautan lama. Bukti bersama tetap mendukung v2 hingga masa simpannya berakhir.
  Unduh ulang tidak memperpanjang masa simpan. Salinan yang sudah disimpan pengguna
  di luar aplikasi berada di luar jangkauan penghapusan.
- Jika Superadmin mengganti pasangan akun, pertahankan identitas sumber versi sebelumnya.
  Jangan membandingkan dua akun berbeda atau mengaitkan data lama dengan akun baru.
- **U06 (periode berjalan)** Untuk 1–30 November yang diminta pada 12 November,
  pertahankan tanggal pilihan, tandai data sementara hingga waktu ukur pada setiap halaman
  dan izinkan unduhan setelah pemeriksaan biasa. Hari mendatang tidak bernilai nol.
  Tampilkan 1–31 Oktober sebagai pembanding dengan perubahan N/A karena durasi berbeda.
  Tolak klaim tren pada versi sementara. Versi akhir memerlukan Generate ulang setelah periode usai.
- Jika riwayat Story atau posisi pengikut hilang, berikan alasan N/A. Posisi sekarang
  tidak dapat mengisi posisi masa lalu. Pembanding yang hilang saja tidak menahan unduhan.
- Jika gambar tidak tersedia atau tidak diizinkan untuk disimpan, gunakan deskripsi
  dan tautan publikasi yang sah. Pratinjau tidak boleh memuat gambar langsung dari Meta.

## Requirements _(mandatory)_

### Functional Requirements

| ID     | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Skenario               |
| ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| FR-001 | Admin bertindak sebagai Superadmin dan mengelola seluruh pengguna, klien, koneksi, penugasan dan laporan. Setiap anggota Team otomatis menjadi Strategist. Akses pencarian dan pengolahan laporan terbatas pada klien yang masih ditugaskan kepada Strategist tersebut. Klien menerima PDF atau DOCX di luar aplikasi.                                                                                                                                                     | U01–U04, U26           |
| FR-002 | Hanya Superadmin dapat membuat, mengubah atau menonaktifkan klien, menetapkan nama dan zona waktu serta menghubungkan satu Facebook Page dengan satu Instagram Professional terkait melalui Connect Meta. Koneksi menyiapkan akses. Saat Generate, periksa izin dan kecocokan kedua identitas sebelum membaca metrik.                                                                                                                                                      | U01, U08, U09          |
| FR-003 | Superadmin dapat menambah, mengubah dan menonaktifkan pengguna, menentukan peran dan mengelola penugasan. Perlihatkan perubahan sebelum simpan, konfirmasikan pencabutan dan sediakan petunjuk pemulihan koneksi.                                                                                                                                                                                                                                                          | U01, U02, U04, U09     |
| FR-004 | Hanya Generate Report atau Generate ulang mengambil data laporan. Periksa pengguna, klien aktif dan periode dahulu. Ambil kedua platform dan pembanding dalam proses yang sama. Tampilkan progres yang dapat dibuka kembali. Kondisi Data merinci periode, akun, jam ambil, kelengkapan, batasan dan pemulihan per sumber.                                                                                                                                                 | U05–U10, U21, U24, U25 |
| FR-005 | Sajikan empat metrik per platform sesuai aturan angka di bawah. Tampilkan nilai pilihan, pembanding, perubahan, cakupan dan catatan. Bedakan Organik, Total dan Belum terverifikasi. Jelaskan setiap N/A.                                                                                                                                                                                                                                                                  | U10–U12, U15           |
| FR-006 | Tampilkan kedua rentang sebelum Generate. Bandingkan bulan kalender penuh dengan bulan sebelumnya. Untuk rentang lain gunakan hari-hari tepat sebelumnya dengan jumlah hari sama. Pada laporan sementara tampilkan pembanding penuh jika tersedia, perubahan antarperiode N/A dan alasan durasi berbeda. Larang klaim tren, termasuk dalam narasi AI dan hasil suntingan.                                                                                                  | U06, U12               |
| FR-007 | Hitung setiap publikasi unik yang terbit di akun terhubung dalam rentang pilihan dan pembanding masing-masing, apa pun kanal unggahnya. Pisahkan platform dan format. Sajikan jumlah publikasi, jumlah terukur, total terukur dan rata-rata beserta ukuran sampel.                                                                                                                                                                                                         | U06, U11, U13          |
| FR-008 | Top 3 Organik per platform hanya memuat publikasi organik dalam periode dengan tautan aktif, tayangan organik terverifikasi dan waktu ukur sebanding sesuai aturan kelayakan di bawah. Keluarkan iklan, angka gabungan dan sumber tidak jelas. Urutkan menurut tayangan menurun, waktu terbit paling awal, lalu pengenal terkecil secara teks. Tampilkan hingga tiga hasil dengan format, tanggal, cuplikan, tautan, nilai dan waktu ukur. Jelaskan bila kurang dari tiga. | U11, U14               |
| FR-009 | AI merangkum tiap platform dan memberi tepat tiga rekomendasi berbeda per laporan untuk periode berikutnya. Setiap saran menyebut platform, observasi, bukti, tindakan dan ukuran keberhasilan. Jika AI gagal atau hasilnya tidak valid dan data memenuhi FR-013, Superadmin serta Strategist yang berhak boleh menulis manual atau mencoba AI lagi. Terapkan pemeriksaan bukti dan pratinjau yang sama pada semua narasi.                                                 | U14, U16, U19, U23     |
| FR-010 | Sediakan dua format untuk setiap versi. Gunakan PDF privat yang sama untuk pratinjau dan unduhan PDF. Buat DOCX yang dapat disunting saat diminta dari isi versi yang sama. Suntingan di luar aplikasi tidak mengubah versi tersimpan. Terapkan identitas Mixasian, urutan dan isi minimum di bawah. Revisi tersimpan menghasilkan versi baru.                                                                                                                             | U18–U23                |
| FR-011 | Wajib pilih klien dan kedua tanggal, termasuk satu hari atau lintas tahun. Hitung dari awal hari pertama hingga sebelum awal hari sesudah tanggal akhir menurut zona klien. Tolak tanggal tidak sah, terbalik atau seluruhnya di masa depan. Tampilkan zona dan periode dekat tombol. Untuk periode berjalan, izinkan kedua format sementara dengan label “Sementara”, waktu ukur dan zona pada setiap halaman pratinjau, PDF dan DOCX.                                    | U05, U06, U25          |
| FR-012 | Unduhan PDF maupun DOCX memerlukan akses yang masih berlaku dan konfirmasi bahwa penampil berhasil menampilkan seluruh halaman pratinjau PDF versi pilihan dalam sesi pengguna yang sama. Perubahan versi atau berkas membatalkan konfirmasi. Nonaktifkan tombol selama ada suntingan lokal.                                                                                                                                                                               | U04, U17–U20           |
| FR-013 | Kedua platform wajib lolos verifikasi akun, cakupan interval wajib sampai waktu ukur atau akhir periode (mana yang lebih dahulu) dan seluruh halaman daftar publikasi. Masing-masing perlu sedikitnya satu metrik akun sah pada periode pilihan, termasuk nol. Tahan kedua format jika syarat gagal. Keterbatasan individual terdokumentasi atau peringkat kosong boleh dilanjutkan.                                                                                       | U09–U11, U14           |
| FR-014 | Hanya satu proses aktif per klien dan rentang tanggal. Setiap permintaan yang bergabung tetap mengarah ke proses asal saat dikirim ulang selama masa pengenalan permintaan. Setelah proses berakhir, hanya Generate ulang memulai pengambilan baru.                                                                                                                                                                                                                        | U08, U24, U25          |
| FR-015 | Riwayat dapat disaring menurut klien dan periode. Tampilkan versi, pembuat, penyunting, waktu, status proses, format dan hasil unduhan dan akses pratinjau sesuai kewenangan. Bedakan percobaan gagal dari versi berhasil. Hapus setiap versi, seluruh salinan di aplikasi dan bukti eksklusif setelah 12 bulan sejak versi dibuat atau lebih awal atas permintaan penghapusan yang sah.                                                                                   | U03, U04, U21–U26      |
| FR-016 | Untuk delapan kombinasi metrik dan platform, tim mencatat aset, periode, zona, definisi, cakupan, waktu, angka sumber, tampilan Meta Business Suite, selisih, bukti tersensor dan pemeriksa. Tandai cocok, selisih dijelaskan, belum sebanding atau tidak tersedia. Catat pembulatan dan selidiki selisih sebelum menyatakan setara.                                                                                                                                       | U15                    |
| FR-017 | Periksa akun aktif, peran dan penugasan pada setiap tindakan termasuk pencarian, status, riwayat, revisi dan berkas. Lindungi dari akses langsung lintas klien. Pencabutan saat proses berjalan menutup akses ke hasil.                                                                                                                                                                                                                                                    | U02–U04, U17           |
| FR-018 | Kedua peran yang berhak dapat mengatur template sesuai FR-023 dan menyunting ringkasan dan tiga rekomendasi dengan bukti di samping teks. Kunci angka sumber, perhitungan, tanggal, tautan, peringkat dan cakupan. Peringatkan perubahan tertunda. Batal memulihkan teks. Simpan revisi memeriksa bukti dan versi asal, menolak konflik dan mencatat pelaku serta waktu.                                                                                                   | U16, U19–U21           |
| FR-019 | Setelah syarat FR-012 terpenuhi, berikan format pilihan sesuai FR-010 tanpa memanggil Meta atau AI. Jika ekspor gagal, pertahankan revisi, tawarkan Coba lagi sesuai U22 dan jangan kirim berkas parsial.                                                                                                                                                                                                                                                                  | U17, U21–U23, U26      |
| FR-020 | Reports mengikuti klien aktif. Sediakan pencarian klien, periode atau versi dan filter periode serta status Processing, Needs Review, Ready to Download dan No Report Yet. Kelompokkan per klien dan rentang, satu View Report per kelompok, daftar versi dan waktu pembuatan. Generate Report membuka modal tanggal.                                                                                                                                                      | U27                    |
| FR-021 | Pertahankan klien, periode dan pilihan versi antar-tab Overview, Account Performance, Content Performance, Recommendations dan Report Preview. Tampilkan Kondisi Data di detail. Compare Previous Period menampilkan periode lalu di kiri dan pilihan di kanan sesuai FR-006.                                                                                                                                                                                              | U28                    |
| FR-022 | Top 3 Ads per platform memakai publikasi periode pilihan dengan tautan aktif dan tayangan berbayar yang terverifikasi untuk periode dan waktu ukur sebanding. Gunakan urutan FR-008 pada tayangan berbayar. Tandai alasan jika kurang dari tiga. Tanpa bukti, tampilkan N/A dan lanjutkan laporan. Larang substitusi Total atau organik.                                                                                                                                   | U29                    |
| FR-023 | Report Template Design mendukung seret, tombol naik/turun, visibilitas bagian opsional, Reset dan Apply. Kunci sampul di awal, isi minimum dan bukti. Simpan urutan serta visibilitas per versi untuk PDF dan DOCX.                                                                                                                                                                                                                                                        | U30                    |
| FR-024 | Generate Report menghasilkan draf. Generate New Report menyimpan draf valid atau revisi secara atomik tanpa Meta atau AI. Cegah duplikasi isi identik dan simpan riwayat. Saat belum ada versi, nonaktifkan kedua unduhan dan jelaskan langkah berikutnya.                                                                                                                                                                                                                 | U31                    |
| FR-025 | Pengguna boleh membuka versi lama yang belum kedaluwarsa lewat Report Version History dan mengunduh kedua format setelah pratinjau lengkap versi pilihan. Versi lama hanya bisa dibaca dan diunduh. Konfirmasi sebelum perubahan versi aktif tidak berlaku lagi.                                                                                                                                                                                                           | U20, U32               |

**Aturan angka dan bukti**

- Reach menghitung akun unik dalam interval. Jangan menjumlahkan audiens unik harian
  atau menyamakan penonton dengan reach tanpa bukti. Views dapat berulang. Total interaksi
  tidak boleh ditambah lagi dengan komponen yang sudah termasuk di dalamnya. Pisahkan
  kunjungan, klik situs, tombol kontak dan klik Story.
- Pertumbuhan pengikut bersih = posisi akhir − awal. Laju dalam periode = pertumbuhan
  bersih ÷ posisi awal × 100% bila awal positif. Dua pertumbuhan berturutan memerlukan
  tiga posisi batas yang sebanding. Pengikut baru saja tidak membuktikan pertumbuhan bersih.
- Perubahan = (kini − sebelumnya) ÷ sebelumnya × 100% hanya untuk periode selesai dan pembanding positif
  dengan akun, definisi dan cakupan sebanding. Hitung pada presisi sumber, tampilkan satu
  desimal. Jika tidak sebanding, pertahankan nilai sah, jelaskan N/A dan hindari klaim tren.
  Bedakan aktivitas selama periode dari jumlah kumulatif konten pada waktu ukur.
- Gunakan satu kategori per publikasi, yaitu foto, video, Reel, carousel/album, teks/tautan
  atau lainnya. Hilangkan duplikasi menurut platform, akun dan pengenal publikasi.
  Jumlah kategori sama dengan populasi yang dijelaskan. Pisahkan Story dari Feed.
  Bagi total tayangan sebanding dengan jumlah konten terukur. Tanpa sampel, gunakan N/A.
- **Kelayakan Top 3 Organik (U14)** Pakai tayangan organik kumulatif dari pengambilan
  yang sama untuk tiap platform. Hitung jendela dari pengukuran pertama yang memenuhi
  syarat sumber dan tautan. Sertakan hingga 30 menit sesudahnya, termasuk tepat menit
  ke-30. Tautan aktif berarti tautan resmi ke publikasi yang masih dapat dibaca pada
  akun terhubung saat Generate. Keluarkan data tanpa bukti waktu atau akses.
- Masukan AI terbatas pada angka tervalidasi, ketersediaan, periode, cakupan, format
  dan cuplikan relevan dari satu klien. Perlakukan caption sebagai bahan analisis.
  Hanya kandidat terpilih boleh disebut pemenang. Hindari klaim sebab-akibat yang tidak
  terbukti. Celah pengukuran boleh mendasari saran. Jika AI gagal, simpan data serta draf yang tersedia.
  Penulisan manual tidak memanggil AI. Hanya tindakan coba AI lagi yang meminta narasi
  baru dari data tersimpan. Kedua jalur mempertahankan angka dan tidak menghubungi Meta.

**Isi pratinjau, PDF dan DOCX**

Daftar ini menetapkan isi wajib. Urutan tampilan mengikuti [template](../../docs/fitur-laporan/DESIGN.md#template-laporan). Top 3 Ads bersifat opsional.

1. Sampul memuat merek resmi, klien, kedua akun, periode pilihan dan pembanding, versi
   serta tanggal pembuatan.
2. Ringkasan menyebut temuan dan keterbatasan utama, termasuk angka bercakupan Total.
3. Bagian Facebook memuat empat metrik, perbandingan, format dan Top 3 Organik.
4. Bagian Instagram memuat rincian setara dan bagian Story tersendiri jika tersedia.
5. Tiga rekomendasi memuat bukti dan ukuran keberhasilan.
6. Catatan metode memuat sumber, definisi, zona waktu, waktu ukur, cakupan, arti N/A
   dan alasan pemeringkatan. Gunakan nomor halaman, navigasi pratinjau, judul tabel
   berulang saat berganti halaman dan tautan yang dapat diklik. Grafik tidak menutupi angka.

### Key Entities

- **Pengguna dan penugasan** menghubungkan akun aktif dengan peran dan daftar klien
  yang boleh dikelola atau dilihat.
- **Klien** memiliki identitas, status, zona waktu dan pasangan akun sumber.
- **Laporan** dikenali dari klien dan tanggal awal serta akhir. Tiap proses merekam peminta,
  akun, zona, rentang, waktu, status dan hasil atau alasan gagal per sumber.
- **Bukti** mengikat angka dan publikasi ke platform, akun, cakupan, definisi dan waktu ukur.
- **Versi** mengikat bukti, peringkat, teks, template, pembuat atau penyunting, waktu dan versi asal.
  Setiap versi memiliki masa simpan sendiri. Hapus bukti bersama setelah tidak ada lagi
  versi yang membutuhkannya. Pratinjau dan unduhan mencatat pengguna, versi, waktu dan hasil. Untuk unduhan, catat juga formatnya.

### Non-functional requirements

- **Privasi** Berkas bersifat privat. Rahasia, respons otorisasi, alamat pribadi, identitas
  orang yang bereaksi dan data klien lain tidak boleh muncul di AI, PDF, DOCX, tautan berkas
  atau catatan aktivitas. Catat perubahan pengguna, penugasan, proses, revisi dan unduhan
  beserta waktu, pelaku dan hasil tanpa rahasia.
- **Aksesibilitas** Seluruh alur dapat dijalankan dengan papan ketik dan fokus terlihat.
  Beri label ikon penting, kesalahan di dekat kolom, tabel pendamping grafik serta kata
  naik, turun atau stabil disertai tanda atau angka. Gunakan format Indonesia, tanggal
  lengkap dan zona waktu. Tampilkan keadaan memuat, kosong, gagal dan siap dengan teks.
- **Keandalan** Kegagalan satu klien tidak mengubah hasil klien lain. Catat waktu tiap
  tahap dan pisahkan waktu tunggu Meta serta AI dari waktu interaksi pengguna.

## Success Criteria _(mandatory)_

### Measurable Outcomes

- **SC-01** Dua pengguna menyelesaikan pemilihan klien hingga unduhan tanpa bantuan
  pengembang, masing-masing dalam paling lama 10 menit waktu aktif di luar tunggu layanan.
- **SC-02** Delapan dari delapan kombinasi platform dan metrik memiliki pembanding
  terdokumentasi atau penjelasan keterbatasan yang dapat diperiksa.
- **SC-03** Pada kedua rentang U23, seluruh halaman PDF cocok dengan pratinjau,
  termasuk revisi dan tepat tiga rekomendasi yang didukung bukti. DOCX dapat dibuka
  dan disunting. Semua bagian, nilai, label dan tujuan tautannya sama dengan PDF
  sebelum disunting, meski tata letak dan jumlah halaman dapat berbeda.
- **SC-04** Dalam U07, U08 dan U21 tercatat nol pengambilan laporan di luar Generate
  dan tepat satu proses aktif untuk permintaan serentak yang sama.
- **SC-05** Tolak semua akses lintas klien atau setelah pencabutan, unduhan resmi
  tanpa konfirmasi lengkap, serta revisi usang dan unduhan dengan konfirmasi usang.
- **SC-06** Dengan sepuluh klien uji, sedikitnya 19 dari 20 pembukaan laporan siap
  menampilkan halaman pertama pratinjau dalam waktu paling lama tiga detik.
- **SC-07** Kedua peserta dapat menelusuri bukti tiga saran dan membedakan nol dari
  N/A tanpa bantuan. Seluruh langkah bisa diselesaikan hanya dengan papan ketik.

- **SC-08** Pada U27–U32, kedua peran menyelesaikan navigasi dan pengaturan template dengan keyboard. Dua penyimpanan serentak menghasilkan tepat satu versi. Nol unduhan lintas versi, sesi atau klien dengan bukti yang salah.

## Assumptions

- Peran laporan menggunakan akun dan penugasan yang sudah ada. Hak akses modul lain tetap berlaku.
- Uji lokal memakai data sintetis dan tersensor. Pilot langsung dibatasi pada klien
  yang diaktifkan secara eksplisit, dimulai dari Mixasian. Sebelum membuka akses eksternal, tim
  memeriksa dan mencatat persetujuan akses, kebutuhan verifikasi, bukti peninjauan serta
  penanggung jawab pemulihan. Keberhasilan akun uji tidak menjamin ketersediaan angka
  klien. Gunakan [lembar validasi](../../docs/fitur-laporan/gpt/05-metrik-dan-validasi.xlsx).
- Tim menyediakan aset merek. Tidak ada batas ukuran PDF atau DOCX tersendiri pada tahap awal.

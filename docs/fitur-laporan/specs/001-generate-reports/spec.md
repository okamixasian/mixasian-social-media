# Feature Specification · Mixasian Social Media Reporting

**Tahap awal** · [PRD](../../docs/PRD.md) · [PRD versi 2](../../docs/PRD-versi-2.md) · [Flowchart](../../docs/FLOWCHART.md)

Pilih klien → tentukan tanggal mulai dan akhir → **Generate Report** → periksa pratinjau di web → edit bila perlu → periksa hasil revisi → **Unduh PDF** → kirim sendiri lewat WhatsApp.

## Clarifications

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

Tahap awal berakhir di unduhan PDF. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan PDF secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

Tidak ada persetujuan terpisah sebelum unduhan. Pembatasan akun berlaku untuk setiap tahap. Pengguna dapat melewati edit jika hasil sudah sesuai.

Tanggal mulai dan akhir dihitung penuh menurut zona waktu klien. Contoh 5–12 November mencakup delapan hari, mulai 5 November pukul 00.00 hingga sebelum 13 November pukul 00.00. Sesuaikan batas setiap permintaan dengan aturan endpoint dan saring hasil ke rentang ini.

Usulan pembanding untuk rentang khusus adalah rentang sebelumnya dengan jumlah hari yang sama. Untuk satu bulan kalender penuh, gunakan bulan kalender sebelumnya. Tampilkan kedua rentang sebelum Generate. Ambil pembanding dalam proses yang sama. Bila definisi, akun atau cakupan berbeda, tampilkan N/A beserta alasan tanpa menyimpulkan tren.

Saat ini peringkat hanya memuat konten organik. Top 3 Ads Performance akan memakai daftar konten iklan tersendiri pada tahap berikutnya.

## User Scenarios & Testing

### User Story 1 · Mengelola akses (P1)

Sebagai Superadmin, saya ingin menugaskan klien dan menutup akses saat tanggung jawab berubah.

- **U01** Superadmin membuat Strategist dan menugaskan Klien A dan B. Daftar memuat A dan B. Superadmin dapat membuka semua klien dan pengaturan.
- **U02** Strategist tanpa penugasan masuk dan mencoba menambah akun. Tampilkan keadaan kosong tanpa nama dan jumlah klien lain. Tolak perubahan akun dan penugasan.
- **U03** Strategist A mencari Klien C lalu mengganti ID pada URL, API, status, pratinjau dan PDF. Tolak akses tanpa mengungkap identitas atau data C.
- **U04** Superadmin mencabut penugasan saat pratinjau terbuka atau menonaktifkan pengguna. Permintaan berikutnya ditolak, termasuk simpan dan unduh. Tutup tampilan lama saat akses ditolak.

### User Story 2 · Memilih periode dan membuat laporan (P1)

Sebagai Strategist, saya ingin membatasi pengambilan Meta pada klien dan tanggal yang saya pilih.

- **U05** Pilih tanggal kosong, tidak sah, seluruhnya di masa depan atau akhir sebelum awal. Jelaskan kesalahan dan jangan hubungi Meta.
- **U06** Pilih satu hari, rentang lintas tahun dan rentang 5–12 November. Tanggal awal dan akhir masuk. Tengah malam setelah tanggal akhir dikecualikan.
- **U07** Masuk, buka klien, ganti tanggal, tunggu dan buka riwayat. Tidak ada permintaan data laporan ke Meta.
- **U08** Tekan Generate dua kali sebelum selesai. Hanya satu proses aktif. Cek izin dan akun, baca semua halaman masing-masing sumber tanpa duplikasi.
- **U09** Izin hilang, akun tertukar atau Page tidak tertaut. Hentikan proses, jelaskan masalah tanpa token. Superadmin memperbaiki akses sebelum Generate ulang.
- **U10** Halaman kedua gagal atau semua metrik satu akun kosong. Tahan unduhan kedua platform. Jangan tampilkan laporan lama sebagai hasil baru.
- **U24** Generate ulang untuk periode yang selesai. Ambil data baru hanya setelah tindakan tersebut. Simpan versi terpisah dan pertahankan riwayat.
- **U25** Ganti klien atau periode saat proses berjalan. Hasil lama tetap terikat ke pemilik dan rentang semula. Jangan tampilkan di konteks baru.

### User Story 3 · Memeriksa angka dan saran (P1)

Sebagai Strategist, saya ingin menelusuri metrik, peringkat dan bukti rekomendasi.

- **U11** Nilai nol, metrik terbatas, daftar publikasi kosong yang lengkap. Bedakan 0 dan N/A, jelaskan batasnya dan jangan buat peringkat fiktif.
- **U12** Uji pembanding positif, nol dan data riwayat kosong. 80 ke 100 menghasilkan +25%. Pembagi nol atau data tidak sebanding menghasilkan N/A.
- **U13** Hitung satu album dengan tiga item dan dua hasil berulang. Hitung album sekali. Tampilkan ukuran sampel untuk setiap rata-rata.
- **U14** Uji 0, 1, 2, 3 dan 4 konten organik yang memenuhi syarat per platform. Tambahkan iklan dan tayangan gabungan yang lebih tinggi. Tampilkan semua kandidat hingga tiga konten. Jika ada empat, ambil tiga dengan tayangan organik tertinggi. Jelaskan jika kurang dari tiga. Jika tidak ada kandidat, laporan tetap bisa diunduh selama syarat lain terpenuhi.
- **U15** Periksa delapan kombinasi metrik dan platform dengan Business Suite. Catat definisi, tanggal, selisih atau alasan tidak tersedianya data.
- **U16** AI memberi angka keliru, mengikuti instruksi caption atau memberi dua saran. Tahan PDF. Perbaiki draf sampai semua klaim didukung dan ada tepat tiga saran.

### User Story 4 · Meninjau, mengedit dan mengunduh (P1)

Sebagai Strategist, saya ingin memeriksa tampilan PDF dan mengirim berkas yang benar melalui WhatsApp.

- **U17** Coba unduh langsung setelah Generate sebelum melihat hasil. Server menolak. Buka pratinjau versi tersebut di web untuk mengaktifkan unduhan.
- **U18** Buka pratinjau valid tanpa perubahan. Unduhan tersedia tanpa memaksa pengguna mengedit atau meminta persetujuan pihak lain.
- **U19** Ubah ringkasan, coba ubah angka, lalu batalkan. Angka tetap terkunci. Batal mempertahankan versi dan teks sebelumnya.
- **U20** Simpan revisi v2 sementara tab lain masih menampilkan v1. Tolak penyimpanan usang dan unduhan v1 dari tab lama. Buka pratinjau v2 lebih dulu.
- **U21** Pratinjau, edit, simpan dan unduh ulang. Tidak ada panggilan data Meta baru. Edit dan ekspor tidak memanggil AI.
- **U22** Pembuatan PDF gagal lalu dicoba kembali. Simpan revisi, tampilkan penyebab dan gunakan versi yang sama saat mencoba lagi.
- **U23** Bandingkan semua halaman web dan PDF untuk dua rentang. Nama klien, tanggal, angka, tautan, label, peringkat dan teks hasil edit sama.
- **U26** Unduh PDF dan buka WhatsApp di luar aplikasi. Pengguna memilih percakapan dan melampirkan PDF sendiri. Sistem hanya mencatat unduhan, tanpa status terkirim.

### Edge Cases

Jika pengguna berpindah klien, jangan tampilkan hasil proses lama di halaman baru. Bila koneksi terputus, tampilkan status sumber yang gagal. Bedakan kegagalan akses, hasil kosong yang sudah lengkap dan metrik yang dibatasi. Ketika revisi disimpan saat pratinjau lama terbuka, tolak unduhan versi lama dan minta pengguna melihat revisi.

## Requirements

### Functional Requirements

- **FR-001** Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.
- **FR-002** Superadmin mengatur satu pasangan Facebook Page dan Instagram Professional untuk setiap klien. Hubungkan akses melalui Connect Meta. Cek kecocokan identitas dan izin sebelum membaca metrik saat Generate. Jangan menampilkan token.
- **FR-003** Superadmin dapat membuat dan mengubah akun, memilih peran, menonaktifkan akun, menambah atau mencabut penugasan klien. Sediakan petunjuk koneksi dan pemulihan akses.
- **FR-004** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Simpan akun, rentang, waktu, status, data dan alasan kegagalan per sumber.
- **FR-005** Pisahkan Facebook dan Instagram. Tampilkan reach, views, interaksi dan pertumbuhan pengikut dengan label Organik, Total atau cakupan belum diketahui serta alasan untuk N/A.
- **FR-006** Tampilkan periode pembanding secara eksplisit. Untuk nilai yang sebanding dengan pembanding positif, hitung (nilai saat ini − pembanding) ÷ pembanding × 100%. Pertumbuhan pengikut bersih adalah jumlah akhir dikurangi jumlah awal.
- **FR-007** Hitung publikasi unik, jumlah dan rata-rata tayangan terukur tiap format. Tampilkan jumlah sampel yang mendasari rata-rata.
- **FR-008** Untuk **Top 3 Organik**, pilih maksimal tiga publikasi organik per platform dalam periode laporan. Wajib ada tautan aktif dan jumlah tayangan organik yang terverifikasi dengan waktu ukur sebanding. Keluarkan iklan, tayangan gabungan dan data yang belum jelas sumbernya. Urutkan dari tayangan organik terbanyak, lalu tanggal terbit paling awal dan ID terkecil menurut urutan teks. Tampilkan format, tautan, nilai dan waktu ukur. Jika hanya ada 0–2 hasil, jelaskan alasannya tanpa mengisi posisi kosong dengan Views Total.
- **FR-009** AI merangkum hasil dan perubahan yang dapat dibuktikan, menyertakan contoh tersedia dan menghasilkan tepat tiga rekomendasi untuk periode berikutnya. Setiap rekomendasi memuat bukti, tindakan dan ukuran keberhasilan.
- **FR-010** Pratinjau dan PDF berbranding Mixasian wajib berbagi versi, periode, angka, label, tautan dan narasi. Koreksi menghasilkan versi baru.
- **FR-011** Wajib pilih klien, tanggal mulai dan tanggal akhir. Sertakan kedua tanggal dalam zona waktu klien. Tolak tanggal kosong, tidak valid atau terbalik sebelum memanggil Meta. Jika seluruh rentang masih di masa depan, minta pengguna memilih periode yang sudah dimulai.
- **FR-012** Aktifkan **Unduh PDF** setelah pengguna membuka pratinjau versi terbaru dan semua halaman berhasil ditampilkan. Jika ia mengubah teks, nonaktifkan unduhan sampai perubahan dibatalkan atau revisi disimpan dan ditinjau kembali. Periksa ulang akses dan versi di server saat mengunduh.
- **FR-013** Tahan unduhan jika akun atau daftar publikasi salah satu platform gagal atau belum lengkap, atau seluruh empat metrik akunnya kosong. Jelaskan penyebabnya. Metrik individual yang terbatas boleh N/A dengan alasan. Nol yang terkonfirmasi tetap nol.
- **FR-014** Klik ganda untuk klien dan periode yang sama saat Generate masih berjalan membuka proses aktif. Setelah selesai, Generate ulang yang berhasil membuat versi baru tanpa menimpa versi yang pernah diunduh.
- **FR-015** Riwayat menampilkan klien, periode, versi, pembuat, waktu, status proses dan hasil unduhan sesuai hak akses. Unduhan tidak membuktikan pengiriman lewat WhatsApp.
- **FR-016** Tim wajib mendokumentasikan hasil perbandingan metrik inti terhadap Meta Business Suite untuk aset, periode, zona waktu dan cakupan sama, serta alasan setiap selisih.
- **FR-017** Periksa akun aktif, peran dan akses klien di server untuk setiap permintaan, termasuk pencarian, detail, status, revisi, pratinjau dan file. Tolak akses langsung lintas klien. Jangan tampilkan kredensial.
- **FR-018** Superadmin dan Strategist yang berhak dapat menyunting ringkasan dan tiga rekomendasi. Kunci angka, periode, peringkat, label dan tautan sumber. Batal membuang perubahan. Simpan revisi memeriksa bukti lalu mencatat versi asal, penyunting dan waktu. Tolak jika versi asal sudah berubah.
- **FR-019** Unduh PDF dari pratinjau yang berhasil ditampilkan. Gunakan versi dan isi yang sama tanpa mengambil data Meta atau memanggil AI. Jika pembuatan PDF gagal, pertahankan revisi dan tawarkan coba lagi dari data yang sama.

### Key Entities

- Akun menyimpan peran global dan status. Penugasan menghubungkan Strategist dengan klien selama aksesnya berlaku.
- Laporan mengikat klien dan rentang tanggal. Proses Generate menyimpan peminta, akun sumber, waktu dan hasil per platform.
- Versi laporan menyimpan bukti, teks, peringkat dan hubungan ke versi asal. Pratinjau dan unduhan mencatat pengguna serta versi yang sama.

### Non-functional requirements

**Hak akses.** Periksa akun aktif, peran dan akses klien di server untuk setiap permintaan, termasuk pencarian, detail, status, revisi, pratinjau dan file. Tolak akses langsung lintas klien. Jangan tampilkan kredensial. Jangan mengandalkan menu tersembunyi. Lindungi berkas dari tautan publik. Jika akses dicabut saat proses berjalan, hentikan akses ke hasil dan periksa kembali sebelum menyimpan revisi atau memberikan file. Berkas yang sudah diunduh berada di luar kendali aplikasi.

**Privasi.** Simpan referensi akses secara privat. Jangan memasukkan token, respons otorisasi, alamat pribadi atau data klien lain ke PDF, AI, URL unduhan maupun log. Catat perubahan akun, penugasan, Generate, revisi dan unduhan tanpa menyimpan rahasia.

Semua layar harus mendukung navigasi papan ketik, fokus terlihat, label teks untuk ikon penting, alasan kesalahan di dekat kolom dan tabel angka pendamping grafik. Gunakan tanda +/− dan kata naik/turun/stabil. Jangan mengandalkan warna. Format angka Indonesia, tanggal lengkap dan zona waktu terlihat. Saat proses lama berlangsung, pengguna bisa meninggalkan layar dan kembali melihat statusnya.

**Keandalan.** Pisahkan proses tiap klien. Simpan waktu dan status per tahap. Saat Meta membatasi permintaan, batasi percobaan dalam proses aktif sesuai arahan layanan. Jika izin dicabut, hentikan proses. Kegagalan AI atau PDF dapat dipulihkan dari data yang sudah tersimpan.

**Kinerja.** Usulan uji awal menggunakan sepuluh klien. Targetkan sedikitnya 19 dari 20 pembukaan laporan yang sudah siap dalam tiga detik. Ukur waktu menunggu Meta dan AI secara terpisah.

## Success Criteria

- **SC-01** Dua pengguna dapat memilih klien dan periode, membuat laporan, meninjau dan mengunduh PDF tanpa bantuan pengembang. Target waktu interaksi masing-masing 10 menit di luar waktu tunggu layanan.
- **SC-02** Delapan kombinasi platform dan metrik memiliki catatan pembanding atau alasan keterbatasan.
- **SC-03** Dua rentang uji menghasilkan pratinjau dan PDF yang sama, termasuk hasil revisi dan tiga rekomendasi dengan bukti.
- **SC-04** Log pengujian menunjukkan nol permintaan data laporan ke Meta di luar Generate dan satu proses aktif saat terjadi klik ganda.
- **SC-05** Semua uji akses lintas klien, akses setelah pencabutan dan unduhan sebelum pratinjau ditolak.

## Assumptions

Usulan untuk diuji bersama tim meliputi periode pembanding, perlakuan hari yang belum selesai, batas ukuran PDF dan waktu penyimpanan data. Tanggal dan angka pada contoh uji hanya untuk memeriksa perhitungan. Jangan menganggap data historis tersedia sebelum memeriksa respons sumber.

### Top 3 iklan pada tahap berikutnya

**Top 3 Ads Performance** direncanakan untuk tahap berikutnya. Bagian ini memakai daftar konten iklan milik klien pada periode yang dipilih. Hitung peringkatnya secara terpisah dari Top 3 Organik. Metrik utama dan cara mengurutkan iklan belum diputuskan. Jangan otomatis memakai tayangan, belanja atau jumlah klik sebagai ukuran keberhasilan.

Saat fitur iklan tersedia, tambahkan iklan dengan tayangan lebih tinggi daripada semua publikasi organik. Pastikan iklan hanya dinilai di Ads Performance. Jika data iklan kosong atau aksesnya ditolak, urutan organik tidak berubah. Setelah metrik iklan disepakati, uji pemilihan maksimal tiga iklan dari daftar iklan saja.

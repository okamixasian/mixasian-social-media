# Pemeriksaan spesifikasi · Mixasian Social Media Reporting

[Spesifikasi](../spec.md) · [PRD](../../../docs/PRD.md)

Daftar ini memeriksa isi dokumen. Hasil uji aplikasi perlu dicatat setelah implementasi.

## Mengelola akses

- [x] U01 mencakup FR 001, 003. Daftar memuat A dan B. Superadmin dapat membuka semua klien dan pengaturan.
- [x] U02 mencakup FR 001, 003, 017. Tampilkan keadaan kosong tanpa nama dan jumlah klien lain. Tolak perubahan akun dan penugasan.
- [x] U03 mencakup FR 001, 017. Tolak akses tanpa mengungkap identitas atau data C.
- [x] U04 mencakup FR 003, 017. Permintaan berikutnya ditolak, termasuk simpan dan unduh. Tutup tampilan lama saat akses ditolak.

## Memilih periode dan membuat laporan

- [x] U05 mencakup FR 011, termasuk periode yang seluruhnya di masa depan. Jelaskan kesalahan dan jangan hubungi Meta.
- [x] U06 mencakup FR 006, 011. Tanggal awal dan akhir masuk. Tengah malam setelah tanggal akhir dikecualikan.
- [x] U07 mencakup FR 004. Tidak ada permintaan data laporan ke Meta.
- [x] U08 mencakup FR 002, 004, 014. Hanya satu proses aktif. Cek izin dan akun, baca semua halaman masing-masing sumber tanpa duplikasi.
- [x] U09 mencakup FR 002, 003, 013. Hentikan proses, jelaskan masalah tanpa token. Superadmin memperbaiki akses sebelum Generate ulang.
- [x] U10 mencakup FR 013. Tahan unduhan kedua platform. Jangan tampilkan laporan lama sebagai hasil baru.
- [x] U24 mencakup FR 004, 014, 015. Ambil data baru hanya setelah tindakan tersebut. Simpan versi terpisah dan pertahankan riwayat.
- [x] U25 mencakup FR 011, 017. Hasil lama tetap terikat ke pemilik dan rentang semula. Jangan tampilkan di konteks baru.

## Memeriksa angka dan saran

- [x] U11 mencakup FR 005, 013. Bedakan 0 dan N/A, jelaskan batasnya dan jangan buat peringkat fiktif.
- [x] U12 mencakup FR 006. 80 ke 100 menghasilkan +25%. Pembagi nol atau data tidak sebanding menghasilkan N/A.
- [x] U13 mencakup FR 007. Hitung album sekali. Tampilkan ukuran sampel untuk setiap rata-rata.
- [x] U14 mencakup FR 008. Tampilkan semua kandidat hingga tiga konten. Jika ada empat, ambil tiga dengan tayangan organik tertinggi. Jelaskan jika kurang dari tiga. Jika tidak ada kandidat, laporan tetap bisa diunduh selama syarat lain terpenuhi.
- [x] U15 mencakup FR 005, 016. Catat definisi, tanggal, selisih atau alasan tidak tersedianya data.
- [x] U16 mencakup FR 009, 018. Tahan PDF. Perbaiki draf sampai semua klaim didukung dan ada tepat tiga saran.

## Meninjau, mengedit dan mengunduh

- [x] U17 mencakup FR 010, 012. Server menolak. Buka pratinjau versi tersebut di web untuk mengaktifkan unduhan.
- [x] U18 mencakup FR 012, 019. Unduhan tersedia tanpa memaksa pengguna mengedit atau meminta persetujuan pihak lain.
- [x] U19 mencakup FR 018. Angka tetap terkunci. Batal mempertahankan versi dan teks sebelumnya.
- [x] U20 mencakup FR 012, 018. Tolak penyimpanan usang dan unduhan v1 dari tab lama. Buka pratinjau v2 lebih dulu.
- [x] U21 mencakup FR 004, 018, 019. Tidak ada panggilan data Meta baru. Edit dan ekspor tidak memanggil AI.
- [x] U22 mencakup FR 019. Simpan revisi, tampilkan penyebab dan gunakan versi yang sama saat mencoba lagi.
- [x] U23 mencakup FR 010, 019. Nama klien, tanggal, angka, tautan, label, peringkat dan teks hasil edit sama.
- [x] U26 mencakup FR 015, 019. Pengguna memilih percakapan dan melampirkan PDF sendiri. Sistem hanya mencatat unduhan, tanpa status terkirim.

## Cakupan

Periksa FR-001 sampai FR-019, U01 sampai U26 dan SC-01 sampai SC-05. Gunakan dua akun Strategist dengan penugasan berbeda dan satu Superadmin. Periksa juga akses setelah pencabutan dan jumlah permintaan Meta di luar Generate.

## Tahap berikutnya

- [ ] Saat fitur iklan tersedia, tambahkan iklan dengan tayangan lebih tinggi daripada semua publikasi organik. Pastikan iklan hanya dinilai di Ads Performance. Jika data iklan kosong atau aksesnya ditolak, urutan organik tidak berubah. Setelah metrik iklan disepakati, uji pemilihan maksimal tiga iklan dari daftar iklan saja.

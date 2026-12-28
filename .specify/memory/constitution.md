<!--
Sync Impact Report
Versi awal dari templat tanpa versi → 1.0.0
Prinsip baru I–V menggantikan lima isian kosong. Tidak ada prinsip lama yang diubah.
Bagian baru mencakup batas teknis, alur kerja dan tata kelola.
Bagian dihapus dan tindak lanjut tertunda: tidak ada.
Hapus komentar peninjauan ini sebelum melakukan commit konstitusi.
-->

# Mixasian Social Media Constitution

## Core Principles

### I. Isolasi data setiap klien

Setiap operasi wajib memeriksa identitas, kewenangan dan akses klien di sisi server.
Terapkan batas yang sama pada pencarian, jumlah hasil, pekerjaan latar, riwayat dan berkas.
Pencabutan akses berlaku pada permintaan berikutnya. Penolakan tidak boleh mengungkap
identitas atau data klien lain. Pengecualian khusus pengembangan wajib tetap terbatas
pada lingkungan lokal agar tidak membuka akses produksi.

### II. Kerahasiaan dan kendali atas data

Simpan rahasia dalam konfigurasi lingkungan atau penyimpanan kredensial terlindungi.
Token Meta yang disimpan wajib terenkripsi. Dilarang menyertakan rahasia dalam kode, log,
pesan kesalahan, keluaran pengguna atau masukan analisis. Setiap integrasi hanya boleh
menerima data minimum untuk tujuan yang disetujui. Akses berkas privat wajib dibatasi
menurut pengguna dan tujuan. Tinjau dampak perubahan terhadap pencabutan akses dan
penghapusan data sebelum rilis.

### III. Angka dan tindakan yang dapat ditelusuri

Setiap metrik wajib dapat ditelusuri ke klien, akun, platform, periode atau waktu ukur,
definisi dan cakupannya. Bedakan hasil nol, data tidak tersedia dan kegagalan pengambilan.
Klaim analisis wajib didukung bukti yang dapat diperiksa. Proses yang dapat diulang wajib
mencegah efek ganda serta mencatat waktu, tindakan, hasil dan penyebab kegagalan secara
aman. Jangan menyatakan berhasil sebelum hasil tindakan terkonfirmasi.

### IV. Perubahan terbatas dan kompatibel

Setiap perubahan wajib terkait kebutuhan yang disetujui. Pertahankan kontrak, data,
penjadwalan dan alur aktif di luar ruang lingkupnya. Perubahan perilaku yang sudah berjalan
memerlukan persetujuan eksplisit. Gunakan kembali komponen sesuai tanggung jawabnya.
Pisahkan logika bisnis, akses data dan tampilan agar setiap perubahan dapat diuji terpisah.

### V. Bukti penerimaan dan pemulihan

Setiap fitur atau perubahan logika wajib memiliki pengujian positif dan negatif yang
bermakna. Untuk perbaikan cacat, buktikan kegagalan sebelum menerapkan perbaikan.
Uji penolakan akses, kegagalan layanan dan pengulangan tindakan bila relevan.
Tampilkan alasan kegagalan serta langkah pemulihan yang dapat dilakukan pengguna.
Perubahan murni teks atau tata letak cukup diverifikasi melalui peninjauan hasil.

## Batas teknis dan keselamatan operasional

- Ikuti struktur Laravel, Inertia React dan TypeScript yang berlaku. Cocokkan penggunaan
  paket dengan versi terpasang. Gunakan tipe eksplisit dan nama kode dalam bahasa Inggris.
  Utamakan bahasa Indonesia untuk antarmuka, komentar dan dokumentasi.
- Batasi berkas kode hingga 500 baris, kecuali hasil generator, berkas kunci dependensi,
  migrasi dan data contoh pengujian. Pisahkan modul menurut tanggung jawab.
- Penambahan atau perubahan dependensi memerlukan alasan dan persetujuan terlebih dahulu.
- Sebelum menjalankan migrasi, pengisian data, pengujian yang mengubah basis data atau
  tindakan destruktif, jelaskan perintah, lingkungan, perubahan dan risiko kehilangan data.
  Peroleh izin eksplisit sesuai sasaran. Persetujuan menulis migrasi tidak mencakup eksekusi.

## Alur kerja dan pemeriksaan mutu

1. Ikuti `AGENTS.md` dan aturan sesuai jalur. Untuk tugas nontrivial, baca dokumentasi
   proyek, nyatakan asumsi, ajukan rencana beserta skenario uji dan tunggu persetujuan.
2. Hubungkan kebutuhan dengan skenario terukur. Tinjau hak akses, data sensitif,
   kompatibilitas dan kegagalan pada spesifikasi, rencana serta peninjauan perubahan.
3. Jalankan pengujian terdampak. Setelah perubahan PHP, jalankan
   `rtk vendor/bin/pint --dirty --format agent`. Jalankan `rtk composer ci:check`
   sebelum penyelesaian dengan basis data uji yang telah disetujui. Laporkan kegagalan
   atau pemeriksaan yang terhalang beserta dampaknya. Jangan mengklaim lulus tanpa bukti.

## Governance

Konstitusi ini menjadi acuan peninjauan proyek bersama `AGENTS.md`. Setiap usulan amendemen
wajib menyebut aturan yang berubah, alasan, dampak terhadap fitur lama dan langkah transisi.
Pemilik proyek menyetujui amendemen sebelum berlaku. Catat versi dan tanggal perubahan
serta tinjau kembali spesifikasi dan rencana terdampak.

Naikkan MAJOR untuk penghapusan atau perubahan prinsip yang tidak kompatibel, MINOR untuk
prinsip baru atau perluasan substantif, dan PATCH untuk koreksi tanpa perubahan makna.
Peninjau wajib memeriksa kepatuhan sebelum penggabungan. Penyimpangan memerlukan alasan,
batas penerapan dan persetujuan pemilik proyek yang tercatat.

**Version**: 1.0.0 | **Ratified**: 2026-12-28 | **Last Amended**: 2026-12-28

# Use Case Diagram · Mixasian Social Media Reporting

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

| Kegiatan                                                          | Superadmin              | Strategist                         |
| ----------------------------------------------------------------- | ----------------------- | ---------------------------------- |
| Kelola akun, status, peran dan penugasan                          | Semua                   | Tidak                              |
| Tambah, ubah atau nonaktifkan klien dan atur koneksi Meta         | Semua                   | Tidak                              |
| Cari klien dan lihat kondisi data                                 | Semua                   | Hanya klien yang ditugaskan        |
| Pilih periode, Generate, pratinjau, edit, unduh dan lihat riwayat | Semua klien             | Hanya klien yang ditugaskan        |
| Kirim PDF lewat WhatsApp                                          | Manual di luar aplikasi | Manual untuk klien yang ditugaskan |

Admin biasa berarti Strategist. Superadmin tidak memerlukan penugasan. Satu Strategist dapat menangani beberapa klien. Tanpa penugasan, tampilkan “Belum ada klien yang ditugaskan. Hubungi Superadmin.” Jangan tampilkan nama atau jumlah klien lain.

Pilih klien → tentukan tanggal mulai dan akhir → **Generate Report** → periksa pratinjau di web → edit bila perlu → periksa hasil revisi → **Unduh PDF** → kirim sendiri lewat WhatsApp.

```mermaid
flowchart LR
SA[Superadmin] --> A([Kelola akun, klien dan penugasan])
SA --> B([Akses semua klien])
ST[Strategist] --> C([Akses klien yang ditugaskan])
B --> D([Pilih periode dan Generate])
C --> D
D --> M[Meta]
D --> I[Layanan AI]
D --> E([Pratinjau])
E --> F([Edit bila perlu])
F --> E
E --> G([Unduh PDF])
G -.-> H[WhatsApp manual di luar aplikasi]
```

## 1. Akun dan penugasan klien

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

| ID   | Tindakan                      | Pelaku                                  |
| ---- | ----------------------------- | --------------------------------------- |
| UC01 | Masuk                         | Superadmin atau Strategist sesuai akses |
| UC02 | Kelola akun dan peran         | Superadmin                              |
| UC03 | Atur klien dan koneksi Meta   | Superadmin                              |
| UC04 | Tetapkan atau cabut penugasan | Superadmin                              |
| UC05 | Lihat klien yang diizinkan    | Superadmin atau Strategist sesuai akses |

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

## 2. Periode dan Generate Report

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

| ID   | Tindakan                      | Pelaku                                  |
| ---- | ----------------------------- | --------------------------------------- |
| UC06 | Pilih klien dan tanggal       | Superadmin atau Strategist sesuai akses |
| UC07 | Mulai Generate                | Superadmin atau Strategist sesuai akses |
| UC08 | Periksa akun dan izin Meta    | Aplikasi atas permintaan pengguna       |
| UC09 | Ambil data dan pantau progres | Aplikasi atas permintaan pengguna       |

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017
Uji U05, U06, U07, U08, U09, U24, U25
Kasus penggunaan UC06, UC07, UC08, UC09

## 3. Kondisi Data, metrik dan Top 3 Organik

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan hanya konten dengan tayangan organik terverifikasi.

| ID   | Tindakan                                        | Pelaku                                  |
| ---- | ----------------------------------------------- | --------------------------------------- |
| UC10 | Periksa kelengkapan                             | Aplikasi atas permintaan pengguna       |
| UC11 | Hitung perubahan dan format                     | Aplikasi atas permintaan pengguna       |
| UC12 | Pilih maksimal tiga konten organik per platform | Aplikasi atas permintaan pengguna       |
| UC13 | Cocokkan dengan Business Suite                  | Superadmin atau Strategist sesuai akses |

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Saat ini peringkat hanya memuat konten organik. Top 3 Ads Performance akan memakai daftar konten iklan tersendiri pada tahap berikutnya.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016
Uji U10, U11, U12, U13, U14, U15
Kasus penggunaan UC10, UC11, UC12, UC13

## 4. Analisis dan penyusunan laporan

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

| ID   | Tindakan                       | Pelaku                            |
| ---- | ------------------------------ | --------------------------------- |
| UC14 | Susun bukti per platform       | Aplikasi atas permintaan pengguna |
| UC15 | Buat ringkasan dan rekomendasi | Aplikasi atas permintaan pengguna |
| UC16 | Periksa klaim                  | Aplikasi atas permintaan pengguna |
| UC17 | Simpan versi laporan           | Aplikasi atas permintaan pengguna |

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014
Uji U10, U16, U23, U24
Kasus penggunaan UC14, UC15, UC16, UC17

## 5. Pratinjau dan edit manual

Aktifkan **Unduh PDF** setelah pengguna membuka pratinjau versi terbaru dan semua halaman berhasil ditampilkan. Jika ia mengubah teks, nonaktifkan unduhan sampai perubahan dibatalkan atau revisi disimpan dan ditinjau kembali. Periksa ulang akses dan versi di server saat mengunduh.

| ID   | Tindakan                 | Pelaku                                  |
| ---- | ------------------------ | --------------------------------------- |
| UC18 | Buka pratinjau web       | Superadmin atau Strategist sesuai akses |
| UC19 | Edit teks                | Superadmin atau Strategist sesuai akses |
| UC20 | Batalkan perubahan       | Superadmin atau Strategist sesuai akses |
| UC21 | Simpan dan tinjau revisi | Superadmin atau Strategist sesuai akses |

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Pengguna lain harus membuka v2 sebelum melanjutkan.

Kebutuhan FR-010, FR-012, FR-017, FR-018
Uji U04, U16, U17, U18, U19, U20, U21
Kasus penggunaan UC18, UC19, UC20, UC21

## 6. Unduhan PDF dan WhatsApp

Tahap awal berakhir di unduhan PDF. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan PDF secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

| ID   | Tindakan                   | Pelaku                                  |
| ---- | -------------------------- | --------------------------------------- |
| UC22 | Periksa hak unduh          | Aplikasi atas permintaan pengguna       |
| UC23 | Siapkan PDF                | Aplikasi atas permintaan pengguna       |
| UC24 | Unduh PDF                  | Superadmin atau Strategist sesuai akses |
| UC25 | Lihat riwayat laporan      | Superadmin atau Strategist sesuai akses |
| UC26 | Bagikan manual di WhatsApp | Superadmin atau Strategist sesuai akses |

Setelah mengunduh PDF, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019
Uji U03, U04, U17, U20, U21, U22, U23, U26
Kasus penggunaan UC22, UC23, UC24, UC25, UC26

[PRD versi 2](PRD-versi-2.md) · [Spesifikasi](../specs/001-generate-reports/spec.md) · [Alur aplikasi](FLOWCHART.md) · [ERD](ERD.md) · [Use case](USE_CASE_DIAGRAM.md)

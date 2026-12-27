# Status pengujian dan rencana validasi

**51 dari 63 request lulus kedua pemeriksaan.** Enam mendapat HTTP 200 tanpa data yang dibutuhkan. Enam ditolak Meta. Newman 6.2.3 menjalankan 126 pemeriksaan, 108 lulus dan 18 gagal. Kode keluar 1 mencerminkan kegagalan pemeriksaan.

Akun Oka Mixasian, Graph API v27.0. Eksekusi final berlangsung 21 Desember 2026 pukul 16.40–16.41 WITA.

| Request  | Hasil                                                               | Tindakan                                                                  |
| -------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| F07      | HTTP 400, #100. Meta menolak page_consumptions_by_consumption_type. | Jangan gunakan untuk Link clicks. Pertahankan sebagai tes kompatibilitas. |
| S01–S05  | HTTP 400, #10. Meta menyebut penonton Story belum cukup.            | Ulangi dengan Story aktif yang memiliki lebih banyak penonton.            |
| I01, I03 | HTTP 200, daftar kosong pada dua metrik pengikut.                   | Coba akun yang memenuhi syarat. Jangan catat nol.                         |
| D02      | HTTP 200, daftar anak kosong pada foto tunggal.                     | Gunakan ID carousel dan jalankan D02 sendiri.                             |
| P04, P05 | HTTP 200, rincian klik dan reaksi berupa objek kosong.              | Uji post yang punya aktivitas terukur.                                    |
| P06      | HTTP 200 tanpa shares.                                              | Biarkan nilai tidak tersedia. M22 hanya memeriksa komentar dan reaksi.    |

## Rekap per folder

| Folder             | Request | Lulus | Data kurang | Ditolak |
| ------------------ | ------: | ----: | ----------: | ------: |
| 01 Koneksi         |       5 |     5 |           0 |       0 |
| 02 Facebook Page   |      11 |    10 |           0 |       1 |
| 03 Facebook Post   |       9 |     6 |           3 |       0 |
| 04 Instagram Akun  |      14 |    12 |           2 |       0 |
| 05 Instagram Media |      11 |    10 |           1 |       0 |
| 06 Instagram Story |       6 |     1 |           0 |       5 |
| 07 Periode         |       7 |     7 |           0 |       0 |

## Validasi minggu pertama

1. Samakan akun, zona waktu, cakupan iklan dan batas tanggal. R01–R07 memakai since 2026-12-01 dan until 2026-12-21. Tiga seri Facebook memuat 20 titik per metrik. Empat agregat Instagram bernilai nol. Ini periode parsial.
2. Ulangi kasus pada tabel kendala dan cocokkan sembilan kandidat dengan ekspor Business Suite.
3. Pertahankan label total bila angka mencakup promosi. Jangan jumlahkan penonton unik harian.
4. Gunakan ID request untuk mencari bukti pada dokumen 06.
5. Gunakan sheet **Validasi**. Isi C–G dengan akun, periode dan zona waktu, cakupan, nilai API, serta nilai Business Suite tanpa pembulatan. H–J menghitung selisih bertanda, persentase absolut terhadap Business Suite dan kecocokan angka. Catat bukti serta penjelasan di K.
6. Periksa definisi dan cakupan bersama Rekan 1 sebelum menandai **Tervalidasi**. Dua angka nol yang sama tidak membuktikan akurasi pada akun aktif. Jika pembanding nol, persentase ditandai `n.a.` dan selisih absolut masih bisa diperiksa dari kolom H.

## Kriteria penerimaan berikutnya

| Tahap    | Skenario                                                  | Bukti yang diperlukan                                                                                                                              |
| -------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Minggu 2 | Buka halaman, ubah tanggal dan pilih klien                | Log menunjukkan nol permintaan data Meta sebelum Generate.                                                                                         |
| Minggu 2 | Generate rentang khusus dan satu bulan penuh              | Catat batas tanggal, pembanding, status tiap platform, jumlah konten unik dan Top 3 Organik. Pastikan iklan dan Views Total tidak masuk peringkat. |
| Minggu 2 | Uji akun Strategist sebelum dan sesudah penugasan dicabut | Daftar dan tautan langsung mematuhi akses.                                                                                                         |
| Minggu 3 | Pratinjau, edit dan unduh                                 | Cocokkan tiga rekomendasi, versi dan isi PDF. Tidak ada permintaan data Meta tambahan.                                                             |
| Minggu 3 | Koneksi atau halaman sumber gagal                         | Tampilkan alasan dan tahan unduhan hingga data lengkap.                                                                                            |
| Minggu 3 | Simulasikan serah terima                                  | Periksa PDF yang siap dilampirkan secara manual melalui WhatsApp.                                                                                  |

Langkah di atas adalah rencana pengujian aplikasi. Hasil API sebelumnya hanya mencakup operasi baca.

### Uji Ads Performance pada tahap berikutnya

Saat fitur iklan tersedia, tambahkan iklan dengan tayangan lebih tinggi daripada semua publikasi organik. Pastikan iklan hanya dinilai di Ads Performance. Jika data iklan kosong atau aksesnya ditolak, urutan organik tidak berubah. Setelah metrik iklan disepakati, uji pemilihan maksimal tiga iklan dari daftar iklan saja. Metrik pengurutan iklan masih perlu ditentukan.

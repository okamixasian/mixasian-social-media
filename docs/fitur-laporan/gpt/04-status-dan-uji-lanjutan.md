# 04 · Status awal dan rencana validasi Rekan 2

| Tahap                                     | Cakupan                       | Hasil                                                                                                                          |
| ----------------------------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Newman dengan API Meta · 21 Desember 2026 | 63 request lama, termasuk F07 | 51 lulus, 6 HTTP 200 tanpa data lengkap, 6 ditolak. 108 dari 126 pemeriksaan lulus.                                            |
| Uji ulang terarah dengan API Meta         | 20 dari 63 request            | 13 lulus, 6 belum lengkap, 1 ditolak (F07). S01–S05 berhasil.                                                                  |
| Koleksi 22 Desember 2026                  | 73 GET dalam 8 folder         | 62 ID lama dipertahankan, F07 dikeluarkan, 11 ID baru. Belum ada run live penuh versi ini.                                     |
| Simulasi lokal Newman                     | 73 GET dengan respons buatan  | Skenario positif lulus. Skenario negatif mendeteksi 7 kasus, 8 request tanpa objek dilewati. Tanpa token tidak ada pengiriman. |

**Akun uji** Oka Mixasian dan @oka.mixasian. Angka L’Graine hanya contoh kebutuhan. S01 views 6, S02 reach 5, S03 replies 0, S04 shares 0 dan S05 total_interactions 0.

## Bukti tambahan dari tim

[Catatan uji 22 Desember](../gemini/04-status-pengujian-dan-rencana-lanjut.md) menyebut P04 menghasilkan satu klik tautan pada post berbeda, serta navigation 6 dan link_clicks 0 pada Story. Ada respons iklan dan Pixel kosong. Temuan ini membantu memilih sampel berikutnya. Angka tersebut tidak masuk rekap Newman di atas karena aset, parameter dan eksekusinya berbeda. Status “Belum diuji” pada katalog mengacu pada koleksi GPT.

## Prioritas berikutnya

1. Uji I01, I03 dan I11 pada akun dengan cukup pengikut. Cocokkan followers akhir bulan dan pertumbuhan bersih dengan Rekan 1.
2. Uji F08 dan P07 pada konten dengan riwayat promosi yang diketahui. Periksa struktur pemisahan iklan. Cocokkan P04 dengan aktivitas post, I10 dengan situs dan S07 dengan Story bertautan.
3. Uji satu carousel, foto, Reel dan Story aktif. Bandingkan daftar publikasi lengkap dengan kalender konten. Simpan tautan dan tanggal ukur serta bukti tayangan organik untuk Top 3 tiap platform.
4. Jalankan B01–B04 dan X01 hanya bila ada akun iklan dan Pixel yang diizinkan. Dokumentasikan kekosongan terpisah dari kegagalan organik.

## Validasi minggu pertama

1. Samakan akun, zona waktu, cakupan iklan dan batas tanggal. Pada uji awal R01–R07 memakai since 2026-12-01 dan until 2026-12-21. Tiga seri Facebook memuat 20 titik per metrik. Empat agregat Instagram bernilai nol. Ini periode parsial.
2. Ulangi kasus pada tabel kendala dan cocokkan sembilan kandidat dengan ekspor Business Suite.
3. Pertahankan label total bila angka mencakup promosi. Jangan jumlahkan penonton unik harian.
4. Cari ID di dokumen 01 untuk kontrak dan 06 untuk bukti. Simpan tangkapan layar tersensor beserta waktu ukur.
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

# Rekan 2 · Kelayakan Meta API untuk laporan bulanan

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

**22 Desember 2026 · Facebook Page dan Instagram Professional melalui Facebook Login · v27.0**

Sembilan dari 12 kartu akun L’Graine memiliki kandidat dengan angka dari akun uji. Masih perlu pembanding untuk Link clicks Facebook, Link clicks Instagram dan Follows Instagram. Tim masih perlu mencocokkan hasil dengan ekspor Business Suite pada aset dan periode yang sama. Data iklan dan Pixel dipisahkan dari laporan organik.

## Empat keluaran hari pertama

| Dokumen                                                | Cara menggunakan                                                              |
| ------------------------------------------------------ | ----------------------------------------------------------------------------- |
| [01 · Endpoint dan izin](01-endpoint-dan-izin.md)      | Cari ID, salin path GET, cek token, izin dan tautan resmi per request.        |
| [02 · Pemetaan metrik](02-pemetaan-metrik.md)          | Cocokkan kartu akun, konten, Story, Linktree dan iklan dengan laporan contoh. |
| [03 · Kendala dan batasan](03-kendala-dan-batasan.md)  | Periksa metrik lama, cakupan angka dan tindakan saat data tidak lengkap.      |
| [04 · Status pengujian](04-status-dan-uji-lanjutan.md) | Tentukan prioritas pengujian dan kriteria validasi bersama Rekan 1.           |

## Paket kerja bersama

- [Workbook Excel](05-metrik-dan-validasi.xlsx) memuat 70 baris kebutuhan dan kandidat. Mulai dari **Metric Inventory**, **API Feasibility** dan **Insight Mapping**. Gunakan **Validasi** untuk 18 perbandingan. **Koleksi aktif** menghubungkan ID dengan sumber. **Uji ulang** dan **Uji live** memisahkan dua eksekusi historis.
- [Paket impor Postman](postman/Mixasian-Postman.zip) memuat koleksi dan environment kosong untuk token. Ikuti [panduan](postman/README.md). Delapan folder terdiri dari 68 permintaan inti dan pendukung serta 5 permintaan iklan dan Pixel opsional.
- [Bukti tersensor](06-bukti-uji-tersensor.md) memuat 23 contoh manual, eksekusi awal dan ringkasan uji ulang. [JSON awal](postman/hasil-live.json) dipertahankan sebagai bukti 63 request lama.

| Tahap                                     | Cakupan                       | Hasil                                                                                                                          |
| ----------------------------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Newman dengan API Meta · 21 Desember 2026 | 63 request lama, termasuk F07 | 51 lulus, 6 HTTP 200 tanpa data lengkap, 6 ditolak. 108 dari 126 pemeriksaan lulus.                                            |
| Uji ulang terarah dengan API Meta         | 20 dari 63 request            | 13 lulus, 6 belum lengkap, 1 ditolak (F07). S01–S05 berhasil.                                                                  |
| Koleksi 22 Desember 2026                  | 73 GET dalam 8 folder         | 62 ID lama dipertahankan, F07 dikeluarkan, 11 ID baru. Belum ada run live penuh versi ini.                                     |
| Simulasi lokal Newman                     | 73 GET dengan respons buatan  | Skenario positif lulus. Skenario negatif mendeteksi 7 kasus, 8 request tanpa objek dilewati. Tanpa token tidak ada pengiriman. |

**Keputusan teknis.** F07 dikeluarkan dari koleksi. F08 dan P07 menguji pemisahan tayangan iklan, I10 dan I11 menguji situs dan posisi pengikut, S06 dan S07 menguji navigasi serta tautan Story. B01–B04 dan X01 dipakai untuk lampiran. D01 menambahkan media_url opsional.

**Acuan internal** · [Alur Day 1](../alur-development-task-day-1.md) · [Brief](../Brief_Magang_Mixasian_Social_Media_Reporting.docx.md) · [Contoh L’Graine](../REPORT-L%27GRAINE-NOV-2026.pdf).

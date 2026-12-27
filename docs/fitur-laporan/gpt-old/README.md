# Mixasian Social Media Reporting

**Pemakaian di aplikasi.** Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan. Tanggal pada contoh uji hanya ilustrasi. Gunakan tanggal mulai dan tanggal akhir yang dipilih pengguna dalam zona klien, periksa semua halaman dan jelaskan bagian periode yang tidak tersedia. Pengujian manual di Postman terpisah dari alur aplikasi.

## Rekan 2 · Hasil pengujian Meta API

**51 dari 63 request lulus kedua pemeriksaan.** Enam mendapat HTTP 200 tanpa data yang dibutuhkan. Enam ditolak Meta. Newman 6.2.3 menjalankan 126 pemeriksaan, 108 lulus dan 18 gagal. Kode keluar 1 mencerminkan kegagalan pemeriksaan.

Akun Oka Mixasian, Graph API v27.0. Eksekusi final berlangsung 21 Desember 2026 pukul 16.40–16.41 WITA.

Sembilan dari 12 metrik akun mempunyai kandidat yang menghasilkan angka. Link clicks kedua platform belum punya padanan penuh. Follows Instagram belum menghasilkan data. Validasi Business Suite masih terbuka.

**[Panduan impor dan eksekusi](postman/README.md)** · [Koleksi](postman/Mixasian.postman_collection.json) · [Environment](postman/Mixasian.postman_environment.json) · [Hasil JSON tersensor](postman/hasil-live.json)

| Dokumen                                                         | Penggunaan                                                                                                                                                                           |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| [01. Endpoint dan izin](01-endpoint-dan-izin.md)                | Telusuri 63 request, token, izin dan persiapan App Review.                                                                                                                           |
| [02. Pemetaan metrik](02-pemetaan-metrik.md)                    | Cocokkan laporan L’Graine dengan metrik akun, konten dan hitungan bulanan.                                                                                                           |
| [03. Kendala dan batasan](03-kendala-dan-batasan.md)            | Bedakan nilai nol, data hilang, angka total dan keterbatasan sampel.                                                                                                                 |
| [04. Status dan uji lanjutan](04-status-dan-uji-lanjutan.md)    | Jalankan validasi minggu pertama dan cek skenario demo minggu kedua serta ketiga.                                                                                                    |
| [05. Workbook metrik dan validasi](05-metrik-dan-validasi.xlsx) | Filter 41 kebutuhan pada Metric Inventory dan API Feasibility. Lihat hasil per request pada Uji live. Gunakan Insight Mapping untuk analisis dan Validasi untuk membandingkan hasil. |
| [06. Bukti uji tersensor](06-bukti-uji-tersensor.md)            | Periksa respons sesuai nomor uji. Masih memuat identitas aset untuk penggunaan internal.                                                                                             |

**Arti status.** Diterima berarti field atau nilai muncul. Sebagian berarti ada field yang hilang. Belum diuji berarti belum ada request yang membuktikan metrik tersebut. Belum dihitung berarti data masukan belum lengkap. Tervalidasi memerlukan pembanding dengan definisi, cakupan dan periode yang sama.

**Sumber.** [Brief magang](../Brief_Magang_Mixasian_Social_Media_Reporting.docx.md), [tugas hari pertama](../alur-development-task-day-1.md), [laporan L’Graine](../REPORT-L%27GRAINE-NOV-2026.pdf).

**Keamanan.** Log asli memuat token akses. Jangan membagikan atau mengunggahnya. Gunakan dokumen 06 untuk pemeriksaan internal. Jika token sempat terekspos, cabut akses dan buat token pengganti.

# Implementation Plan: Laporan Facebook dan Instagram Mixasian

**Branch Git** `main` · **Fitur Spec Kit** `001-generate-reports` · **Tanggal** 2026-12-28
· [Spesifikasi aktif](spec.md) · [PRD](../../docs/fitur-laporan/PRD.md)

## Summary

Bangun modul laporan di aplikasi Mixasian yang sudah berjalan. Gunakan sumber uji
untuk membangun dan memeriksa seluruh alur hingga PDF dan DOCX. Kode pembaca Meta dan pemanggil
AI dapat diuji dengan respons sintetis sebelum layanan diaktifkan. Validasi langsung
berjalan pada pilot internal berizin dan tidak menghalangi developeran lokal.

**Keputusan utama.** Gunakan satu proses pengambilan per klien dan tanggal, satu
kumpulan bukti yang dapat dipakai oleh banyak revisi, serta satu PDF dengan akses terbatas per versi. Buat DOCX saat diminta.
Hanya Generate yang memulai pembacaan data laporan dari Meta. Perubahan teks,
kunjungan ulang dan unduhan tidak memicu biaya pengambilan atau analisis tambahan.

```mermaid
flowchart TD
    UI["Inertia dan React"] -->|Generate| Guard["Sesi, peran, klien dan tanggal"]
    Guard --> Run["Proses tersimpan"]
    Tick["Scheduler atau cron privat"] --> Step["Pemroses satu langkah"]
    Step -->|Klaim| Run
    Run -->|Proses aktif| Meta["Pembaca Meta per platform"]
    Meta --> Facts["Metrik dan bukti terverifikasi"]
    Facts -->|Data utama gagal| Stop["Kondisi Data dan pemulihan"]
    Facts -->|Layak| AI["Draf AI"]
    AI -->|Gagal| Manual["Penulisan manual"]
    AI --> Verify["Validasi narasi dan bukti"]
    Manual --> Verify
    Verify --> Draft["Draf dan editor template"]
Draft -->|Generate New Report| Version["Versi unik dengan template yang tersimpan per versi"]
    Version --> PDF["Blade dan Dompdf"]
    PDF --> File["PDF dengan akses terbatas"]
    File --> Preview["Preview PDF.js"]
    Preview -->|Revisi teks| Verify
    Preview -->|Semua halaman tampil| Download["Cek ulang akses dan versi"]
    Download -->|File yang sama| User["Unduh PDF"]
    Download -->|DOCX| Word["ReportDocx dari isi versi yang sama"]
    Version --> Word
    Word --> Doc["Periksa ulang akses lalu kirim DOCX"]
```

### Batas tahap awal

- Admin bertindak sebagai Superadmin. Team otomatis menjadi Strategist sesuai penugasan.
  Pengguna mengirim sendiri melalui WhatsApp. Tidak ada status kirim, persetujuan PIC,
  integrasi WhatsApp, email atau pembuatan laporan otomatis.
- Laporan berjalan boleh diunduh dengan tanda sementara dan waktu ukur pada setiap
  halaman. Pembanding penuh terlihat, perubahan antarperiode N/A dan tanpa klaim tren.
- Masa simpan tiap versi 12 bulan. Kedua peran yang berhak dapat menulis manual saat
  AI gagal. Tiga rekomendasi berbukti dan preview tetap wajib.

### Integrasi UI dan versi laporan

Ikuti [panduan Reports](../../docs/fitur-laporan/DESIGN.md#navigasi-reports). Gunakan sidebar dan client selector yang ada, bukan layout baru. Pisahkan daftar kelompok, modal tanggal, tab detail, tabel perbandingan, editor template dan PDF viewer. Pertahankan bukti pada server. Gunakan satu komponen untuk navigasi detail draf dan versi. Kondisi Data merupakan panel Overview. Jangan mereplikasi simulasi peran, menu email atau halaman autentikasi Stitch.

Pisahkan tiga operasi. Generate Report mengumpulkan bukti seluruh kanal dan menghasilkan draf. Generate New Report memvalidasi isi serta template dan menyimpan satu versi unik. Download menyajikan versi pilihan setelah preview, tanpa meminta data lagi. Lihat [kontrak web](contracts/web.md#reports-dan-detail). Hitung Top 3 Ads secara terpisah bila cakupan terbukti. Uji jalur tanpa izin Ads sebelum pilot. Pertahankan lima tabel dan dependensi yang direncanakan. Gunakan kontrol pengurutan bawaan browser dan tombol keyboard.

## Technical Context

| Area                      | Keputusan dan versi acuan                                                                                                                                                             |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Bahasa dan runtime        | PHP 8.5.13 lokal, TypeScript 5.9, React 19.3. Gunakan versi lockfile proyek.                                                                                                          |
| Backend                   | Laravel 13.49, Fortify 1.45, Inertia Laravel 3.8, Wayfinder 0.1.23. Controller tipis, Form Request, policy, Eloquent, HTTP client dan scheduler bawaan.                               |
| Frontend                  | Inertia React 3.12, Tailwind 4.3, Vite Plus, komponen lokal. Props untuk data halaman dan state lokal untuk editor. Polling parsial saat proses aktif.                                |
| Penyimpanan               | MySQL 8.4 di CI, PostgreSQL 17 di Docker, SQLite untuk uji cepat. Disk laporan privat persisten atau R2 privat terpisah bila perlu.                                                   |
| Integrasi                 | Graph API memakai versi konfigurasi proyek, default v27.0. Usulan OpenAI Responses dengan GPT-5.4 mini dan keluaran terstruktur.                                                      |
| Paket baru yang diusulkan | Composer dompdf/dompdf untuk PDF server dan phpoffice/phpword untuk DOCX, pnpm pdfjs-dist untuk preview per halaman. Ketiganya memerlukan persetujuan sebelum dipasang.               |
| Pengujian                 | PHPUnit 12.5.47, tes Feature dan Unit, isolasi HTTP, waktu dan disk. PHPStan, Pint, TypeScript, lint, build dan pengujian browser.                                                    |
| Target                    | Aplikasi web pada Linux dengan scheduler atau shared hosting tanpa daemon. Pengembangan Windows/Laragon.                                                                              |
| Skala dan kinerja         | Pilot 10 klien, halaman pertama tampil dalam 3 detik pada 19/20 pembukaan laporan siap, 2 pengguna masing-masing maksimal 10 menit aktif, 8 kombinasi metrik.                         |
| Batas                     | Tidak mengubah perilaku antrean publikasi. Tanpa Redis, layanan PDF eksternal, API publik atau framework frontend kedua. Maksimal 500 baris per file kode sesuai pengecualian proyek. |

Versi paket backend diperiksa lewat Composer. Frontend mengacu ke rentang dalam
[package.json](../../package.json). Alasan, biaya, prasyarat dan pilihan cadangan
ada dalam [riset](research.md). Target kinerja adalah kriteria penerimaan yang akan diuji.

## Constitution Check

[Konstitusi v1.0.0](../../.specify/memory/constitution.md) diperiksa sebelum riset
dan setelah penyusunan model serta kontrak. Status berikut menilai rancangan.

| Prinsip                     | Sebelum riset | Setelah desain dan bukti yang disyaratkan                                                                |
| --------------------------- | ------------- | -------------------------------------------------------------------------------------------------------- |
| I. Isolasi klien            | Lulus         | Lulus. Pemeriksaan per permintaan, properti bersama, pemroses dan file. U01–U04, U17.                    |
| II. Kerahasiaan             | Lulus         | Lulus. Token tetap terenkripsi, bukti minimum, disk privat, kendali penyedia dan retensi. U09, U16, U24. |
| III. Ketertelusuran         | Lulus         | Lulus. Snapshot data, waktu ukur, status per sumber, nomor versi dan peristiwa. U08–U15, U21–U26.        |
| IV. Kompatibilitas          | Lulus         | Lulus. Perubahan aditif, izin laporan terpisah, pemicu terisolasi, uji regresi publikasi.                |
| V. Penerimaan dan pemulihan | Lulus         | Lulus. Skenario positif dan negatif, pemulihan tiap tahap, dua profil database dan uji pengguna.         |

**Syarat implementasi.** Tinjau ulang sebelum perubahan kode. Dapatkan persetujuan paket,
perubahan perilaku akun dan eksekusi migrasi secara terpisah. Uji akses eksternal,
izin Meta, penggunaan AI dan retensi sebelum aktivasi produksi. Rancangan tidak
memberi izin menjalankan perubahan tersebut.

## Project Structure

### Documentation (this feature)

| File                                                     | Fungsi                                                 |
| -------------------------------------------------------- | ------------------------------------------------------ |
| [spec.md](spec.md)                                       | Kebutuhan dan lima keputusan pengguna                  |
| [research.md](research.md)                               | Pertimbangan teknis dan alternatif                     |
| [data-model.md](data-model.md)                           | Kolom, relasi, transaksi, transisi dan penghapusan     |
| [contracts/web.md](contracts/web.md)                     | Rute, formulir, status, preview dan kesalahan          |
| [contracts/integrations.md](contracts/integrations.md)   | Pemicu, definisi angka, sumber Meta, AI, PDF dan DOCX  |
| [quickstart.md](quickstart.md)                           | Panduan validasi serta matriks U01–U26 dan SC-01–SC-07 |
| [checklists/requirements.md](checklists/requirements.md) | Mutu spesifikasi asal                                  |

### Source Code (repository root)

Struktur berikut adalah target implementasi. Pertahankan lokasi fitur lama dan buat
file baru hanya saat tanggung jawabnya dipakai.

```text
app/
  Http/Controllers/        ReportController, ReportRunController, ReportVersionController, ReportFileController
  Http/Requests/           GenerateReportRequest, SaveReportVersionRequest
  Models/                  Report, ReportRun, ReportItem, ReportVersion, ReportEvent
  Policies/                ReportPolicy
  Services/Reports/        ReportPeriod, StartReport, AdvanceReport, MetaReportReader
                           ReportMetrics, ReportNarrative, SaveReportVersion, ReportDocument, ReportPdf, ReportDocx
  Console/Commands/        pemicu CLI dan pembersihan
config/                    services.php, filesystems.php, pengaturan fitur
database/migrations/       perubahan aditif dan indeks
resources/
  js/pages/reports/        index.tsx, show.tsx, preview.tsx
  js/components/           pemilih periode, kondisi data, editor dan PDF viewer
  js/types/                report.ts
  views/reports/           pdf.blade.php dan bagian halaman bila diperlukan
routes/                    web.php, console.php
tests/                     Unit/Reports, Feature/Reports
```

**Pembagian tanggung jawab.** Controller mengotorisasi, menerima data tervalidasi
dan memberi respons. ReportPeriod menentukan kedua rentang. StartReport menangani
kunci dan permintaan ganda. AdvanceReport menjalankan satu langkah dan menyimpan posisi.
MetaReportReader hanya membaca serta menormalisasi sumber. ReportMetrics menghitung
secara deterministik. ReportNarrative memeriksa bukti baik dari AI maupun pengguna.
SaveReportVersion menangani konflik dan penyimpanan. ReportDocument menyusun isi bersama untuk tampilan dan kedua ekspor. ReportDocx
membuat salinan sementara tanpa menyentuh status PDF. ReportPdf membuat satu PDF
per versi. Pisahkan pemanggil AI dari pemeriksa narasi jika logika jaringan berkembang.

Gunakan relasi Eloquent langsung. Hindari repository generik, pembungkus HTTP berlapis,
duplikasi rumus di React dan abstraksi untuk penyedia kedua yang belum diperlukan.

### Komponen lama yang dipakai ulang

| Komponen                                                                                                                                         | Cara memakai dan batas perubahan                                                                                                                        |
| ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [UserController](../../app/Http/Controllers/UserController.php), [halaman tim](../../resources/js/pages/users/index.tsx)                         | Pertahankan penugasan. Tambahkan perubahan peran, status dan konfirmasi dampak pada akses.                                                              |
| [ClientController](../../app/Http/Controllers/ClientController.php), [ClientMetaController](../../app/Http/Controllers/ClientMetaController.php) | Gunakan status, pemilihan pasangan dan Connect Meta yang ada. Tambahkan zona laporan serta petunjuk pemulihan.                                          |
| [VisibleClients](../../app/Services/VisibleClients.php) dan [middleware Inertia](../../app/Http/Middleware/HandleInertiaRequests.php)            | Gunakan pola daftar terbatas. Terapkan batas laporan juga pada sidebar, jumlah, cache dan avatar. Jangan menghubungi Meta saat membuka halaman laporan. |
| [MetaGraph](../../app/Services/MetaGraph.php)                                                                                                    | Gunakan authenticatedRequest dengan kredensial koneksi tersimpan. Hindari pemanggilan yang sekaligus mengambil profil.                                  |
| [ClientInsights](../../app/Services/ClientInsights.php), [jadwal](../../routes/console.php)                                                      | Biarkan statistik dan sinkronisasi publikasi lama berjalan sendiri. Laporan membutuhkan seluruh publikasi akun dan definisi metrik berbeda.             |
| [Komponen UI](../../resources/js/components/ui)                                                                                                  | Gunakan tabel, tombol, dialog, label, skeleton, textarea dan notifikasi yang sudah ada.                                                                 |
| [CronController](../../app/Http/Controllers/CronController.php)                                                                                  | Adopsi pola autentikasi dan batas waktu. Gunakan jalur serta kunci terpisah untuk laporan.                                                              |

Pembaca laporan mengambil daftar publikasi kedua akun dari Meta untuk setiap rentang.
Jumlah unggahan lokal tidak memengaruhi Generate. Proses ini tidak menjalankan
`content:reconcile` atau mengubah jadwal, status penerbitan maupun statistik lokal.

Pertahankan transaksi [FacebookSchedule](../../app/Services/FacebookSchedule.php)
di kedua jalur perubahan status klien, termasuk [ClientWorkspaceController](../../app/Http/Controllers/ClientWorkspaceController.php),
serta saat mengganti Page, memutus koneksi atau menghapus klien. Setelah transaksi
berhasil, hentikan pengambilan yang kehilangan konteks. Hanya penghapusan klien
yang memicu pembersihan seluruh laporannya melalui [prosedur penghapusan](data-model.md#retensi-dan-penghapusan).

## Urutan developeran yang disarankan

| Tahap                           | Lingkup terkecil yang bisa didemonstrasikan                                                                                      | Pemeriksaan keluar                                                                                                   |
| ------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| 1. Bukti kelayakan              | Gunakan contoh tersensor, PDF dan DOCX panjang dan uji pemicu di lingkungan uji.                                                 | Inventarisasi 8 metrik, izin yang diperlukan, font, memori, waktu render dan privasi disk tanpa akses Meta langsung. |
| 2. Akses dan periode            | Hubungkan halaman laporan ke pengguna dan klien, validasi waktu, status dan penggabungan klik.                                   | U01–U08. Dua pengguna membuka proses sama. Daftar dan avatar aman saat cache kosong.                                 |
| 3. Alur lengkap dengan data uji | Gunakan mock HTTP response dalam tes, hitung bukti, simpan narasi manual, tampilkan PDF, unduh kedua format dan uji revisi.      | U11–U14, U17–U23. Satu perhitungan, dua format, tidak ada data sintetis di produksi.                                 |
| 4. Validasi langsung            | Jalankan pilot Mixasian setelah izin akun dan pengolahan data siap. Gunakan bukti U15 untuk delapan kombinasi dan uji pemulihan. | T092 wajib sebelum rilis eksternal. Uji lokal US4 dapat selesai sebelum persetujuan Meta.                            |
| 5. Pilot dan rilis terbatas     | Verifikasi usia data, riwayat, uji aksesibilitas, beban, audit dan regresi penerbitan.                                           | U01–U26, SC-01–SC-07, CI dan persetujuan penggunaan layanan eksternal.                                               |

Ikuti [urutan tugas](tasks.md). T068 memeriksa delapan contoh sintetis. T092
memeriksa bukti dari akun yang diizinkan. Hasil sintetis tidak menggantikan bukti pilot.

## Operasi dan peluncuran

- Gunakan feature flag yang secara default nonaktif, pilihan pemicu CLI atau HTTP, disk privat,
  daftar model serta batas waktu di konfigurasi. Simpan kunci penyedia dan cron sebagai
  rahasia lingkungan. Dahulukan akun Mixasian untuk pilot. Jangan kirim data klien ke
  penyedia sebelum kebijakan privasi dan izin penggunaannya ditinjau.
- Terapkan skema aditif, zona dan pemicu. Setelah pemeriksaan disk dan persetujuan
  pilot, aktifkan modul hanya untuk ID klien internal melalui REPORTS_CLIENT_IDS.
  Terapkan [aturan pilot](contracts/integrations.md#trigger-dan-batas-waktu-proses)
  di semua jalur. Tambah klien eksternal satu per satu setelah T092 dan T093.
  Cegah Generate baru jika pemicu tidak sehat.
  Gunakan status tersimpan untuk menjelaskan kemacetan dan menampilkan hasil terdahulu.
- Saat gangguan, hentikan permintaan baru, selesaikan atau batalkan pekerjaan aktif
  secara terkendali. Jika ada kebocoran akses, tutup juga preview dan unduhan.
  Pulihkan versi aplikasi lama tanpa menghapus tabel atau file. Pertahankan retensi
  serta pemeriksaan penghapusan meskipun fitur dimatikan.
- Sebelum aktivasi ulang, periksa klaim kedaluwarsa, file yang tidak lagi dirujuk, hak akses dan
  stabilitas publikasi. Checklist, ukuran keberhasilan dan langkah uji tersedia dalam
  [quickstart](quickstart.md).

## Complexity Tracking

Tidak ada penyimpangan konstitusi pada desain. Kompleksitas yang perlu diukur saat pilot
adalah pemrosesan bertahap dan pelacakan halaman PDF. Keduanya melayani kebutuhan
pemulihan proses dan pencegahan unduhan sebelum preview. Tunda infrastruktur tambahan
sampai hasil pengukuran menunjukkan hambatan yang tidak dapat ditangani rancangan ini.

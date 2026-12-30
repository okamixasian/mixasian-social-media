# Flowchart · Mixasian Social Media Reporting

Pilih klien → Reports → Generate Report → periksa draf dan template → Generate New Report → pratinjau lengkap → unduh PDF atau DOCX.

```mermaid
flowchart TD
 A([Masuk]) --> B{Superadmin?}
 B -->|Ya| C[Kelola pengguna, klien dan penugasan atau pilih klien]
 B -->|Tidak| D[Hanya klien penugasan aktif]
 C --> E[Pilih klien dan rentang tanggal]
 D -->|Ada klien| E
 D -->|Kosong| X([Hubungi Superadmin])
 E --> F{Tekan Generate Report?}
 F -->|Belum| E
 F -->|Ya| G{Akses dan tanggal valid?}
 G -->|Tidak| E
 G -->|Ya| H[Ambil data Meta dan periksa kelengkapan]
 H --> I{Kedua sumber layak?}
 I -->|Tidak| J[Tahan kedua format dan jelaskan masalah]
 J -->|Setelah diperbaiki| E
 I -->|Ya| K[Hitung metrik, pisahkan Organik dan Ads lalu susun draf]
 K --> V[Atur template dan simpan melalui Generate New Report]
 V --> L[Tampilkan pratinjau web]
 L --> M{Perlu edit?}
 M -->|Ya| N[Edit teks dan simpan revisi atau batalkan]
 N --> L
 M -->|Tidak| O{Akses, isi, versi dan pratinjau valid?}
 O -->|Versi berubah| L
 O -->|Akses dicabut| X
 O -->|Isi belum valid| N
 O -->|Ya| P[Unduh PDF atau DOCX]
 P --> Q([Pengguna membagikan berkas lewat WhatsApp di luar aplikasi])
```

## Skenario penerimaan

### Akun dan penugasan klien

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

### Periode dan Generate Report

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017
Uji U05, U06, U07, U08, U09, U24, U25
Kasus penggunaan UC06, UC07, UC08, UC09

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

### Kondisi Data, metrik dan Top 3 Organik serta Ads

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016
Uji U10, U11, U12, U13, U14, U15
Kasus penggunaan UC10, UC11, UC12, UC13

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Top 3 Ads per platform memakai publikasi periode pilihan dengan tautan aktif dan tayangan berbayar yang terverifikasi untuk periode dan waktu ukur sebanding. Urutkan menurun, lalu waktu terbit paling awal dan ID terkecil sebagai teks. Tandai alasan jika kurang dari tiga. Tanpa bukti, tampilkan N/A dan lanjutkan laporan. Larang substitusi Total atau organik.

### Analisis dan penyusunan laporan

Kebutuhan FR-009, FR-010, FR-013, FR-014
Uji U10, U16, U23, U24
Kasus penggunaan UC14, UC15, UC16, UC17

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

### Pratinjau dan edit manual

Kebutuhan FR-010, FR-012, FR-017, FR-018
Uji U04, U16, U17, U18, U19, U20, U21
Kasus penggunaan UC18, UC19, UC20, UC21

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

### Unduhan PDF atau DOCX dan WhatsApp

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019
Uji U03, U04, U17, U20, U21, U22, U23, U26
Kasus penggunaan UC22, UC23, UC24, UC25, UC26

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

| Tahap                                            | Aktivitas                                          | Kelas                                   | Data                                   | Alur                                                             | Interaksi                                          |
| ------------------------------------------------ | -------------------------------------------------- | --------------------------------------- | -------------------------------------- | ---------------------------------------------------------------- | -------------------------------------------------- |
| Akun dan penugasan klien                         | [AD-01](activity-diagram/01-koneksi-meta.md)       | [CD-01](class-diagram/01-akses.md)      | [DFD-01](dfd-level-1/01-klien.md)      | [FC-01](flowchart/01-akses-dan-koneksi-meta.md)                  | [SD-01](sequence-diagram/01-koneksi-meta.md)       |
| Periode dan Generate Report                      | [AD-02](activity-diagram/02-sinkronisasi.md)       | [CD-02](class-diagram/02-meta.md)       | [DFD-02](dfd-level-1/02-meta.md)       | [FC-02](flowchart/02-sinkronisasi-dan-kesehatan-data.md)         | [SD-02](sequence-diagram/02-sinkronisasi.md)       |
| Kondisi Data, metrik dan Top 3 Organik serta Ads | [AD-03](activity-diagram/03-metrik-top-3.md)       | [CD-03](class-diagram/03-metrik.md)     | [DFD-03](dfd-level-1/03-laporan.md)    | [FC-03](flowchart/03-metrik-dan-top-3.md)                        | [SD-03](sequence-diagram/03-metrik-top-3.md)       |
| Analisis dan penyusunan laporan                  | [AD-04](activity-diagram/04-analisis-pdf.md)       | [CD-04](class-diagram/04-laporan.md)    | [DFD-04](dfd-level-1/04-jadwal.md)     | [FC-04](flowchart/04-analisis-ai-edit-manual-dan-pdf.md)         | [SD-04](sequence-diagram/04-analisis-pdf.md)       |
| Pratinjau dan edit manual                        | [AD-05](activity-diagram/05-jadwal-persetujuan.md) | [CD-05](class-diagram/05-jadwal.md)     | [DFD-05](dfd-level-1/05-pengiriman.md) | [FC-05](flowchart/05-jadwal-uji-internal-dan-persetujuan-pic.md) | [SD-05](sequence-diagram/05-jadwal-persetujuan.md) |
| Unduhan PDF atau DOCX dan WhatsApp               | [AD-06](activity-diagram/06-pengiriman-riwayat.md) | [CD-06](class-diagram/06-pengiriman.md) | [DFD-06](dfd-level-1/06-riwayat.md)    | [FC-06](flowchart/06-pengiriman-riwayat-dan-pemulihan.md)        | [SD-06](sequence-diagram/06-pengiriman-riwayat.md) |

Nama berkas lama dipertahankan agar tautan proyek tetap berfungsi. Judul di tabel menunjukkan fungsi tahap awal.

[PRD versi 2](PRD-versi-2.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md) · [Alur aplikasi](FLOWCHART.md) · [ERD](ERD.md) · [Use case](USE_CASE_DIAGRAM.md)

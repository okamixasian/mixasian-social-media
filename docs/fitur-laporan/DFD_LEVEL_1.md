# DFD Level 1 · Mixasian Social Media Reporting

Pilih klien → Reports → Generate Report → periksa draf dan template → Generate New Report → pratinjau lengkap → unduh PDF atau DOCX.

Setiap modul merinci satu proses pada [Level 0](DFD_LEVEL_0.md). Kode D01–D14 mengikuti [diagram konteks](CONTEXT_DIAGRAM.md).

U pada tabel berarti tindakan bersama Superadmin dan Strategist sesuai hak masing-masing. SA hanya Superadmin dan ST hanya Strategist. Klien dan WhatsApp berada di luar batas aplikasi. Tidak ada aliran pesan otomatis ke keduanya.

| ID  | Dari     | Ke       | Data                                          |
| --- | -------- | -------- | --------------------------------------------- |
| D01 | SA       | Aplikasi | Pengaturan akun, klien, koneksi dan penugasan |
| D02 | Aplikasi | SA       | Hasil pengaturan dan daftar lengkap           |
| D03 | ST       | Aplikasi | Identitas dan pilihan klien                   |
| D04 | Aplikasi | ST       | Daftar sesuai penugasan atau penolakan        |
| D05 | U        | Aplikasi | Klien, tanggal dan perintah Generate          |
| D06 | Aplikasi | U        | Progres atau kendala sumber                   |
| D07 | Aplikasi | M        | Permintaan data sesuai periode                |
| D08 | M        | Aplikasi | Akun, izin, metrik dan publikasi              |
| D09 | Aplikasi | AI       | Fakta dan contoh konten                       |
| D10 | AI       | Aplikasi | Ringkasan dan tiga rekomendasi                |
| D11 | U        | Aplikasi | Pilihan versi, template dan teks              |
| D12 | Aplikasi | U        | Pratinjau atau kesalahan revisi               |
| D13 | U        | Aplikasi | Permintaan riwayat, PDF atau DOCX             |
| D14 | Aplikasi | U        | Riwayat, PDF, DOCX atau penolakan             |

| Simpanan | Isi menurut [ERD](ERD.md)                                            |
| -------- | -------------------------------------------------------------------- |
| S1       | USER_ACCOUNT, CLIENT, ASSIGNMENT, AUDIT_EVENT, CONNECTION, ASSET     |
| S2       | REPORT, GENERATION, SYNC_RUN, PUBLICATION                            |
| S3       | METRIC, OBSERVATION, RECONCILIATION, RANKED_ITEM                     |
| S4       | REPORT_VERSION, REPORT_INPUT, REPORT_SOURCE, RECOMMENDATION, PREVIEW |
| S5       | DOWNLOAD                                                             |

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

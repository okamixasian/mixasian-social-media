# DFD Level 0 · Mixasian Social Media Reporting

[Diagram konteks](CONTEXT_DIAGRAM.md) · [DFD Level 1](DFD_LEVEL_1.md)

U pada tabel berarti tindakan bersama Superadmin dan Strategist sesuai hak masing-masing. SA hanya Superadmin dan ST hanya Strategist. Klien dan WhatsApp berada di luar batas aplikasi. Tidak ada aliran pesan otomatis ke keduanya.

```mermaid
flowchart TB
SA["Superadmin"]
P1(["1.0 · Kelola akses"])
ST["Strategist"]
U["Superadmin atau Strategist"]
P2(["2.0 · Ambil data saat Generate"])
M["Meta"]
P4(["4.0 · Susun laporan"])
AI["Layanan AI"]
P5(["5.0 · Tinjau dan revisi"])
P6(["6.0 · Sediakan PDF, DOCX dan riwayat"])
S1[("S1 · Akun dan klien")]
S2[("S2 · Generate dan data Meta")]
P3(["3.0 · Periksa dan hitung"])
S3[("S3 · Metrik dan bukti")]
S4[("S4 · Draf, versi dan pratinjau")]
S5[("S5 · Unduhan")]
SA -->|D01 · Pengaturan akun, klien, koneksi dan penugasan| P1
P1 -->|D02 · Hasil pengaturan dan daftar lengkap| SA
ST -->|D03 · Identitas dan pilihan klien| P1
P1 -->|D04 · Daftar sesuai penugasan atau penolakan| ST
U -->|D05 · Klien, tanggal dan perintah Generate| P2
P2 -->|D06 · Progres atau kendala sumber| U
P2 -->|D07 · Permintaan data sesuai periode| M
M -->|D08 · Akun, izin, metrik dan publikasi| P2
P4 -->|D09 · Fakta dan contoh konten| AI
AI -->|D10 · Ringkasan dan tiga rekomendasi| P4
U -->|D11 · Pilihan versi, template dan teks| P5
P5 -->|D12 · Pratinjau atau kesalahan revisi| U
U -->|D13 · Permintaan riwayat, PDF atau DOCX| P6
P6 -->|D14 · Riwayat, PDF, DOCX atau penolakan| U
P1 -->|Akun, klien, koneksi dan penugasan| S1
S1 -->|Peran serta akses aktif| P1
S1 -->|Akses, zona dan pasangan akun| P2
P2 -->|Proses dan hasil Generate| S2
P2 -->|Identitas proses selesai| P3
S2 -->|Metrik dan publikasi| P3
P3 -->|Nilai, peringkat per kategori dan kelengkapan| S3
P3 -->|Bukti yang lolos pemeriksaan| P4
P3 -->|Alasan data tertahan| P2
P4 -->|Draf, narasi dan sumber| S4
S1 -->|Hak klien terkini| P5
S4 -->|Draf, versi dan bukti| P5
P5 -->|Versi, template dan pratinjau pengguna| S4
S1 -->|Status akses pengguna| P6
S4 -->|Versi, pratinjau dan PDF| P6
S5 -->|Riwayat unduhan| P6
P6 -->|Format dan hasil unduhan| S5
S2 -->|Status proses| P6
S3 -->|Kondisi Data| P6
S2 -->|Proses aktif| P2
```

| Simpanan | Isi menurut [ERD](ERD.md)                                            |
| -------- | -------------------------------------------------------------------- |
| S1       | USER_ACCOUNT, CLIENT, ASSIGNMENT, AUDIT_EVENT, CONNECTION, ASSET     |
| S2       | REPORT, GENERATION, SYNC_RUN, PUBLICATION                            |
| S3       | METRIC, OBSERVATION, RECONCILIATION, RANKED_ITEM                     |
| S4       | REPORT_VERSION, REPORT_INPUT, REPORT_SOURCE, RECOMMENDATION, PREVIEW |
| S5       | DOWNLOAD                                                             |

## Contoh

1. Superadmin membuat akun Strategist dan menugaskan Klien A.
2. Strategist masuk, memilih Klien A dan rentang tanggal. Saat ini data laporan belum diminta.
3. Strategist menekan **Generate Report**. Aplikasi memeriksa akses, meminta data dan menyusun draf.
4. Strategist meninjau draf, mengatur template, memilih **Generate New Report** lalu membuka pratinjau v1. Jika teks sudah sesuai, ia langsung mengunduhnya. Jika ada koreksi, ia menyimpan revisi dan membuka pratinjau v2.
5. Strategist memeriksa nama klien dan tanggal pada berkas, lalu memilih percakapan WhatsApp yang benar dan mengirim lampiran secara manual.

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Dua pengguna membuka v1. Setelah satu pengguna menyimpan v2, permintaan simpan dari v1 ditolak. Untuk menyunting, buka v2. Untuk mengunduh v1, pilih kembali v1 dari riwayat dan ulangi pratinjau.

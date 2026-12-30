# Diagram konteks · Mixasian Social Media Reporting

U pada tabel berarti tindakan bersama Superadmin dan Strategist sesuai hak masing-masing. SA hanya Superadmin dan ST hanya Strategist. Klien dan WhatsApp berada di luar batas aplikasi. Tidak ada aliran pesan otomatis ke keduanya.

```mermaid
flowchart LR
SA["Superadmin"]
P0(["0.0 · Mixasian Social Media Reporting"])
ST["Strategist"]
U["Superadmin atau Strategist"]
M["Meta"]
AI["Layanan AI"]
SA -->|D01 · Pengaturan akun, klien, koneksi dan penugasan| P0
P0 -->|D02 · Hasil pengaturan dan daftar lengkap| SA
ST -->|D03 · Identitas dan pilihan klien| P0
P0 -->|D04 · Daftar sesuai penugasan atau penolakan| ST
U -->|D05 · Klien, tanggal dan perintah Generate| P0
P0 -->|D06 · Progres atau kendala sumber| U
P0 -->|D07 · Permintaan data sesuai periode| M
M -->|D08 · Akun, izin, metrik dan publikasi| P0
P0 -->|D09 · Fakta dan contoh konten| AI
AI -->|D10 · Ringkasan dan tiga rekomendasi| P0
U -->|D11 · Pilihan versi, template dan teks| P0
P0 -->|D12 · Pratinjau atau kesalahan revisi| U
U -->|D13 · Permintaan riwayat, PDF atau DOCX| P0
P0 -->|D14 · Riwayat, PDF, DOCX atau penolakan| U
```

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

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

[Lihat DFD Level 0](DFD_LEVEL_0.md)

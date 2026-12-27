# FC-07 · Navigasi dan status laporan

[Flowchart](../FLOWCHART.md)

```mermaid
flowchart TD
A[Masuk] --> B[Beranda]
B -->|Superadmin| C[Pengguna, klien, koneksi dan penugasan]
B -->|Sesuai hak akses| D[Daftar klien]
D --> E[Pilih rentang]
E --> F[Generate Report]
D --> G[Riwayat laporan]
F --> H[Kondisi Data]
H -->|Valid| I[Pratinjau]
G --> I
I --> J[Edit laporan]
J -->|Simpan atau batal| I
I --> K[Unduh PDF]
```

| Halaman           | Isi dan tindakan                                                                                                              |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Masuk dan Beranda | Sesi pengguna, daftar klien sesuai akses, laporan terakhir, status proses. Sediakan tampilan sedang memuat, kosong dan gagal. |
| Pengguna          | Khusus Superadmin. Form akun, pilihan peran, status dan daftar centang klien. Konfirmasi pencabutan akses.                    |
| Klien             | Nama, zona waktu dan status koneksi. Hanya Superadmin melihat kontrol pengelolaan dan Connect Meta.                           |
| Buat laporan      | Klien, tanggal mulai dan akhir, pembanding, zona waktu dan Generate Report. Jelaskan alasan tombol nonaktif.                  |
| Kondisi Data      | Hasil Generate terakhir per platform, waktu ambil, rentang, metrik N/A, penyebab dan langkah perbaikan.                       |
| Pratinjau         | Halaman laporan, navigasi halaman, nomor versi, Edit laporan dan Unduh PDF.                                                   |
| Edit laporan      | Ringkasan, tiga rekomendasi, bukti, Batal, Simpan revisi dan peringatan perubahan belum disimpan.                             |
| Riwayat laporan   | Filter klien dan periode, status, versi, waktu, penyunting, hasil unduhan dan tautan pratinjau.                               |

```mermaid
stateDiagram-v2
[*] --> Diproses: Generate
Diproses --> Tertahan: Sumber atau analisis gagal
Tertahan --> Diproses: Generate ulang
Diproses --> SiapDitinjau: Versi valid
SiapDitinjau --> SiapDiunduh: Pratinjau berhasil
SiapDiunduh --> Diedit: Edit teks
Diedit --> SiapDiunduh: Batal tanpa perubahan versi
Diedit --> SiapDitinjau: Revisi tersimpan
SiapDiunduh --> SiapDitinjau: Versi berubah
SiapDiunduh --> SiapDiunduh: Unduh atau coba lagi
```

## Kondisi layar

| Kondisi                          | Respons                                                    |
| -------------------------------- | ---------------------------------------------------------- |
| Memuat                           | Tampilkan progres tanpa memulai Generate kedua.            |
| Belum ada klien                  | Minta penugasan dari Superadmin.                           |
| Koneksi gagal                    | Tampilkan sumber dan cara menghubungkan ulang tanpa token. |
| Data terbatas                    | Jelaskan nilai N/A di dekat metrik.                        |
| Sumber utama gagal               | Tahan PDF dan tampilkan langkah perbaikan.                 |
| Versi berubah                    | Buka ulang pratinjau terbaru.                              |
| Sesi berakhir atau akses dicabut | Tutup data lama. Minta masuk ulang atau tolak akses.       |

Tahap awal berakhir di unduhan PDF. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan PDF secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

# FC-07 · Navigasi dan status laporan

[Flowchart](../FLOWCHART.md)

```mermaid
flowchart TD
A[Klien aktif] --> B[Reports]
B --> C[Filter dan kelompok periode]
C -->|View Report| D[Overview dan Kondisi Data]
B --> E[Modal Generate Report]
E --> F{Data utama lengkap?}
F -->|Tidak| G[Tahan ekspor dan jelaskan pemulihan]
F -->|Ya| D
D --> H[Account Performance dan Compare Previous Period]
D --> I[Content Performance]
D --> J[Recommendations]
D --> K[Report Preview]
K --> L[Report Template Design]
K --> M[Preview]
K --> N[Report Version History]
L -->|Apply| M
M -->|Generate New Report| O{Valid dan berubah?}
O -->|Ya| P[Simpan versi dan cetak PDF]
O -->|Tidak| Q[Jelaskan kesalahan atau buka versi identik]
N -->|Pilih versi tersimpan| R[Periksa akses dan tampilkan seluruh PDF]
P --> R
R -->|Berhasil| S[Download PDF atau DOCX]
R -->|Gagal| T[Nonaktifkan unduhan dan coba lagi]
```

| Halaman           | Isi dan tindakan                                                                                                              |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Masuk dan Beranda | Sesi pengguna, daftar klien sesuai akses, laporan terakhir, status proses. Sediakan tampilan sedang memuat, kosong dan gagal. |
| Pengguna          | Khusus Superadmin. Form akun, pilihan peran, status dan daftar centang klien. Konfirmasi pencabutan akses.                    |
| Klien             | Nama, zona waktu dan status koneksi. Hanya Superadmin melihat kontrol pengelolaan dan Connect Meta.                           |
| Buat laporan      | Klien, tanggal mulai dan akhir, pembanding, zona waktu dan Generate Report. Jelaskan alasan tombol nonaktif.                  |
| Kondisi Data      | Hasil Generate terakhir per platform, waktu ambil, rentang, metrik N/A, penyebab dan langkah perbaikan.                       |
| Pratinjau         | Halaman laporan, navigasi halaman, nomor versi, Edit laporan dan Unduh PDF atau DOCX.                                         |
| Edit laporan      | Ringkasan, tiga rekomendasi, bukti, Batal, Generate New Report dan peringatan perubahan belum disimpan.                       |
| Riwayat laporan   | Filter klien dan periode, status, versi, waktu, penyunting, hasil unduhan dan tautan pratinjau.                               |

```mermaid
stateDiagram-v2
[*] --> Diproses: Generate Report
Diproses --> Tertahan: Sumber wajib gagal
Tertahan --> Diproses: Generate ulang
Diproses --> MenungguTeks: AI gagal atau nonaktif
MenungguTeks --> Draf: Teks manual atau percobaan AI valid
Diproses --> Draf: Narasi valid
Draf --> Draf: Atur template atau perbaiki isi
Draf --> Mencetak: Generate New Report dengan isi baru
Mencetak --> GagalCetak: PDF gagal
GagalCetak --> Mencetak: Coba lagi tanpa Meta
Mencetak --> SiapDitinjau: PDF siap
SiapDitinjau --> SiapDiunduh: Seluruh halaman tampil
SiapDiunduh --> Diedit: Ubah teks atau template versi terkini
Diedit --> SiapDiunduh: Batal dan bukti masih berlaku
Diedit --> Mencetak: Revisi unik tersimpan
SiapDiunduh --> SiapDitinjau: Versi berubah atau pilih riwayat
SiapDiunduh --> SiapDiunduh: Unduh PDF atau DOCX
SiapDiunduh --> Ditolak: Akses dicabut atau kedaluwarsa
```

## Kondisi layar

| Kondisi                          | Respons                                                                |
| -------------------------------- | ---------------------------------------------------------------------- |
| No Report Yet                    | Buka modal Generate Report untuk klien aktif.                          |
| Processing                       | Tampilkan tahap pengambilan atau cetak.                                |
| Needs Review                     | Periksa Kondisi Data, selesaikan draf atau pulihkan cetak.             |
| Ready to Download                | Buka pratinjau lengkap versi pilihan untuk mengaktifkan kedua unduhan. |
| Memuat                           | Tampilkan progres tanpa memulai Generate kedua.                        |
| Belum ada klien                  | Minta penugasan dari Superadmin.                                       |
| Koneksi gagal                    | Tampilkan sumber dan cara menghubungkan ulang tanpa token.             |
| Data terbatas                    | Jelaskan nilai N/A di dekat metrik.                                    |
| Sumber utama gagal               | Tahan kedua format dan tampilkan langkah perbaikan.                    |
| Versi berubah                    | Buka ulang pratinjau versi pilihan.                                    |
| Sesi berakhir atau akses dicabut | Tutup data lama. Minta masuk ulang atau tolak akses.                   |

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

# FC-02 · Periode dan Generate Report

Dari Reports klien aktif, pilih kelompok periode atau buka modal Generate Report. Ambil seluruh publikasi yang dapat dibaca berdasarkan waktu terbit di zona klien, termasuk unggahan dari luar Mixasian. Filter dan pembukaan versi tidak memanggil Meta.

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Hanya **Generate Report** yang memulai pengambilan data laporan dari Meta. Membuka halaman, mengganti tanggal, melihat riwayat, memuat ulang pratinjau, menyimpan revisi dan mengunduh PDF memakai data tersimpan.

```mermaid
flowchart TD
A([Pilih klien]) --> B[Isi tanggal awal dan akhir]
B --> C{Tekan Generate?}
C -->|Belum| B
C -->|Ya| D{Akses dan rentang valid?}
D -->|Tidak| E([Jelaskan kesalahan tanpa membaca Meta])
D -->|Ya| F{Proses yang sama masih berjalan?}
F -->|Ya| G([Tampilkan progres yang ada])
F -->|Tidak| H[Catat permintaan baru dan cek akun Meta]
H --> I{Izin dan akun cocok?}
I -->|Tidak| J([Minta Superadmin memperbaiki koneksi])
I -->|Ya| K[Baca satu halaman data]
K --> L{Hasil sumber}
L -->|Gagal| M([Catat kendala dan tahan hasil yang tidak lengkap])
L -->|Halaman berikut| K
L -->|Lengkap| N([Simpan data dan waktu ukur])
```

## Aturan

Tanggal mulai dan akhir dihitung penuh menurut zona waktu klien. Contoh 5–12 November mencakup delapan hari, mulai 5 November pukul 00.00 hingga sebelum 13 November pukul 00.00. Sesuaikan batas setiap permintaan dengan aturan endpoint dan saring hasil ke rentang ini.

Wajib isi kedua tanggal. Izinkan satu hari dan rentang lintas bulan atau tahun. Tampilkan zona waktu, tanggal dan nama klien di dekat tombol. Jika periode belum selesai, tandai data sementara dan jangan menyajikan hari mendatang sebagai nol. Jika sumber membatasi rentang, jelaskan bagian yang tidak terjangkau. Jangan memotong tanggal diam-diam.

Usulan pembanding untuk rentang khusus adalah rentang sebelumnya dengan jumlah hari yang sama. Untuk satu bulan kalender penuh, gunakan bulan kalender sebelumnya. Tampilkan kedua rentang sebelum Generate. Ambil pembanding dalam proses yang sama. Bila definisi, akun atau cakupan berbeda, tampilkan N/A beserta alasan tanpa menyimpulkan tren.

Contoh untuk 5–12 November, pembandingnya 28 Oktober–4 November. Untuk 1–30 November, pembandingnya 1–31 Oktober. Bedakan aktivitas selama rentang dari angka kumulatif konten yang terbit pada rentang itu. Cantumkan waktu pengukuran.

1. Periksa sesi, akses, status klien dan rentang sebelum menghubungi Meta. Simpan identitas peminta, klien, zona waktu, akun dan periode untuk proses ini.
2. Tampilkan progres. Jika pengguna menekan tombol dua kali, tampilkan proses yang sama. Pengguna dapat meninggalkan halaman dan kembali tanpa memulai permintaan baru.
3. Periksa izin dan kecocokan akun. Ambil metrik dan publikasi Facebook serta Instagram secara terpisah. Baca semua halaman, tangani batas interval dan hilangkan duplikasi berdasarkan akun dan ID sumber.
4. Simpan hasil per sumber beserta waktu, cakupan dan kesalahan. Jika proses berhenti, tampilkan alasan. Pengambilan baru memerlukan tindakan **Generate ulang**.
5. Setelah data utama lengkap, hitung metrik dan susun Top 3 Organik per platform. Minta AI menyusun ringkasan dan tiga rekomendasi. Simpan hasil sebagai versi yang bisa dilihat di web.

Jangan memuat gambar langsung dari Meta saat pratinjau. Gunakan materi yang disimpan saat Generate jika tersedia dan diizinkan. Jika tidak, tampilkan deskripsi dan tautan asli. Pengguna membuka tautan tersebut atas pilihannya sendiri.

## Contoh

Strategist memilih 5–12 November, lalu menggantinya menjadi 1–8 November sebelum menekan Generate. Hanya pilihan terakhir dan pembandingnya yang diproses.

Kebutuhan FR-002, FR-004, FR-006, FR-011, FR-014, FR-017, FR-020
Uji U05, U06, U07, U08, U09, U24, U25, U27
Kasus penggunaan UC06, UC07, UC08, UC09, UC27

[AD-02](../activity-diagram/02-sinkronisasi.md) · [CD-02](../class-diagram/02-meta.md) · [DFD-02](../dfd-level-1/02-meta.md) · [SD-02](../sequence-diagram/02-sinkronisasi.md)

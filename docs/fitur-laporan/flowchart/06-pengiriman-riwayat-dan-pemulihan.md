# FC-06 · Unduhan PDF atau DOCX dan WhatsApp

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

```mermaid
flowchart TD
A([Klik Unduh PDF atau DOCX]) --> B{Akses klien aktif?}
B -->|Tidak| C([Tolak akses])
B -->|Ya| D{Versi pilihan yang valid sudah ditinjau pengguna ini?}
D -->|Tidak| E([Kembali ke pratinjau])
D -->|Ya| F[Siapkan PDF sesuai pratinjau]
F --> G{Berhasil?}
G -->|Tidak| H[Tampilkan kendala dan pertahankan revisi]
H -->|Coba lagi| B
G -->|Ya| I[Periksa lagi hak serta versi sebelum memberikan file]
I -->|Berubah| C
I -->|Sesuai| J[Catat unduhan dan berikan PDF]
J -.-> K[Pengguna memilih percakapan WhatsApp dan melampirkan PDF]
K --> L([Di luar aplikasi])
```

## Aturan

Aktifkan **Download PDF** dan **Download DOCX** setelah semua halaman PDF versi pilihan tampil dalam sesi yang sama. Periksa ulang akses, masa simpan dan versi saat unduh. Perubahan lokal menonaktifkan kedua tombol. Setelah revisi, buka kembali versi yang diinginkan dan ulangi pratinjau.

Riwayat menampilkan klien, periode, versi, pembuat, waktu, status proses dan hasil unduhan sesuai hak akses. Unduhan tidak membuktikan pengiriman lewat WhatsApp.

Unduh PDF atau DOCX dari pratinjau yang berhasil ditampilkan. Gunakan versi dan isi yang sama tanpa mengambil data Meta atau memanggil AI. Jika pembuatan PDF gagal, pertahankan revisi dan tawarkan coba lagi dari data yang sama.

Jika pengunduhan terputus, pengguna dapat mengunduh lagi dari pratinjau yang sama selama hak akses dan versi masih sesuai. Catat hasil penyediaan file. Aplikasi tidak mengetahui apakah berkas telah dibuka, diteruskan atau diterima klien.

## Contoh

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019, FR-025
Uji U03, U04, U17, U20, U21, U22, U23, U26, U32
Kasus penggunaan UC22, UC23, UC24, UC25, UC26, UC32

[AD-06](../activity-diagram/06-pengiriman-riwayat.md) · [CD-06](../class-diagram/06-pengiriman.md) · [DFD-06](../dfd-level-1/06-riwayat.md) · [SD-06](../sequence-diagram/06-pengiriman-riwayat.md)

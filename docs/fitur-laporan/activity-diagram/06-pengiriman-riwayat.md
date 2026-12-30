# AD-06 · Unduhan PDF atau DOCX dan WhatsApp

[Activity Diagram](../ACTIVITY_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

```mermaid
flowchart TD
A(["Mulai"]) --> B["Pengguna · Tekan Unduh PDF atau DOCX dari pratinjau"]
B --> C{"Pengguna masih berhak dan sudah melihat versi pilihan yang valid?"}
C -->|Ya| D["Sediakan PDF atau DOCX sesuai pratinjau"]
C -->|Tidak| E["Tolak dan tampilkan penyebab"]
D --> F["Pengguna memeriksa berkas lalu melampirkannya di WhatsApp"]
E --> Z([Selesai atau perbaiki masalah])
F --> G(["Tindakan di luar aplikasi"])
```

## Aturan

Unduh PDF atau DOCX dari pratinjau yang berhasil ditampilkan. Gunakan versi dan isi yang sama tanpa mengambil data Meta atau memanggil AI. Jika pembuatan PDF gagal, pertahankan revisi dan tawarkan coba lagi dari data yang sama.

## Contoh

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019, FR-025
Uji U03, U04, U17, U20, U21, U22, U23, U26, U32
Kasus penggunaan UC22, UC23, UC24, UC25, UC26, UC32

[CD-06](../class-diagram/06-pengiriman.md) · [DFD-06](../dfd-level-1/06-riwayat.md) · [FC-06](../flowchart/06-pengiriman-riwayat-dan-pemulihan.md) · [SD-06](../sequence-diagram/06-pengiriman-riwayat.md)

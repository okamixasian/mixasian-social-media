# DFD-06 · Unduhan PDF atau DOCX dan WhatsApp

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

```mermaid
flowchart LR
U["Superadmin atau Strategist"]
N61(["6.1 · Periksa pengguna"])
N63(["6.3 · Catat hasil dan berikan file"])
S1[("S1 · Akun dan klien")]
S4[("S4 · Draf, versi dan pratinjau")]
S5[("S5 · Unduhan")]
S2[("S2 · Generate dan data Meta")]
S3[("S3 · Metrik dan bukti")]
N62(["6.2 · Cocokkan versi dan pratinjau"])
U -->|D13 · Permintaan riwayat, PDF atau DOCX| N61
N63 -->|D14 · Riwayat, PDF, DOCX atau penolakan| U
S1 -->|Status akses pengguna| N61
S4 -->|Versi, pratinjau dan PDF| N61
S5 -->|Riwayat unduhan| N61
N63 -->|Format dan hasil unduhan| S5
S2 -->|Status proses| N61
S3 -->|Kondisi Data| N61
N61 -->|Permintaan yang diizinkan| N62
N62 -->|Berkas atau alasan penolakan| N63
```

## Aturan

6.1 Periksa pengguna

6.2 Cocokkan versi dan pratinjau

6.3 Catat hasil dan berikan file

DOWNLOAD mengikuti PREVIEW ke akun dan versi. Periksa kembali hak pengguna yang sama, versi pilihan, status valid dan kecocokan PDF sebelum menyediakan berkas. Catatan unduhan tidak mewakili pesan atau status penerimaan WhatsApp.

## Contoh

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019, FR-025
Uji U03, U04, U17, U20, U21, U22, U23, U26, U32
Kasus penggunaan UC22, UC23, UC24, UC25, UC26, UC32

[AD-06](../activity-diagram/06-pengiriman-riwayat.md) · [CD-06](../class-diagram/06-pengiriman.md) · [FC-06](../flowchart/06-pengiriman-riwayat-dan-pemulihan.md) · [SD-06](../sequence-diagram/06-pengiriman-riwayat.md)

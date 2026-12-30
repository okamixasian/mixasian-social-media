# CD-06 · Unduhan PDF atau DOCX dan WhatsApp

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan berkas secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima berkas.

```mermaid
classDiagram
class Download {
    -uuid id
    -uuid preview_id
    -string format
    -datetime requested_at
    -string status
    -string error_code
}
Preview "1" -- "0..*" Download : preview_id
class DownloadService {
    +canDownload(actor, preview) Boolean
    +export(actor, preview, format) Download
}
DownloadService ..> Download : menggunakan
DownloadService ..> AccessService : periksa akses
```

## Aturan

DOWNLOAD mengikuti PREVIEW ke akun dan versi. Periksa kembali hak pengguna yang sama, versi pilihan, status valid dan kecocokan PDF sebelum menyediakan berkas. Catatan unduhan tidak mewakili pesan atau status penerimaan WhatsApp.

## Contoh

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di berkas. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019, FR-025
Uji U03, U04, U17, U20, U21, U22, U23, U26, U32
Kasus penggunaan UC22, UC23, UC24, UC25, UC26, UC32

[AD-06](../activity-diagram/06-pengiriman-riwayat.md) · [DFD-06](../dfd-level-1/06-riwayat.md) · [FC-06](../flowchart/06-pengiriman-riwayat-dan-pemulihan.md) · [SD-06](../sequence-diagram/06-pengiriman-riwayat.md)

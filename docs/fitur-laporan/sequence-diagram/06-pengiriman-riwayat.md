# SD-06 · Unduhan PDF atau DOCX dan WhatsApp

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Tahap awal berakhir di unduhan PDF atau DOCX. Superadmin atau Strategist membuka WhatsApp, memeriksa tujuan dan melampirkan file secara manual. Aplikasi tidak mengakses kontak, mengirim pesan atau mencatat bahwa klien sudah menerima file.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
U->>A: Unduh PDF atau DOCX
A->>D: Periksa akses, versi dan preview pengguna
alt Belum ditinjau atau tidak berhak
 A-->>U: Minta preview atau tolak akses
else Valid
 A->>A: Baca PDF dengan akses terbatas atau buat DOCX dari versi yang ditinjau
 alt Pembuatan gagal
 A-->>U: Coba lagi tanpa mengambil data
 else File siap
 A->>D: Periksa kembali hak dan versi
 alt Masih sesuai
 A-->>U: Berikan PDF atau DOCX
 A->>D: Catat hasil unduhan
 Note over U: Pilih percakapan WhatsApp dan kirim sendiri
 else Berubah
 A-->>U: Tahan file
 end
 end
end
```

## Aturan

DOWNLOAD mengikuti PREVIEW ke akun dan versi. Periksa kembali hak pengguna yang sama, versi pilihan, status valid dan kecocokan PDF sebelum menyediakan file. Catatan unduhan tidak mewakili pesan atau status penerimaan WhatsApp.

## Contoh

Setelah mengunduh PDF atau DOCX, Strategist memeriksa nama klien, tanggal dan versi di file. Ia membuka percakapan WhatsApp yang benar dan memilih lampiran sendiri.

Kebutuhan FR-010, FR-012, FR-015, FR-017, FR-019, FR-025
Uji U03, U04, U17, U20, U21, U22, U23, U26, U32
Kasus penggunaan UC22, UC23, UC24, UC25, UC26, UC32

[AD-06](../activity-diagram/06-pengiriman-riwayat.md) · [CD-06](../class-diagram/06-pengiriman.md) · [DFD-06](../dfd-level-1/06-riwayat.md) · [FC-06](../flowchart/06-pengiriman-riwayat-dan-pemulihan.md)

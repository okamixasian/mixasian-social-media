# AD-04 · Analisis dan penyusunan laporan

[Activity Diagram](../ACTIVITY_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

```mermaid
flowchart TD
A(["Mulai"]) --> B["Aplikasi · Kirim fakta terpilih ke layanan AI"]
B --> C{"Semua klaim didukung dan ada tiga saran?"}
C -->|Ya| T["Periksa draf dan atur template"]
T -->|Generate New Report| D["Periksa duplikasi dan simpan versi beserta bukti"]
C -->|Tidak| E["Tahan kedua format dan tawarkan perbaikan teks"]
D --> F["Siapkan halaman laporan dari versi tersimpan"]
E --> Z([Selesai atau perbaiki masalah])
F --> G(["Siap ditinjau"])
```

## Aturan

AI merangkum hasil dan perubahan yang dapat dibuktikan, menyertakan contoh tersedia dan menghasilkan tepat tiga rekomendasi untuk periode berikutnya. Setiap rekomendasi memuat bukti, tindakan dan ukuran keberhasilan.

## Contoh

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014, FR-024
Uji U10, U16, U23, U24, U31
Kasus penggunaan UC14, UC15, UC16, UC17, UC31

[CD-04](../class-diagram/04-laporan.md) · [DFD-04](../dfd-level-1/04-jadwal.md) · [FC-04](../flowchart/04-analisis-ai-edit-manual-dan-pdf.md) · [SD-04](../sequence-diagram/04-analisis-pdf.md)

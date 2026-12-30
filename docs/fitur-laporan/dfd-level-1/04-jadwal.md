# DFD-04 · Analisis dan penyusunan laporan

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

```mermaid
flowchart LR
N42(["4.2 · Minta analisis"])
AI["Layanan AI"]
P3(["3.0 · Periksa dan hitung"])
N43(["4.3 · Validasi draf dan bukti"])
S4[("S4 · Draf, versi dan pratinjau")]
N41(["4.1 · Pilih fakta"])
N42 -->|D09 · Fakta dan contoh konten| AI
AI -->|D10 · Ringkasan dan tiga rekomendasi| N42
P3 -->|Bukti yang lolos pemeriksaan| N41
N43 -->|Draf, narasi dan sumber| S4
N41 -->|Bukti terpilih| N42
N42 -->|Draf dan bukti| N43
```

## Aturan

4.1 Pilih fakta

4.2 Minta analisis

4.3 Validasi draf dan bukti

REPORT unik menurut klien, tanggal mulai, tanggal akhir dan zona waktu. Tanggal akhir minimal sama dengan awal. REPORT_VERSION unik per laporan dan nomor versi. GENERATION, CONNECTION, REPORT_SOURCE dan REPORT_INPUT harus sesuai klien dan rentang yang diminta. Satu revisi mempertahankan generation_id dan menunjuk versi asal melalui parent_id. Setiap RANKED_ITEM harus mengacu pada tayangan organik atau berbayar terverifikasi sesuai kategori. Posisi 1–3 unik per versi, platform dan kategori. Simpan hanya posisi yang terisi. Versi valid tetap memuat tiga rekomendasi.

## Contoh

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014, FR-024
Uji U10, U16, U23, U24, U31
Kasus penggunaan UC14, UC15, UC16, UC17, UC31

[AD-04](../activity-diagram/04-analisis-pdf.md) · [CD-04](../class-diagram/04-laporan.md) · [FC-04](../flowchart/04-analisis-ai-edit-manual-dan-pdf.md) · [SD-04](../sequence-diagram/04-analisis-pdf.md)

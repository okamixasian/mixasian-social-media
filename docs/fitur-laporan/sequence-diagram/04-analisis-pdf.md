# SD-04 · Analisis dan penyusunan laporan

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md)

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
participant I as Layanan AI
A->>D: Baca fakta klien dan periode
A->>I: Minta ringkasan dan tiga rekomendasi
I-->>A: Draf atau kegagalan
alt Klaim didukung dan jumlah tepat
 A->>D: Simpan versi dan tautan bukti
 A-->>U: Pratinjau tersedia
else Gagal atau isi keliru
 A-->>U: Jelaskan masalah, tahan unduhan
 U->>A: Perbaiki atau ulangi analisis dari data tersimpan
end
```

## Aturan

REPORT unik menurut klien, tanggal mulai, tanggal akhir dan zona waktu. Tanggal akhir minimal sama dengan awal. REPORT_VERSION unik per laporan dan nomor versi. GENERATION, CONNECTION, REPORT_SOURCE dan REPORT_INPUT harus sesuai klien dan rentang yang diminta. Satu revisi mempertahankan generation_id dan menunjuk versi asal melalui parent_id. Setiap RANKED_ITEM harus mengacu pada tayangan organik terverifikasi dari publikasi yang memenuhi syarat. Posisi 1–3 unik per versi dan platform. Simpan hanya posisi yang terisi. Versi valid tetap memuat tiga rekomendasi.

## Contoh

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014
Uji U10, U16, U23, U24
Kasus penggunaan UC14, UC15, UC16, UC17

[AD-04](../activity-diagram/04-analisis-pdf.md) · [CD-04](../class-diagram/04-laporan.md) · [DFD-04](../dfd-level-1/04-jadwal.md) · [FC-04](../flowchart/04-analisis-ai-edit-manual-dan-pdf.md)

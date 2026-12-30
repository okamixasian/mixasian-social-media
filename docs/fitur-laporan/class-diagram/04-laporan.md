# CD-04 · Analisis dan penyusunan laporan

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

```mermaid
classDiagram
class Report {
    -uuid id
    -uuid client_id
    -date start_date
    -date end_date
    -string timezone
}
class ReportVersion {
    -json template
    -uuid id
    -uuid report_id
    -uuid connection_id
    -int version_no
    -uuid generation_id
    -uuid author_id
    -uuid parent_id
    -string status
    -json snapshot
    -string summary
    -string pdf_ref
    -datetime created_at
}
class ReportInput {
    -uuid id
    -uuid version_id
    -uuid observation_id
    -string purpose
}
class RankedItem {
    -string category
    -uuid id
    -uuid version_id
    -uuid observation_id
    -int position
}
class Recommendation {
    -uuid id
    -uuid version_id
    -int ordinal
    -string action
    -string success_measure
    -string rationale
    -json evidence_keys
}
class ReportSource {
    -uuid id
    -uuid version_id
    -uuid run_id
}
Client "1" -- "0..*" Report : client_id
Report "1" -- "0..*" ReportVersion : report_id
Connection "1" -- "0..*" ReportVersion : connection_id
ReportVersion "1" -- "0..*" ReportInput : version_id
Observation "1" -- "0..*" ReportInput : observation_id
ReportVersion "1" -- "0..*" RankedItem : version_id
Observation "1" -- "0..*" RankedItem : observation_id
ReportVersion "1" -- "0..*" Recommendation : version_id
ReportVersion "1" -- "0..*" ReportSource : version_id
SyncRun "1" -- "0..*" ReportSource : run_id
Generation "1" -- "0..*" ReportVersion : generation_id
UserAccount "1" -- "0..*" ReportVersion : author_id
ReportVersion "0..1" -- "0..*" ReportVersion : parent_id
class ReportService {
    +compose(generation) Draft
    +saveVersion(draft, template) ReportVersion
    +checkEvidence(version) Boolean
}
ReportService ..> Report : menggunakan
ReportService ..> ReportVersion : menggunakan
ReportService ..> ReportInput : menggunakan
ReportService ..> RankedItem : menggunakan
ReportService ..> Recommendation : menggunakan
ReportService ..> ReportSource : menggunakan
ReportService ..> AccessService : periksa akses
```

## Aturan

REPORT unik menurut klien, tanggal mulai, tanggal akhir dan zona waktu. Tanggal akhir minimal sama dengan awal. REPORT_VERSION unik per laporan dan nomor versi. GENERATION, CONNECTION, REPORT_SOURCE dan REPORT_INPUT harus sesuai klien dan rentang yang diminta. Satu revisi mempertahankan generation_id dan menunjuk versi asal melalui parent_id. Setiap RANKED_ITEM harus mengacu pada tayangan organik atau berbayar terverifikasi sesuai kategori. Posisi 1–3 unik per versi, platform dan kategori. Simpan hanya posisi yang terisi. Versi valid tetap memuat tiga rekomendasi.

## Contoh

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014, FR-024
Uji U10, U16, U23, U24, U31
Kasus penggunaan UC14, UC15, UC16, UC17, UC31

[AD-04](../activity-diagram/04-analisis-pdf.md) · [DFD-04](../dfd-level-1/04-jadwal.md) · [FC-04](../flowchart/04-analisis-ai-edit-manual-dan-pdf.md) · [SD-04](../sequence-diagram/04-analisis-pdf.md)

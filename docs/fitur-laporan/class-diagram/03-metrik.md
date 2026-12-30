# CD-03 · Kondisi Data, metrik dan Top 3 Organik serta Ads

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan Organik dan Ads secara terpisah berdasarkan tayangan terverifikasi masing-masing.

```mermaid
classDiagram
class Metric {
    -uuid id
    -string platform
    -string code
    -string level
    -string unit
    -string definition
    -int revision
}
class Observation {
    -uuid id
    -uuid run_id
    -uuid metric_id
    -uuid publication_id
    -datetime period_start
    -datetime period_end
    -string scope
    -decimal value
    -string quality
    -string reason
    -datetime observed_at
}
class Reconciliation {
    -uuid id
    -uuid observation_id
    -uuid reviewer_id
    -decimal reference_value
    -string timezone
    -string verdict
    -string explanation
    -datetime checked_at
}
SyncRun "1" -- "0..*" Observation : run_id
Metric "1" -- "0..*" Observation : metric_id
Publication "0..1" -- "0..*" Observation : publication_id
Observation "1" -- "0..*" Reconciliation : observation_id
UserAccount "1" -- "0..*" Reconciliation : reviewer_id
class MetricService {
    +checkCoverage(run) Boolean
    +compare(current, previous) Decimal
    +rankAds(platform, verifiedPaidViews) List~RankedItem~
    +rankOrganic(platform, verifiedOrganicViews) List~RankedItem~
}
MetricService ..> Metric : menggunakan
MetricService ..> Observation : menggunakan
MetricService ..> Reconciliation : menggunakan
MetricService ..> AccessService : periksa akses
```

## Aturan

OBSERVATION menyimpan nilai nol sebagai angka. Jika nilai kosong, simpan alasannya. Publikasi dan proses pengambilan harus merujuk ke aset yang sama. Bedakan waktu pengukuran, rentang data, definisi metrik dan cakupan organik, berbayar atau Total. RECONCILIATION mencatat pembandingan manual. Hitung peringkat per kategori dengan bukti terpisah. Jika tayangan berbayar tidak terverifikasi, Ads tetap N/A.

## Contoh

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016, FR-022
Uji U10, U11, U12, U13, U14, U15, U29
Kasus penggunaan UC10, UC11, UC12, UC13, UC29

[AD-03](../activity-diagram/03-metrik-top-3.md) · [DFD-03](../dfd-level-1/03-laporan.md) · [FC-03](../flowchart/03-metrik-dan-top-3.md) · [SD-03](../sequence-diagram/03-metrik-top-3.md)

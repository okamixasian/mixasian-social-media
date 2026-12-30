# DFD-03 · Kondisi Data, metrik dan Top 3 Organik serta Ads

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan Organik dan Ads secara terpisah berdasarkan tayangan terverifikasi masing-masing.

```mermaid
flowchart LR
P2(["2.0 · Ambil data saat Generate"])
N31(["3.1 · Periksa sumber"])
S2[("S2 · Generate dan data Meta")]
N33(["3.3 · Pisahkan Top 3 Organik dan Top 3 Ads"])
S3[("S3 · Metrik dan bukti")]
P4(["4.0 · Susun laporan"])
N32(["3.2 · Hitung metrik"])
P2 -->|Identitas proses selesai| N31
S2 -->|Metrik dan publikasi| N31
N33 -->|Nilai, peringkat per kategori dan kelengkapan| S3
N33 -->|Bukti yang lolos pemeriksaan| P4
N31 -->|Alasan data tertahan| P2
N31 -->|Data lengkap| N32
N32 -->|Nilai per format| N33
```

## Aturan

3.1 Periksa sumber

3.2 Hitung metrik

3.3 Pisahkan Top 3 Organik dan Top 3 Ads

OBSERVATION menyimpan nilai nol sebagai angka. Jika nilai kosong, simpan alasannya. Publikasi dan proses pengambilan harus merujuk ke aset yang sama. Bedakan waktu pengukuran, rentang data, definisi metrik dan cakupan organik, berbayar atau Total. RECONCILIATION mencatat pembandingan manual. Hitung peringkat per kategori dengan bukti terpisah. Jika tayangan berbayar tidak terverifikasi, Ads tetap N/A.

## Contoh

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016, FR-022
Uji U10, U11, U12, U13, U14, U15, U29
Kasus penggunaan UC10, UC11, UC12, UC13, UC29

[AD-03](../activity-diagram/03-metrik-top-3.md) · [CD-03](../class-diagram/03-metrik.md) · [FC-03](../flowchart/03-metrik-dan-top-3.md) · [SD-03](../sequence-diagram/03-metrik-top-3.md)

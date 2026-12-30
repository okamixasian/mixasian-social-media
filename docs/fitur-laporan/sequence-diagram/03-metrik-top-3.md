# SD-03 · Kondisi Data, metrik dan Top 3 Organik serta Ads

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan Organik dan Ads secara terpisah berdasarkan tayangan terverifikasi masing-masing.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
A->>D: Baca data untuk satu proses Generate
D-->>A: Periode, halaman dan metrik
alt Sumber utama tidak lengkap
 A->>D: Simpan alasan penahanan
 A-->>U: Tampilkan Kondisi Data
else Lengkap
 loop Facebook lalu Instagram
 A->>A: Hitung metrik dan perubahan sebanding
 A->>A: Saring publikasi organik dan urutkan berdasarkan tayangan organik
 A->>A: Hitung Top 3 Ads terpisah bila tayangan berbayar terverifikasi
 A->>A: Ambil maksimal tiga hasil dan jelaskan jika kurang
 A->>D: Simpan nilai dan bukti
 end
 A-->>U: Tampilkan hasil per platform
end
```

## Aturan

OBSERVATION menyimpan nilai nol sebagai angka. Jika nilai kosong, simpan alasannya. Publikasi dan proses pengambilan harus merujuk ke aset yang sama. Bedakan waktu pengukuran, rentang data, definisi metrik dan cakupan organik, berbayar atau Total. RECONCILIATION mencatat pembandingan manual. Hitung peringkat per kategori dengan bukti terpisah. Jika tayangan berbayar tidak terverifikasi, Ads tetap N/A.

## Contoh

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016, FR-022
Uji U10, U11, U12, U13, U14, U15, U29
Kasus penggunaan UC10, UC11, UC12, UC13, UC29

[AD-03](../activity-diagram/03-metrik-top-3.md) · [CD-03](../class-diagram/03-metrik.md) · [DFD-03](../dfd-level-1/03-laporan.md) · [FC-03](../flowchart/03-metrik-dan-top-3.md)

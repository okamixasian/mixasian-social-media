# AD-03 · Kondisi Data, metrik dan Top 3 Organik serta Ads

[Activity Diagram](../ACTIVITY_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Periksa Facebook dan Instagram secara terpisah. Jangan jumlahkan audiens unik harian untuk menghitung jangkauan periode. Urutkan Organik dan Ads secara terpisah berdasarkan tayangan terverifikasi masing-masing.

```mermaid
flowchart TD
A(["Mulai"]) --> B["Aplikasi · Periksa halaman, akun dan rentang kedua platform"]
B --> C{"Data utama lengkap?"}
C -->|Ya| D["Pisahkan nol dan N/A lalu hitung metrik dan pilih maksimal tiga konten organik"]
C -->|Tidak| E["Blokir kedua format dan tampilkan sumber bermasalah"]
D --> F["Simpan cakupan dan alasan pemilihan Top 3 Organik dan Top 3 Ads secara terpisah"]
E --> Z([Selesai atau perbaiki masalah])
F --> G(["Fakta siap dipakai"])
```

## Aturan

Untuk **Top 3 Organik**, pilih maksimal tiga publikasi organik per platform dalam periode laporan. Wajib ada tautan aktif dan jumlah tayangan organik yang terverifikasi dengan waktu ukur sebanding. Keluarkan iklan, tayangan gabungan dan data yang belum jelas sumbernya. Urutkan dari tayangan organik terbanyak, lalu tanggal terbit paling awal dan ID terkecil menurut urutan teks. Tampilkan format, tautan, nilai dan waktu ukur. Jika hanya ada 0–2 hasil, jelaskan alasannya tanpa mengisi posisi kosong dengan Views Total.

## Contoh

Contoh uji Instagram. Konten A mendapat 90 tayangan organik dan B mendapat 70. Konten C hanya memiliki 400 tayangan gabungan. Iklan D mendapat 900 tayangan. Top 3 Organik menampilkan A lalu B. Peringkat Facebook dihitung terpisah.

Kebutuhan FR-005, FR-006, FR-007, FR-008, FR-013, FR-016, FR-022
Uji U10, U11, U12, U13, U14, U15, U29
Kasus penggunaan UC10, UC11, UC12, UC13, UC29

[CD-03](../class-diagram/03-metrik.md) · [DFD-03](../dfd-level-1/03-laporan.md) · [FC-03](../flowchart/03-metrik-dan-top-3.md) · [SD-03](../sequence-diagram/03-metrik-top-3.md)

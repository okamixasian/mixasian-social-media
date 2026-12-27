# FC-04 · Analisis dan penyusunan laporan

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../specs/001-generate-reports/spec.md)

Aplikasi menyusun draf dari angka yang sudah diperiksa. AI tidak mempunyai akses ke daftar pengguna atau hak untuk mengganti angka.

```mermaid
flowchart TD
A([Data layak]) --> B[Susun bukti untuk satu klien]
B --> C[Minta ringkasan dan tiga rekomendasi]
C --> D{AI berhasil?}
D -->|Tidak| E[Coba lagi dengan data tersimpan]
E --> C
D -->|Ya| F{Fakta dan jumlah saran benar?}
F -->|Tidak| G[Perbaiki draf tanpa mengubah angka]
G --> F
F -->|Ya| H[Simpan versi dan siapkan halaman]
H --> I([Siap untuk pratinjau])
```

## Aturan

### Ringkasan dan rekomendasi AI

**Masukan yang diizinkan** berupa angka tervalidasi, status ketersediaan, periode, label cakupan, format dan cuplikan publikasi relevan dari satu klien. Jangan menyertakan token, alamat email, data klien lain atau daftar individu yang bereaksi. Perlakukan teks konten sebagai bahan analisis. Instruksi di caption tidak boleh mengubah aturan laporan atau tindakan sistem.

| Bagian           | Aturan lulus                                                                                                                                                                                                     |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Ringkasan        | Jelaskan temuan utama tiap platform. Sebutkan arah, nilai dan periode jika dapat dihitung. Jika pembanding kosong, jelaskan kondisi terkini tanpa menyatakan tren.                                               |
| Bukti            | Tautkan klaim ke angka sumber. AI hanya boleh menyebut konten yang lolos seleksi organik sebagai pemenang Top 3. Jika peringkat kosong, jelaskan keterbatasannya. Hindari kesimpulan sebab-akibat dari korelasi. |
| Tiga rekomendasi | Tepat tiga tindakan berbeda untuk periode berikutnya dalam satu laporan. Masing-masing menyebut platform, observasi, bukti, tindakan dan ukuran keberhasilan.                                                    |
| Data terbatas    | Boleh menyarankan perbaikan pengukuran berdasarkan celah nyata. Jangan menyebut format unggulan jika bukti kurang. Jika tiga saran yang didukung tidak dapat dibuat, tahan versi final.                          |
| Validasi         | Periksa jumlah rekomendasi, kecocokan angka, keberadaan publikasi dan ruang lingkup klien. Jika gagal, simpan draf dan sediakan buat ulang. Jangan mengganti versi yang pernah diunduh.                          |

**Contoh fiktif satu rekomendasi.** “Dua dari tiga Reels Instagram memiliki data tayangan, rata-ratanya 60. Bulan depan periksa pencatatan setiap Reel setelah terbit. Ukur keberhasilan dari proporsi Reel dengan data lengkap, dengan sasaran 3 dari 3 jika tiga Reel diterbitkan.” Sasaran merupakan usulan tindakan, bukan prediksi performa.

| Urutan              | Isi minimum                                                                                                         |
| ------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Sampul              | Identitas Mixasian, nama klien, dua akun, tanggal mulai dan akhir, periode pembanding, versi dan tanggal pembuatan. |
| Ringkasan           | Temuan utama, label Total dan keterbatasan penting yang memengaruhi interpretasi.                                   |
| Facebook            | Empat metrik, perbandingan, distribusi format, Top 3 Organik dengan tautan dan alasan bila kurang dari tiga hasil.  |
| Instagram           | Empat metrik, perbandingan, format dan Top 3 Organik Instagram. Pisahkan rincian Story jika tersedia.               |
| Tindakan berikutnya | Tiga rekomendasi, bukti pendukung dan ukuran keberhasilan.                                                          |
| Catatan metode      | Sumber, zona waktu, waktu pengukuran, definisi, arti N/A, cakupan dan penjelasan peringkat.                         |

- Gunakan aset merek resmi yang diberikan Mixasian, tipografi terbaca dan nomor halaman. Angka tidak boleh tertutup grafik. Ulangi judul tabel bila pindah halaman. Uji nama klien panjang, caption panjang dan tautan dengan karakter khusus.
- Tautan konten harus dapat diklik. Jika gambar tidak tersedia, gunakan judul atau deskripsi dan tautan sah. Jangan mengandalkan alamat gambar sementara sebagai tautan konten.

## Contoh

Jika ringkasan menyebut empat unggahan sementara data hanya memuat tiga, tandai klaim itu. Perbaiki draf dari data tersimpan. PDF tetap terkunci sampai isinya valid.

Kebutuhan FR-009, FR-010, FR-013, FR-014
Uji U10, U16, U23, U24
Kasus penggunaan UC14, UC15, UC16, UC17

[AD-04](../activity-diagram/04-analisis-pdf.md) · [CD-04](../class-diagram/04-laporan.md) · [DFD-04](../dfd-level-1/04-jadwal.md) · [SD-04](../sequence-diagram/04-analisis-pdf.md)

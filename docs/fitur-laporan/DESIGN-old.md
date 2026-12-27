# DESIGN.md · Mixasian Social Media Reporting

Panduan ini menjaga tampilan aplikasi pelaporan tetap konsisten dengan antarmuka Mixasian di [sembilan screenshot](screenshot-sistem/). Gunakan [PRD](PRD.md) untuk menentukan fitur. Gunakan panduan ini untuk menentukan tampilan dan perilaku komponen.

**Ciri utama** · kanvas gelap, sidebar kiri permanen di desktop, judul putih tebal, panel tipis berlapis, kontrol ringkas dan tombol utama lavender. Biarkan area kosong tetap gelap. Warna paling ramai berasal dari logo Mixasian, ikon platform dan gambar konten.

## 1. Referensi visual

![Daftar klien Mixasian dengan sidebar gelap, tombol lavender dan tabel](screenshot-sistem/0-image.png)

| Gambar                                               | Gunakan sebagai acuan                                                                                                              |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| [00 · Client Account](screenshot-sistem/0-image.png) | Kerangka halaman, judul dan tanggal, toolbar, tabel, status, menu baris.                                                           |
| [01 · Otorisasi Meta](screenshot-sistem/1-image.png) | Perpindahan ke halaman milik Meta. Pertahankan tampilan resmi penyedia. Tema terang pada layar ini hanya berlaku di luar aplikasi. |
| [02 · Connect Meta](screenshot-sistem/2-image.png)   | Panel sempit rata kiri, pemilihan tunggal, pasangan avatar dan centang di kanan.                                                   |
| [03 · Manage Meta](screenshot-sistem/3-image.png)    | Status koneksi, tab, dua baris identitas, tombol berikon dan notifikasi kanan bawah.                                               |
| [04 · Detail Account](screenshot-sistem/4-image.png) | Hierarki menu akun, label formulir, kolom berbeda lebar, switch, tombol nonaktif.                                                  |
| [05 · Fokus input](screenshot-sistem/5-image.png)    | Bandingkan dengan 04 untuk melihat cincin fokus ungu tanpa perubahan ukuran bidang.                                                |
| [06 · Add content](screenshot-sistem/6-image.png)    | Dialog dua kolom, pilihan akun, pratinjau kosong dan footer tindakan.                                                              |
| [07 · Bulk Schedule](screenshot-sistem/7-image.png)  | Susunan filter, panel hasil kosong, ringkasan dan tindakan di bawah.                                                               |
| [08 · Edit content](screenshot-sistem/8-image.png)   | Dialog terisi, media dengan proporsi asli, navigasi pratinjau, tombol batal dan simpan.                                            |

Gambar desktop memiliki lebar sekitar 1.060–1.100 piksel. Ukuran dalam gambar dapat dipengaruhi zoom dan penskalaan. Nilai CSS, keluarga font, perilaku responsif dan tampilan halaman laporan di bawah adalah rekomendasi implementasi. Jika tersedia, gunakan aset serta gaya asli aplikasi Mixasian sebagai acuan akhir.

## 2. Warna

Nilai bertanda **sampel** diambil dari area warna dominan pada PNG. Nilai lainnya merupakan padanan yang diusulkan agar teks terbaca dan status mudah dibedakan. Gunakan nama token secara konsisten di seluruh halaman.

| Token CSS                    | Nilai                 | Pemakaian                                            |
| ---------------------------- | --------------------- | ---------------------------------------------------- |
| `--canvas`                   | `#0F1015`             | Sampel · latar utama dan dialog                      |
| `--sidebar`                  | `#161A20`             | Sampel · navigasi kiri                               |
| `--panel`                    | `#14181E`             | Sampel · tabel, formulir, panel pratinjau            |
| `--panel-inset`              | `#181C24`             | Sampel · kelompok kontrol di dalam panel             |
| `--table-head`               | `#1A2028`             | Sampel · kepala tabel dan permukaan notifikasi       |
| `--control`                  | `#1E222A`             | Sampel · select dan kontrol terisi                   |
| `--hover`                    | `#242830`             | Sampel · menu aktif dan latar hover netral           |
| `--account-active`           | `#313447`             | Sampel · klien yang sedang dibuka di sidebar         |
| `--choice-selected`          | `#20212A`             | Sampel · latar opsi akun terpilih                    |
| `--preview`                  | `#1F252D`             | Sampel · bidang kosong di belakang media             |
| `--border`                   | `#2B3039`             | Garis panel, pemisah dan tepi tabel                  |
| `--text`                     | `#F5F6FA`             | Judul, nilai utama dan label aktif                   |
| `--text-muted`               | `#ACB4C4`             | Tanggal, akun sekunder, catatan dan bantuan          |
| `--primary`                  | `#DACCFF`             | Sampel · tombol utama, centang, pilihan segmen aktif |
| `--on-primary`               | `#251C39`             | Teks dan ikon gelap di atas lavender                 |
| `--primary-hover`            | `#E5DBFF`             | Tombol utama saat diarahkan                          |
| `--focus`                    | `#AB99E6`             | Cincin fokus papan ketik                             |
| `--success` / `--success-bg` | `#62E5B7` / `#142C2E` | Aktif, terhubung, berhasil                           |
| `--warning` / `--warning-bg` | `#F5CB77` / `#352B1C` | Perlu ditinjau, data terbatas                        |
| `--danger` / `--danger-bg`   | `#FF999F` / `#351E26` | Koneksi gagal, unduhan tertahan                      |
| `--backdrop`                 | `rgb(0 0 0 / 70%)`    | Lapisan di belakang dialog                           |

Cadangkan lavender terang untuk aksi utama dan pilihan yang perlu dikenali cepat. Gunakan garis tipis serta perbedaan warna permukaan untuk memisahkan area. Hindari gradien latar, efek kaca, bayangan tebal dan warna platform yang memenuhi panel.

## 3. Tipografi, ikon dan ukuran

Bentuk huruf pada gambar menyerupai sans-serif geometris. Gunakan **Montserrat** sebagai pilihan awal, dengan `system-ui, sans-serif` sebagai cadangan. Nama font asli belum terkonfirmasi. Bandingkan bentuk dan panjang judul “Client Account” dengan gambar 00 sebelum menetapkan font.

| Elemen                                   | Ukuran / tinggi baris | Bobot                                |
| ---------------------------------------- | --------------------- | ------------------------------------ |
| Judul halaman desktop                    | 32 / 40 px            | 700                                  |
| Judul halaman ponsel                     | 24 / 32 px            | 700                                  |
| Judul dialog atau panel besar            | 18 / 26 px            | 600                                  |
| Judul bagian kecil                       | 16 / 24 px            | 600                                  |
| Isi, input, tombol, menu dan tab         | 14 / 20 px            | 400 untuk isi, 500–600 untuk kontrol |
| Bantuan, tanggal, header tabel dan badge | 12 / 16 px            | 400–600                              |
| Angka metrik laporan                     | 24 / 32 px            | 600–700                              |

- Gunakan huruf biasa pada label dan judul. Angka tabel rata kanan dengan digit berlebar tetap (`tabular-nums`). Tampilkan angka dan tanggal dalam format Indonesia.
- Ikon garis sederhana 16 px untuk tombol dan navigasi, 20–24 px untuk area kosong. Jarak ikon ke label 8 px. Gunakan satu keluarga ikon dengan ketebalan seragam.
- Gunakan logo warna asli Mixasian di kiri atas dengan rasio terjaga. Gunakan berkas resmi terpisah. Jangan memotong logo, avatar atau ikon dari screenshot untuk aset produksi.
- Gunakan skala jarak 4, 8, 12, 16, 20, 24, 32 px. Radius kontrol 6 px, panel dan dialog 8–10 px, avatar lingkaran. Border 1 px. Badge berbentuk persegi panjang kecil dengan sudut membulat.

## 4. Kerangka halaman

### Desktop

Pada gambar 00 berukuran 1088 × 566, sidebar berakhir sekitar x=170, isi utama mulai x=200 dan tabel berakhir x=1074. Gunakan proporsi ini sebagai titik pemeriksaan visual. Berikut dimensi awal untuk CSS pada ukuran layar normal.

| Bagian       | Aturan tata letak                                                                                                                      |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------- |
| Sidebar      | Lebar sekitar 16% layar, dibatasi 168–232 px. Tinggi penuh, garis kanan 1 px. Area akun dapat digulir, profil pengguna tetap di bawah. |
| Konten utama | Isi sisa ruang. Padding kiri 24–32 px, kanan 16–24 px, atas 24 px. Judul dan tepi kiri panel sejajar.                                  |
| Header       | Judul dan keterangan di kiri, aksi utama atau tombol kembali di kanan. Hindari bilah navigasi atas tambahan.                           |
| Panel        | Lebar mengikuti konten, padding 16–20 px, jarak antar-panel 12–16 px. Tabel menggunakan toolbar berpadding dan baris selebar panel.    |
| Koneksi      | Panel selebar sekitar 58% area isi, maksimum 640 px, rata kiri. Sisakan ruang di kanan.                                                |
| Formulir     | Label di atas input, jarak 6–8 px. Tinggi input dan tombol 36 px. Kolom nama fleksibel dan status sekitar 20–25% lebar.                |
| Daftar       | Toolbar 56–64 px, kepala tabel 36–40 px, baris identitas dua tingkat 56–64 px, footer ringkas.                                         |

### Sidebar dan halaman klien

Urutan menu adalah **Beranda, Klien, Riwayat Laporan**. Superadmin juga melihat **Pengguna** untuk mengelola akun dan penugasan. Strategist hanya melihat klien yang ditugaskan. Jika belum ada penugasan, tampilkan petunjuk untuk menghubungi Superadmin.

Bedakan tiga tingkat konteks seperti gambar 04. Menu aktif memakai `--hover`, akun terbuka memakai `--account-active`, submenu aktif memakai latar netral dengan indentasi. Ikon panah berubah arah saat grup dibuka.

Di halaman klien, tampilkan nama, status Meta dan tab **Laporan, Kondisi Data, Detail Klien**. Hanya Superadmin yang dapat membuka **Kelola Meta**. Kolom rentang tanggal berada di dekat tombol **Generate Report**.

### Responsif · usulan untuk layar yang belum tercakup

- **≥1024 px** · sidebar terbuka, toolbar horizontal, dialog dua kolom.
- **768–1023 px** · sidebar dapat dilipat menjadi rel ikon 64 px. Filter boleh berpindah baris. Pertahankan label lengkap melalui tooltip saat fokus.
- **<768 px** · gunakan tombol menu dan panel navigasi geser. Konten satu kolom, padding 16 px, sasaran sentuh minimal 44 px. Tab boleh bergulir mendatar. Tabel lebar bergulir di dalam panel saja.
- Pada ponsel, tampilkan formulir sebelum pratinjau. Dialog memenuhi ruang tersedia, dengan tombol aksi tetap mudah dijangkau. Jangan biarkan footer menutupi input saat papan ketik terbuka.

## 5. Komponen dan interaksi

![Pengelolaan akun dengan tab, badge, baris identitas dan notifikasi](screenshot-sistem/3-image.png)

| Komponen             | Tampilan dan perilaku                                                                                                                                                                |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Tombol utama         | Isi lavender, teks gelap, padding horizontal 12–16 px. Pilih satu aksi utama dalam satu konteks, misalnya “Tambah klien” atau “Simpan perubahan”.                                    |
| Tombol sekunder      | Latar kanvas, border tipis, ikon dan teks terang. Gunakan untuk “Periksa koneksi”, “Batal” dan “Kembali”.                                                                            |
| Aksi berisiko        | Gunakan tombol sekunder dengan kata kerja eksplisit. Konfirmasi pemutusan koneksi dengan nama klien dan dampaknya. Gunakan warna bahaya di langkah konfirmasi.                       |
| Pencarian dan filter | Ikon pencarian di kiri, filter status di kanan. Pencarian memakai sekitar 28% lebar tabel pada desktop. Pertahankan kata kunci saat hasil kosong.                                    |
| Tabel klien          | Avatar bertumpuk dengan lencana Facebook dan Instagram, nama tebal, nama akun sekunder, aksi “Kelola Meta”, status dan menu tiga titik di kanan. Rentang hasil di kiri bawah.        |
| Pemilih akun         | Seluruh baris dapat dipilih. Satu pasangan Page dan Instagram memakai radio dengan centang bulat di kanan. Gunakan checkbox persegi hanya untuk pilihan jamak yang memang diizinkan. |
| Input dan select     | Input teks mengikuti warna panel. Select sedikit lebih terang dan memiliki chevron. Tampilkan label tetap, bantuan di bawah dan pesan kesalahan dekat bidang.                        |
| Switch               | Jalur abu saat mati, ungu redup saat hidup. Posisi kenop dan teks “Aktif” atau “Nonaktif” harus ikut berubah.                                                                        |
| Status               | Pisahkan status koneksi, kelengkapan data dan kesiapan unduhan. Tampilkan label teks bersama warna.                                                                                  |
| Toast                | Panel kecil di kanan bawah, ikon hasil dan satu kalimat. Sukses boleh hilang otomatis. Gangguan yang menahan laporan tetap terlihat di halaman.                                      |
| Keadaan kosong       | Ikon garis di tengah, instruksi singkat dan penjelasan satu atau dua baris, seperti gambar 07. Berikan tindakan yang relevan.                                                        |

### Keadaan kontrol

- **Hover** · naikkan kecerahan latar sedikit. Hindari perubahan ukuran atau posisi.
- **Fokus** · cincin 2 px berwarna `--focus` dengan jarak 2 px. Pastikan fokus terlihat pada latar gelap dan tombol lavender. Bandingkan [input biasa](screenshot-sistem/4-image.png) dengan [input fokus](screenshot-sistem/5-image.png).
- **Dipilih** · gunakan latar pilihan, border lavender redup dan tanda centang. Status tetap terbaca tanpa mengandalkan warna.
- **Nonaktif** · redupkan seperti tombol simpan pada gambar 04. Jelaskan prasyarat di dekat aksi bila pengguna belum dapat melanjutkan.
- **Memproses** · pertahankan lebar tombol, tampilkan indikator dan kata kerja seperti “Menyimpan…”. Cegah klik berulang. Gunakan placeholder sesuai bentuk baris saat memuat data.
- **Gagal** · pertahankan masukan yang aman, tampilkan penyebab dan langkah pemulihan. Hindari menampilkan token atau pesan mentah penyedia.

### Dialog dan pratinjau

![Referensi tata letak dialog dua kolom dengan pratinjau](screenshot-sistem/8-image.png)

Gunakan dialog terpusat dengan lapisan gelap, batas tipis dan lebar sekitar 72% layar desktop, maksimum 960 px. Batasi tinggi ke ruang layar dikurangi 32 px. Judul dan konteks klien di kiri atas, tombol tutup di kanan. Isi bergulir terpisah dari footer.

Kolom kiri memuat kontrol, kolom kanan memuat pratinjau dengan perbandingan sekitar 56:44 dan celah 20 px. Jaga proporsi media. Pada dokumen PDF, gunakan halaman utuh dengan kontrol halaman dan perbesar. Footer dipisahkan garis, tombol “Batal” lalu tindakan utama di kanan. Saat dialog dibuka, pindahkan fokus ke dalamnya, batasi navigasi Tab, dukung Escape dan kembalikan fokus ke pemicu ketika ditutup.

## 6. Penerapan pada Social Media Reporting

Gunakan gambar 04–08 sebagai referensi susunan panel dan formulir. Untuk [tahap awal](PRD.md), utamakan pemilihan tanggal, pratinjau, edit dan unduhan PDF.

| Layar           | Susunan yang disarankan                                                                                                                         |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Beranda         | Klien yang bisa diakses dan laporan terbaru dari data tersimpan.                                                                                |
| Klien           | Superadmin mengatur akun, profil dan koneksi. Strategist memilih klien yang ditugaskan.                                                         |
| Kondisi Data    | Dua bagian terpisah untuk Facebook dan Instagram. Tampilkan cakupan periode, waktu pengambilan, metrik terbatas, alasan dan tindakan perbaikan. |
| Laporan         | Klien, tanggal mulai dan akhir, zona waktu, pembanding dan Generate Report. Hanya tombol ini yang memulai pengambilan data Meta.                |
| Pratinjau       | Tampilkan halaman, nomor versi, Edit laporan dan Unduh PDF. Setelah revisi, tampilkan pratinjau terbaru sebelum mengaktifkan unduhan.           |
| Riwayat laporan | Filter klien dan rentang tanggal. Tampilkan versi, waktu, status dan hasil unduhan. PDF dibagikan secara manual lewat WhatsApp.                 |

### Metrik dan Top 3 Organik

- Dalam tiap bagian platform, tampilkan reach, views, interaksi dan pertumbuhan pengikut. Gunakan satu panel dengan empat kolom di desktop, dua di tablet dan satu di layar sempit. Setiap metrik menampilkan nilai, pembanding, perubahan dan cakupan.
- Tampilkan **0** untuk angka nol yang sah. Gunakan **N/A** disertai alasan untuk data yang tidak tersedia. Tampilkan tanda dan kata seperti “+12,5% naik” atau “−3,0% turun”. Grafik memiliki legenda serta tabel angka yang dapat dibaca tanpa warna.
- Tampilkan **Top 3 Organik** untuk Facebook dan Instagram secara terpisah. Setiap baris memuat nomor, gambar kecil bila tersedia, format, tautan, waktu ukur dan tayangan organik rata kanan.
- Jika hanya satu atau dua konten memenuhi syarat, tampilkan sebanyak itu dan jelaskan alasannya. Jika kosong, tampilkan pesan tentang ketersediaan data organik. Jangan menambahkan konten iklan atau baris kosong untuk melengkapi daftar.
- Pada tahap berikutnya, tampilkan **Top 3 Ads Performance** di bagian iklan tersendiri. Cantumkan metrik pemeringkatan setelah tim menentukannya.
- Bingkai pratinjau mengikuti tema gelap aplikasi. Pertahankan warna dan tipografi dokumen PDF sesuai templat cetak Mixasian agar pratinjau sama dengan lampiran.

### Status dan tindakan

| Keadaan             | Penanda                          | Tindakan                                               |
| ------------------- | -------------------------------- | ------------------------------------------------------ |
| Terhubung atau siap | Hijau mint dan centang           | Lihat detail atau pratinjau                            |
| Data terbatas       | Kuning dan ikon informasi        | Buka alasan N/A                                        |
| Menunggu pratinjau  | Kuning dan ikon dokumen          | Buka pratinjau versi terbaru                           |
| Laporan tertahan    | Merah lembut dan ikon peringatan | Jelaskan sumber gagal dan tampilkan tindakan pemulihan |
| PDF gagal dibuat    | Pesan kesalahan di area dokumen  | Coba lagi tanpa mengambil ulang data Meta              |
| Versi sudah berubah | Nomor versi terbaru              | Buka versi terbaru sebelum menyimpan atau mengunduh    |

## 7. Pemeriksaan sebelum menerima tampilan

1. Bandingkan daftar klien pada viewport 1088 × 566 dengan gambar 00. Periksa posisi sidebar, awal judul, lebar tabel, tinggi baris dan ruang kosong.
2. Bandingkan pemilihan akun dengan gambar 02 serta halaman terhubung dengan gambar 03. Nama panjang tidak boleh menimpa badge atau tindakan.
3. Uji fokus, pilihan, tombol nonaktif dan pesan kesalahan dengan papan ketik. Sasaran kontras minimal 4,5:1 untuk teks biasa dan 3:1 untuk teks besar serta indikator kontrol yang penting.
4. Uji dialog kosong dan terisi dengan gambar 06 dan 08. Pastikan tombol footer tetap terlihat pada layar pendek dan saat zoom 200%.
5. Periksa lebar 390, 768, 1088 dan 1440 px. Pastikan tidak ada gulir horizontal seluruh halaman, label terpotong atau aksi yang hilang.
6. Uji tampilan dengan angka panjang, nol, N/A, daftar organik kosong, satu hingga tiga hasil dan unduhan tertahan. Cocokkan urutan dan nilai pada pratinjau serta PDF.

Gunakan gambar yang sudah disamarkan saat berbagi contoh di luar tim. Nama akun, avatar dan detail otorisasi pada referensi tidak perlu disalin ke data contoh.

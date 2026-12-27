# Menjalankan tes API Meta di Postman

1. Di Postman Desktop pilih **Import**. Pilih [koleksi v2.1](Mixasian.postman_collection.json) dan [environment](Mixasian.postman_environment.json). Gunakan workspace pribadi atau lokal.
2. Aktifkan **Mixasian v27.0 lokal**. Isi nilai lokal `USER_TOKEN` dan `PAGE_TOKEN` dengan token yang masih berlaku, tanpa awalan Bearer. Jangan membagikan nilai atau hasil mentah. File impor mengosongkan keduanya.
3. Periksa `PAGE_ID`. ID bawaan mengacu ke Oka Mixasian. Jika berganti akun, ganti semua ID contoh yang tersimpan agar request individual tidak memakai aset lama. Gunakan teks untuk ID panjang.
4. Sesuaikan `SINCE` dan `UNTIL` untuk folder 07. Nilai awal 2026-12-01 dan 2026-12-21 adalah parameter uji. Periksa batas waktu aktual di respons. Folder lain memakai rentang bawaan Meta atau lifetime.
5. Buka koleksi **Mixasian | Meta Reporting v27.0**. Pilih **Run collection**, centang tujuh folder sesuai urutan, gunakan satu iterasi dan jeda 200 ms. Jangan aktifkan penyimpanan respons sensitif atau pemutakhiran nilai bersama. Klik **Run**.
6. Periksa jumlah request yang berjalan, dua pemeriksaan per request, serta tab hasil tes. Bandingkan dengan [laporan eksekusi](../04-status-dan-uji-lanjutan.md). Jangan mengekspor log mentah karena M03 mengembalikan token dan paging dapat memuat kredensial.

## Variabel yang dipakai

- M01, A01, M02 dan M03 memakai User Token. M02 memeriksa akses ANALYZE. M03 memilih token Page berdasarkan PAGE_ID jika PAGE_TOKEN kosong.
- Facebook memakai PAGE_TOKEN bila terisi. Instagram memakai USER_TOKEN bila terisi. Tidak ada request perubahan data.
- M04, M21, M10 dan M16 mengatur ID Instagram, post, media, dan Story pada lingkup run. Daftar memakai item pertama. Bila daftar kosong, cek kembali ID contoh sebelum mengulang.
- Untuk menguji carousel, atur MEDIA_ID ke ID carousel dan jalankan **D02** sendiri. Untuk Story gunakan ID aktif dengan penonton cukup. Jika ingin menguji satu post tertentu, jalankan folder atau request yang tidak menimpa ID pilihan.
- Jika token yang diperlukan tidak tersedia, script dapat melewati request. Request yang dilewati tidak dihitung sebagai lulus.

## Membaca pemeriksaan

Tes pertama mensyaratkan HTTP 200 tanpa error Meta. Tes kedua memeriksa field yang dibutuhkan, nama metrik dan keberadaan angka, atau struktur data sesuai request. Nol numerik diterima. Daftar kosong, rincian kosong, dan field yang hilang gagal memenuhi kebutuhan data. Kegagalan ini dapat terjadi meskipun server menerima request.

F07 sengaja dipertahankan sebagai uji kompatibilitas untuk metrik lama. Kegagalan pada akun uji dicatat apa adanya. Gunakan folder 07 untuk membandingkan angka, bukan sebagai bukti bahwa angka sudah cocok dengan Business Suite.

Rujukan [Meta Page Insights](https://developers.facebook.com/docs/graph-api/reference/insights/) dan [Instagram Insights](https://developers.facebook.com/docs/instagram-platform/insights/).

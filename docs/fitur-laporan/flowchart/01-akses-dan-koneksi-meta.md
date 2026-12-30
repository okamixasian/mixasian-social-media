# FC-01 · Akun dan penugasan klien

[Flowchart](../FLOWCHART.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

```mermaid
flowchart TD
A([Masuk]) --> B{Akun aktif?}
B -->|Tidak| Z([Tolak akses])
B -->|Ya| C{Superadmin?}
C -->|Ya| D[Kelola akun, klien, koneksi dan penugasan]
D --> E[Catat perubahan]
E --> F[Semua klien]
C -->|Tidak| G[Filter penugasan Strategist]
G --> H{Ada penugasan aktif?}
H -->|Tidak| I([Tampilkan daftar kosong])
H -->|Ya| J[Pilih klien]
F --> J
J --> K{Akses klien masih sah?}
K -->|Tidak| Z
K -->|Ya| L([Buka form periode])
```

## Aturan

Superadmin membuka **Pengguna**, menambah akun, memilih peran dan menetapkan klien. Sebelum menyimpan, tampilkan daftar klien yang akan ditambahkan dan dicabut. Catat pelaku, waktu dan perubahan. Menonaktifkan akun menghentikan akses tanpa menghapus laporan.

Di **Klien**, Superadmin mengisi nama dan zona waktu, mengatur akses Meta melalui **Connect Meta** dan menetapkan Page serta Instagram Professional yang terkait. Otorisasi hanya menyiapkan akses. Tunda pembacaan data akun, pengecekan pasangan dan pengambilan metrik sampai Generate. Jangan memakai akun lain sebagai pengganti jika verifikasi gagal.

Jika Superadmin mengganti pasangan akun, pertahankan identitas sumber pada versi lama. Jangan membandingkan angka antar akun. Saat berpindah klien, tutup pratinjau sebelumnya dan kosongkan pilihan tanggal.

## Contoh

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

[AD-01](../activity-diagram/01-koneksi-meta.md) · [CD-01](../class-diagram/01-akses.md) · [DFD-01](../dfd-level-1/01-klien.md) · [SD-01](../sequence-diagram/01-koneksi-meta.md)

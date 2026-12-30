# AD-01 · Akun dan penugasan klien

[Activity Diagram](../ACTIVITY_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

```mermaid
flowchart TD
A(["Mulai"]) --> B["Superadmin · Buka Pengguna dan pilih akun"]
B --> C{"Akun aktif dan peran Strategist?"}
C -->|Ya| D["Simpan daftar klien yang dipilih"]
C -->|Tidak| E["Perbaiki akun atau batalkan penugasan"]
D --> F["Baca hak terbaru saat pengguna masuk"]
E --> Z([Selesai atau perbaiki masalah])
F --> G(["Daftar hanya memuat klien yang diizinkan"])
```

## Aturan

Periksa akun aktif, peran dan akses klien di server untuk setiap permintaan, termasuk pencarian, detail, status, revisi, pratinjau dan file. Tolak akses langsung lintas klien. Jangan tampilkan kredensial.

## Contoh

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

[CD-01](../class-diagram/01-akses.md) · [DFD-01](../dfd-level-1/01-klien.md) · [FC-01](../flowchart/01-akses-dan-koneksi-meta.md) · [SD-01](../sequence-diagram/01-koneksi-meta.md)

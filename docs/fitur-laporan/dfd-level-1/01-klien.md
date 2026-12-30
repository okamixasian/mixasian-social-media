# DFD-01 · Akun dan penugasan klien

[DFD Level 1](../DFD_LEVEL_1.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

```mermaid
flowchart LR
SA["Superadmin"]
N11(["1.1 · Periksa peran"])
N13(["1.3 · Batasi daftar klien"])
ST["Strategist"]
S1[("S1 · Akun dan klien")]
N12(["1.2 · Atur akses"])
SA -->|D01 · Pengaturan akun, klien, koneksi dan penugasan| N11
N13 -->|D02 · Hasil pengaturan dan daftar lengkap| SA
ST -->|D03 · Identitas dan pilihan klien| N11
N13 -->|D04 · Daftar sesuai penugasan atau penolakan| ST
N13 -->|Akun, klien, koneksi dan penugasan| S1
S1 -->|Peran serta akses aktif| N11
N11 -->|Peran terverifikasi| N12
N12 -->|Penugasan terkini| N13
```

## Aturan

1.1 Periksa peran

1.2 Atur akses

1.3 Batasi daftar klien

USER_ACCOUNT.role berisi SUPERADMIN atau STRATEGIST. ASSIGNMENT hanya diperlukan untuk Strategist. Cegah dua penugasan aktif untuk pasangan pengguna dan klien yang sama. Simpan tanggal berakhir saat akses dicabut. Catat perubahan pengguna tanpa klien pada AUDIT_EVENT dengan client_id kosong.

## Contoh

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

[AD-01](../activity-diagram/01-koneksi-meta.md) · [CD-01](../class-diagram/01-akses.md) · [FC-01](../flowchart/01-akses-dan-koneksi-meta.md) · [SD-01](../sequence-diagram/01-koneksi-meta.md)

# SD-01 · Akun dan penugasan klien

[Sequence Diagram](../SEQUENCE_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

```mermaid
sequenceDiagram
actor U as Pengguna
participant A as Aplikasi
participant D as Penyimpanan
actor S as Superadmin
S->>A: Atur akun, peran dan penugasan
A->>D: Periksa peran Superadmin
alt Superadmin aktif
 A->>D: Simpan perubahan dan audit
 A-->>S: Daftar klien terbaru
else Tidak berhak
 A-->>S: Tolak perubahan
end
U->>A: Buka daftar klien
A->>D: Filter berdasarkan peran dan penugasan aktif
D-->>A: Daftar yang diizinkan
A-->>U: Daftar atau petunjuk jika kosong
```

## Aturan

USER_ACCOUNT.role berisi SUPERADMIN atau STRATEGIST. ASSIGNMENT hanya diperlukan untuk Strategist. Cegah dua penugasan aktif untuk pasangan pengguna dan klien yang sama. Simpan tanggal berakhir saat akses dicabut. Catat perubahan pengguna tanpa klien pada AUDIT_EVENT dengan client_id kosong.

## Contoh

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

[AD-01](../activity-diagram/01-koneksi-meta.md) · [CD-01](../class-diagram/01-akses.md) · [DFD-01](../dfd-level-1/01-klien.md) · [FC-01](../flowchart/01-akses-dan-koneksi-meta.md)

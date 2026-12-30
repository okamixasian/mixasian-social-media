# CD-01 · Akun dan penugasan klien

[Class Diagram](../CLASS_DIAGRAM.md) · [PRD](../PRD.md) · [Spesifikasi](../../../specs/001-generate-reports/spec.md)

Superadmin mengelola semua akun pengguna, klien, koneksi Meta, penugasan dan laporan. Strategist adalah admin biasa. Ia hanya dapat melihat dan mengolah laporan klien yang masih ditugaskan kepadanya. Klien menerima PDF di luar aplikasi.

```mermaid
classDiagram
class UserAccount {
    -uuid id
    -string role
    -string name
    -string email
    -string status
}
class Client {
    -uuid id
    -string name
    -string timezone
    -string status
}
class Assignment {
    -uuid id
    -uuid client_id
    -uuid user_id
    -datetime starts_at
    -datetime ends_at
}
class AuditEvent {
    -uuid id
    -uuid client_id
    -uuid actor_id
    -string action
    -string object_type
    -string object_key
    -datetime occurred_at
    -json change_summary
}
Client "1" -- "0..*" Assignment : client_id
UserAccount "1" -- "0..*" Assignment : user_id
Client "0..1" -- "0..*" AuditEvent : client_id
UserAccount "0..1" -- "0..*" AuditEvent : actor_id
class AccessService {
    +assign(userId, clientId) void
    +revoke(userId, clientId) void
    +canAccess(userId, clientId) Boolean
}
AccessService ..> UserAccount : menggunakan
AccessService ..> Client : menggunakan
AccessService ..> Assignment : menggunakan
AccessService ..> AuditEvent : menggunakan
```

## Aturan

USER_ACCOUNT.role berisi SUPERADMIN atau STRATEGIST. ASSIGNMENT hanya diperlukan untuk Strategist. Cegah dua penugasan aktif untuk pasangan pengguna dan klien yang sama. Simpan tanggal berakhir saat akses dicabut. Catat perubahan pengguna tanpa klien pada AUDIT_EVENT dengan client_id kosong.

## Contoh

Superadmin menugaskan A dan B kepada Strategist. Jika akses B dicabut, B hilang dari daftar dan tautan lama ditolak. Pengguna tetap dapat membuka A.

Kebutuhan FR-001, FR-002, FR-003, FR-017
Uji U01, U02, U03, U04, U09
Kasus penggunaan UC01, UC02, UC03, UC04, UC05

[AD-01](../activity-diagram/01-koneksi-meta.md) · [DFD-01](../dfd-level-1/01-klien.md) · [FC-01](../flowchart/01-akses-dan-koneksi-meta.md) · [SD-01](../sequence-diagram/01-koneksi-meta.md)

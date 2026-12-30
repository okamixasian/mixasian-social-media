# Mixasian Social Media Reporting — System Flow, Actors & UI Context

Dokumen ini merangkum seluruh arsitektur alur UI, aktor, hak akses, koneksi antar-layar, state sistem, dan aturan bisnis dari prototipe **Mixasian Social Media Reporting** hingga revisi **REV.2**. Dokumen ini disusun sebagai acuan untuk membuat **Use Case Diagram**, **Activity Diagram**, **State Diagram**, maupun audit kelengkapan alur sistem.

---

## 1. Aktor Sistem & Hak Akses (RBAC)

| Aktor                             | Deskripsi                                                                                                | Hak Akses Utama                                                                                                                                                                                                                                                                                                                                                         | Batasan / Kondisi Khusus                                                                                                                                                                                                                                                                                                                               |
| :-------------------------------- | :------------------------------------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Superadmin**                    | Pengelola utama sistem & agensi                                                                          | • Melihat seluruh klien aktif<br>• Mengelola klien (Tambah, Edit, Nonaktifkan)<br>• Mengelola pengguna & penugasan klien ke Strategist<br>• Mengelola koneksi Meta & aset (FB Page / IG)<br>• Melihat & meng-generate seluruh laporan klien<br>• Mengakses grup menu **Admin** (`Clients`, `Upload Activity`, `User`)                                                   | Saat mengklik menu di grup **Admin**, state klien aktif otomatis dikosongkan (`Clear Selection`) agar kembali ke mode manajemen global.                                                                                                                                                                                                                |
| **Admin Strategist (Assigned)**   | Strategist yang sudah mendapat penugasan klien (contoh: `CL-001` Kopi Nusantara, `CL-002` Batik Lestari) | • Melihat hanya klien yang ditugaskan kepadanya<br>• Memilih klien dari daftar atau dropdown sidebar<br>• Melihat profil & detail klien (**Read-Only**)<br>• Melihat, mengedit narasi/kesimpulan, membandingkan periode, meng-generate laporan, dan mengunduh PDF/DOCX untuk klien yang ditugaskan<br>• Mengelola jadwal email & melihat insights klien yang ditugaskan | • Tidak melihat grup menu **Admin** (`Clients`, `Upload Activity`, `User`)<br>• Tidak bisa menambah/mengubah data master klien atau memutus koneksi Meta di `ClientDetail.html`<br>• Tidak bisa melihat klien yang tidak ditugaskan kepadanya.                                                                                                         |
| **Admin Strategist (Unassigned)** | Strategist yang belum mendapat penugasan klien sama sekali                                               | • Login & melihat profil diri sendiri (`UserProfile.html`)                                                                                                                                                                                                                                                                                                              | • Halaman utama (`Dashboard.html`) & daftar laporan (`Reports.html`) menampilkan **Empty State**: _"Anda belum mendapat penugasan klien. Hubungi superadmin untuk mendapatkan penugasan klien."_<br>• Dropdown klien di sidebar tidak menampilkan daftar klien (_No clients assigned yet_)<br>• Menu navigasi klien di sidebar kiri tetap tersembunyi. |
| **PIC Klien (External)**          | Kontak person di sisi klien                                                                              | • Menerima email uji / laporan bulanan<br>• Memberikan persetujuan izin kirim (_PIC Approval_)                                                                                                                                                                                                                                                                          | Berinteraksi di luar workspace internal atau melalui modul `pic-approval/` & email.                                                                                                                                                                                                                                                                    |

---

## 2. Arsitektur Navigasi & State Sidebar

Sidebar kiri (`#app-sidebar`) adalah pengontrol konteks utama di seluruh aplikasi dan memiliki **2 state utama**:

### State A: Belum Ada Klien Dipilih (`activeClientId == ""`)

- **Tampilan Sidebar**:
    - Header logo Mixasian + ikon `dock_to_left`
    - Dropdown **Client**: menampilkan `"Select Client"` / `"No client selected"`
    - **Client-Scoped Menu** (`Home`, `Reports`, `Schedule`, `Insights`, `Setting Account`): **TERSEMBUNYI (`hidden`)**
    - **Admin Group** (`Clients`, `Upload Activity`, `User`): **Tampil hanya untuk Superadmin**, tersembunyi untuk Admin Strategist
    - Footer Profil Pengguna (`UserProfile.html`) + tombol Logout
- **Halaman yang Ditampilkan**:
    - Jika berada di `Dashboard.html` (**Client Overview**): menampilkan ringkasan statistik, daftar klien yang bisa diakses, dan tombol aksi **`Select Client`** pada setiap baris klien.
    - Jika membuka halaman client-scoped (`ClientDetail.html`, `Reports.html`) tanpa klien aktif: menampilkan **Unselected Client Guard** yang mengarahkan pengguna memilih klien terlebih dahulu.

### State B: Klien Aktif Dipilih (`activeClientId != ""`)

- **Pemicu Masuk ke State B**:
    1. Mengklik tombol **`Select Client`** pada tabel di `Dashboard.html`
    2. Memilih salah satu nama klien dari **Client Switcher Dropdown** di sidebar kiri
- **Efek Transisi**:
    - `mixasian_active_client_id` tersimpan di `localStorage`
    - Dropdown **Client** di sidebar berubah menampilkan inisial + nama klien aktif (misal: `KN — Kopi Nusantara`)
    - **Client-Scoped Menu** di sidebar kiri **AKTIF TAMPIL** dengan urutan:
        1. `Home` → `screens/dashboard/Dashboard.html`
        2. `Reports` → `screens/reports/Reports.html`
        3. `Schedule` → `screens/schedule/ScheduleSettings.html`
        4. `Insights` → `screens/ai-insights/AiSummary.html`
        5. `Setting Account` → `screens/meta/MetaManage.html`
    - Halaman langsung diarahkan ke **Profil & Detail Klien** (`screens/clients/ClientDetail.html?client=<id>`). _Catatan: Profil & Detail Klien bukan item menu di sidebar kiri, melainkan halaman landing utama setelah klien dipilih._

### Transisi Bolak-Balik (Admin ↔ Client Overview)

- **Masuk ke Menu Admin**: Ketika Superadmin mengklik salah satu menu di grup **Admin** (`Clients`, `Upload Activity`, `User`), `mixasian_active_client_id` otomatis di-reset ke kosong (`""`) dan menu client-scoped disembunyikan.
- **Kembali ke Halaman Awal dari Menu Admin**: Ketika Superadmin berada di halaman Admin (`Clients.html`, `Users.html`, `DeliveryHistory.html`) dan mengklik **Clear Selection** pada dropdown **Client** di sidebar, state klien tetap kosong dan halaman langsung diarahkan kembali ke **`Dashboard.html`** (halaman utama pemilihan klien).
- **Memilih Klien Langsung dari Menu Admin**: Jika Superadmin membuka dropdown **Client** saat di halaman Admin dan langsung mengklik salah satu nama klien, sistem menyimpan klien tersebut dan langsung mengarahkannya ke `ClientDetail.html?client=<id>`.

---

## 3. Peta Layar & Koneksi Antar-Halaman

### A. Autentikasi

- `screens/auth-login/Login.html` → masuk ke `Dashboard.html` atau ke `ForgotPassword.html`
- `screens/auth-forgot-password/ForgotPassword.html` → kirim tautan reset → `ResetPassword.html`
- `screens/auth-reset-password/ResetPassword.html` → simpan sandi baru → kembali ke `Login.html`

### B. Halaman Utama & Manajemen Klien

- `screens/dashboard/Dashboard.html` (**Client Overview**):
    - Menampilkan Role Simulator (untuk uji prototipe), kartu ringkasan status laporan, tabel klien yang dapat diakses, dan catatan generasi terbaru.
    - Aksi **`Select Client`** → `ClientDetail.html?client=<id>` (mengaktifkan sidebar menu kiri).
    - Aksi Superadmin (`Manage Clients`, `Users`, `Add Client`) → `Clients.html` / `Users.html`.
- `screens/clients/ClientDetail.html` (**Profil & Detail Klien**):
    - Landing page utama setelah memilih klien.
    - Menampilkan detail profil klien, status koneksi Meta, dan CTA **`Buat Laporan`** → `Reports.html`.
    - Mode **Read-Only** otomatis aktif jika peran adalah **Admin Strategist** (tombol Edit Klien & Nonaktifkan Klien disembunyikan/dinonaktifkan).
- `screens/clients/Clients.html` (**Kelola Klien — Superadmin Only**):
    - Sub-tab ke `Users.html`.
    - Tambah, edit, nonaktifkan klien, atau tautan `Hubungkan Ulang` ke `MetaAuth.html`.
    - Jika dibuka oleh Strategist → menampilkan **Access Denied Guard**.

### C. Pengaturan Akun Meta (`Setting Account`)

- `screens/meta/MetaManage.html` → hubungkan/kelola aset Meta → `MetaConnect.html` → `MetaAuth.html` → `MetaSelectAssets.html`.

### D. Modul Laporan (`Reports` & `Report Details`)

1. `screens/reports/Reports.html` (**Daftar Laporan per Klien & Periode**):
    - **Filter Bar Atas**:
        - `Search Client, Period, or Version`
        - `Report Period` (`All Periods` sebagai default, atau filter periode spesifik misal `1 - 31 Dec 2026`, `1 - 30 Nov 2026`)
        - `Report Status` (`All Statuses`, `Processing`, `Ready to Download`, `Needs Review`, `No Report Yet`)
    - **Struktur Daftar (REV.2)**:
        - Tidak ada tombol `Create New Version` di kartu header klien.
        - Setiap periode yang berbeda ditampilkan sebagai **kelompok periode terpisah** (`.period-report-group`).
        - Tiap kelompok periode memiliki **1 baris utama**: `Nama Klien — Rentang Tanggal — Status — 1 tombol View Report`.
        - Di bawah baris utama terdapat **info list versi** yang ringkas (badge versi + tanggal/jam pembuatan, tanpa pengulangan tombol `View Report`).
    - **Tombol Header `Generate Report`**: membuka modal tarik data Meta API untuk rentang tanggal tertentu dan membuat kelompok periode baru.
    - **Klik `View Report`**: membuka `ReportOverview.html?version=<ver>&period=<period>`.

2. **5 Tab Sub-Navigasi di Dalam Detail Laporan** (semua menggunakan istilah Bahasa Inggris untuk menu/tab, sedangkan narasi/kesimpulan tetap Bahasa Indonesia):
    - **Tab 1 — `Overview`** (`screens/reports/ReportOverview.html`):
        - Breadcrumb kembali ke `Reports.html` + pemilih versi (`Report Version`: `v2`, `v1`).
        - Ringkasan performa utama, status review/ditahan, tombol `Edit Report`, dan CTA `Report Preview & Download` → `PdfPreview.html`.
    - **Tab 2 — `Account Performance`** (`screens/reports/ReportPlatforms.html`):
        - Metrik detail **Facebook Insight** & **Instagram Insight**.
        - Dilengkapi tombol toggle **`Compare Previous Period`**: menampilkan kolom perbandingan berdampingan (**kiri = periode sebelumnya**, **kanan = periode saat ini**) tanpa tab terpisah, serta tetap mempertahankan blok **Kesimpulan** berbahasa Indonesia.
    - **Tab 3 — `Content Performance`** (`screens/reports/ReportTopContent.html`):
        - Daftar **Top 3 Konten** terbaik beserta metrik performanya.
    - **Tab 4 — `Recommendations`** (`screens/ai-insights/AiSummary.html`):
        - Ringkasan analisis & rekomendasi AI (berbahasa Indonesia), dapat ditinjau/disesuaikan bersama `AiEvidence.html` & `AiRecommendations.html`.
    - **Tab 5 — `Report Preview`** (`screens/pdf/PdfPreview.html`):
        - Header atas bersih (tanpa tombol aksi di kanan atas).
        - Pemilih versi (`#report-version-select`): mendukung state **`No PDF Generated (0 Versions)`**, **`v2`**, atau **`v1`**.
        - Panel kanan **`PDF File Details`**:
            - Metadata: `Report Version`, `Version History`, `Saved At`, `File Status`.
            - Tombol **`View Version History`** → `PdfVersionHistory.html`.
            - Tombol **`Generate New Report`**: menyimpan versi PDF baru & memperbarui riwayat versi.
            - **Duplicate Guard**: mencegah generasi ganda jika versi saat ini sudah dibuat dengan data yang sama tanpa perubahan.
            - **0-Version Guard**: jika belum ada PDF (`0 Versions`), tombol **`Download PDF`** dan **`Download DOCX`** dinonaktifkan (_disabled_) dan muncul pesan arahan untuk menekan **Generate New Report** terlebih dahulu.
            - **Direct Download Versi Lama**: memilih versi lama (`v1` atau `v2`) langsung mengaktifkan **`Download PDF`** dan **`Download DOCX`** tanpa perlu _regenerate_.

3. `screens/pdf/PdfVersionHistory.html`:
    - Menampilkan tabel riwayat seluruh versi PDF yang pernah disimpan beserta catatan perubahan dan aksi unduh/buka.

### E. Penjadwalan & Pengiriman (`Schedule` & `Upload Activity`)

- `screens/schedule/ScheduleSettings.html` (**Schedule** di menu klien):
    - Mengatur penerima email bulanan, tanggal pengiriman, preview email, kirim email uji, dan jeda jadwal.
    - Sub-tab terhubung ke `PicApprovalStatus.html` dan `DeliveryHistory.html`.
- `screens/delivery-history/DeliveryHistory.html` (**Upload Activity** di menu Admin):
    - Log status pengiriman laporan (berhasil, gagal, duplikat, kirim ulang).

### F. Profil Pengguna

- `screens/profile/UserProfile.html`: informasi akun, ganti kata sandi (`ChangePassword.html`), dan konfirmasi logout (`LogoutConfirmModal.html`).

### G. Modul Terisolasi / Belum Dihubungkan (Wireframe Cadangan)

- `screens/data-health/` (`SyncStatus.html`, `MetaSuiteValidation.html`, `MetricAvailability.html`, `SyncHistory.html`, `SyncModal.html`):
    - **Sengaja dibiarkan tidak terhubung** di navbar kiri sesuai arahan user (_Channel & Data/kondisi data tidak perlu dihubungkan dulu, disimpan sebagai cadangan_).

---

## 4. Alur End-to-End Utama (Untuk Activity Diagram)

### Flow 1: Login & Pemilihan Klien

1. Pengguna membuka `Login.html` → memasukkan kredensial → masuk ke `Dashboard.html`.
2. Sistem memeriksa peran pengguna:
    - **Superadmin**: tampil semua klien + grup menu Admin di sidebar.
    - **Strategist (Assigned)**: tampil klien yang ditugaskan saja + grup menu Admin tersembunyi.
    - **Strategist (Unassigned)**: tampil Empty State _"Anda belum mendapat penugasan klien. Hubungi superadmin..."_ + navbar klien tetap kosong.
3. Pengguna memilih klien via tombol **`Select Client`** di tabel atau **Client Dropdown** di sidebar.
4. Sistem menyimpan `activeClientId`, mengubah teks dropdown menjadi nama klien aktif, memunculkan menu kiri (`Home`, `Reports`, `Schedule`, `Insights`, `Setting Account`), dan membuka `ClientDetail.html`.

### Flow 2: Membuka & Menganalisis Laporan (`Reports` → `Report Details`)

1. Pengguna mengklik menu **`Reports`** di sidebar kiri → `Reports.html`.
2. Sistem menampilkan semua laporan klien aktif yang pernah dibuat, dikelompokkan per periode (default filter: `All Periods`).
3. Pengguna dapat menyaring berdasarkan kata kunci, `Report Period`, atau `Report Status`, atau membuat periode baru via tombol **`Generate Report`**.
4. Pengguna mengklik **`View Report`** pada salah satu kelompok periode → masuk ke `ReportOverview.html`.
5. Pengguna menelusuri 5 tab detail laporan:
    - `Overview` → ringkasan & edit laporan
    - `Account Performance` → cek metrik FB/IG + aktifkan toggle **`Compare Previous Period`** (kiri = periode lalu, kanan = periode saat ini) + baca **Kesimpulan**
    - `Content Performance` → cek Top 3 konten
    - `Recommendations` → cek/edit narasi rekomendasi AI
    - `Report Preview` → masuk ke `PdfPreview.html`.

### Flow 3: Menyimpan Versi & Mengunduh Laporan (`PdfPreview.html`)

1. Di `PdfPreview.html`, sistem memeriksa apakah sudah ada versi PDF tersimpan:
    - **Jika 0 Versions**: `Download PDF` dan `Download DOCX` nonaktif + tampil arahan klik **`Generate New Report`**.
    - **Jika sudah ada versi (`v1`, `v2`, ...)**: pengguna bisa langsung memilih versi dari dropdown untuk mengaktifkan `Download PDF` / `Download DOCX` tanpa _regenerate_.
2. Jika pengguna menekan **`Generate New Report`**:
    - **Jika data sama dengan versi saat ini (belum ada edit)**: sistem memblokir dengan **Duplicate Guard** agar tidak terjadi versi ganda yang identik.
    - **Jika ada perubahan atau belum ada versi**: sistem membuat versi baru (`v1` atau `v3`, dst.), memperbarui `Version History`, dan mengaktifkan tombol unduh.

### Flow 4: Kembali ke Halaman Awal dari Menu Admin (Superadmin)

1. Superadmin mengklik `Clients`, `Upload Activity`, atau `User` di grup **Admin** sidebar.
2. Sistem mengosongkan `activeClientId` dan menyembunyikan menu client-scoped di sidebar.
3. Saat Superadmin ingin kembali ke halaman utama memilih klien, Superadmin membuka dropdown **Client** di sidebar dan mengklik **`Clear Selection`** → sistem mengarahkan kembali ke `Dashboard.html`.

---

## 5. Daftar Titik Audit (Untuk Pengecekan Use Case & Activity Diagram)

Berikut poin-poin yang dapat langsung diuji saat Anda memetakan diagram:

1. **Isolasi Modul Data Health**: `screens/data-health/*` tidak memiliki jalur masuk dari navbar utama—pastikan tidak dimasukkan sebagai use case aktif kecuali sebagai fitur cadangan/opsional.
2. **Sinkronisasi Versi Baru antara `PdfPreview.html` dan `Reports.html`**: Dalam prototipe statis HTML, state versi baru di `PdfPreview.html` disimulasikan di memori halaman; pada implementasi backend nantinya, menekan `Generate New Report` di `PdfPreview.html` harus memperbarui daftar versi di `version-info-list` pada `Reports.html`.
3. **Pembuatan Periode Baru di `Reports.html`**: Modal `Generate Report` di `Reports.html` menambahkan kelompok periode baru; pada implementasi backend, opsi dropdown `Report Period` di filter atas perlu terisi dinamis dari daftar periode yang tersedia di database.
4. **Otorisasi Strategist pada Halaman Admin**: Jika Strategist mencoba mengakses `Clients.html` atau `Users.html` secara langsung via URL, sistem menampilkan `Access Denied` guard.

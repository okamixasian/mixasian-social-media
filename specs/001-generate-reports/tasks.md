---
description: 'Tugas implementasi laporan Facebook dan Instagram Mixasian'
---

# Tasks: Laporan Facebook dan Instagram Mixasian

**Fitur** `001-generate-reports` · [Spesifikasi](spec.md) · [Rencana](plan.md) · [Konstitusi](../../.specify/memory/constitution.md)

**Acuan** [Riset](research.md), [model data](data-model.md), [web](contracts/web.md),
[integrasi](contracts/integrations.md) dan [panduan validasi](quickstart.md).

Keempat cerita berprioritas P1. Urutan mengikuti perjalanan pengguna dari penugasan
hingga unduhan. Setiap tahap memiliki hasil yang dapat diuji dengan data terkontrol.
Semua kotak di bawah adalah pekerjaan mendatang.

## Format: `[ID] [P?] [Story] Description`

- ID tugas berurutan. Label `[P]` hanya berlaku dalam kelompok paralel yang disebut di bagian dependensi.
- Label `[US1]` sampai `[US4]` mengikat pekerjaan pada cerita di spesifikasi.
- U, FR dan SC mengacu pada skenario, kebutuhan fungsional dan kriteria sukses di [spec.md](spec.md).
- Tulis tes kontrak terlebih dahulu. Pastikan kegagalannya menunjukkan perilaku yang belum ada,
  lalu jalankan ulang setelah implementasi. Jangan tandai selesai sebelum hasilnya sesuai.

## Path Conventions

- Jalur kode relatif terhadap akar proyek. Tautan Markdown relatif terhadap dokumen ini.
  Awalan rute C dan V mengikuti [kontrak web](contracts/web.md).
- Gunakan generator Artisan dengan `--no-interaction`. Nama migrasi di bawah menetapkan
  urutan dan akhiran file. Gunakan cap waktu aktual keluaran Artisan ketika membuatnya.
- Tautan kolom mengarah ke definisi kanonis di `data-model.md`. Terapkan juga aturan umum
  kunci utama dan waktu pada pembukaan dokumen itu. Jangan gandakan skema domain lama.
- Ikuti [AGENTS.md](../../AGENTS.md). Sebelum perubahan mintalah persetujuan yang relevan.
  Eksekusi migrasi, perubahan data, pengujian dengan database dan pemasangan paket mengikuti
  izin masing-masing. Gunakan data sintetis atau tersensor di tes dan jangan mencatat rahasia.

## Phase 1: Setup (Shared Infrastructure)

**Tujuan** Pastikan lingkungan dapat membuat dan menampilkan PDF dengan akses terbatas, mengekspor DOCX serta memiliki jalur pengambilan data yang layak.

- [x] T001 Periksa versi paket, runner PHPUnit, ekstensi PHP, font, memori dan jalur eksekusi hosting terhadap `composer.json`, `package.json` dan `specs/001-generate-reports/research.md`. Catat profil pilot dan hasil awal CI pada catatan kerja tim.
- [ ] T002 Setelah persetujuan paket, tambahkan dompdf/dompdf untuk pembuatan PDF dengan akses terbatas dan phpoffice/phpword untuk DOCX ke `composer.json` dan `composer.lock`, serta pdfjs-dist untuk PDF viewer ke `package.json` dan `pnpm-lock.yaml`. Verifikasi build, dependensi produksi dan advisori sebelum lanjut.
- [ ] T003 [P] Uji kelayakan dengan dokumen sintetis panjang di `tests/Feature/Reports/PdfCompatibilityTest.php`. Periksa Unicode, logo lokal, jumlah halaman, penggunaan memori, durasi dan penolakan sumber gambar jarak jauh di lingkungan target. Uji juga kelayakan DOCX panjang, dukungan ZIP dan XML, serta keterbacaan teks dan tabel.
- [x] T004 [P] Cocokkan kemampuan sumber Meta dengan `docs/fitur-laporan/gpt/05-metrik-dan-validasi.xlsx` dan `specs/001-generate-reports/contracts/integrations.md`. Inventarisasi delapan pasangan metrik, izin, batas tanggal dan gap bukti dari hasil tersensor. Tanpa akses langsung. Simpan pembuktian pada akun pilot untuk T092.
- [x] T005 Definisikan feature flag, daftar REPORTS_CLIENT_IDS yang menolak konfigurasi kosong atau tidak sah, pilihan pemicu, anggaran waktu, model AI dan rahasia kosong di `.env.example` dan `config/services.php` sesuai kontrak integrasi. Fitur serta AI tetap mati secara bawaan. Pastikan variabel server tidak diekspor ke browser.
- [ ] T006 Definisikan disk reports di `config/filesystems.php` dan uji `tests/Feature/Reports/ReportStorageTest.php` untuk gagal tulis, objek tanpa akses anonim dan pemisahan dari direktori publikasi. Verifikasi persistensi setelah deploy pada profil terpilih.

**Checkpoint** Profil hosting, batas Meta dan tiga dependensi ekspor dan preview telah dinilai. Uji dasar tidak memakai data klien.

## Phase 2: Foundational (Blocking Prerequisites)

**Tujuan** Siapkan skema bersama, bukti tersimpan, audit dan isolasi pengujian untuk empat cerita.

- [x] T007 [P] Tulis tes skema dan relasi yang gagal dahulu di `tests/Feature/Reports/ReportSchemaTest.php` untuk referensi silang klien, duplikasi, FK gabungan, kompatibilitas akun lama dan penyimpanan bukti setelah penghapusan pengguna.
- [ ] T008 [P] Tulis tes penyensoran di `tests/Feature/Reports/ReportAuditTest.php` dengan token, draf dan cursor palsu. Pastikan aktivitas sah tercatat dan tidak ada isi sensitif dalam log atau konteks audit.
- [x] T009 Buat migrasi aditif `database/migrations/2026_12_28_100001_add_reporting_access_fields.php` dan sesuaikan casts di `app/Models/User.php` serta `app/Models/Client.php` tanpa membuka mass assignment peran. Acuan [`users.is_active`](data-model.md#entitas-lama), [`clients.report_timezone`](data-model.md#entitas-lama).
- [x] T010 Buat induk, indeks periode dan penomoran di `database/migrations/2026_12_28_100002_create_reports_table.php`. Acuan [`reports.client_id`](data-model.md#reports), [`reports.start_date`](data-model.md#reports), [`reports.end_date`](data-model.md#reports), [`reports.last_version_no`](data-model.md#reports), [`reports.latest_version_no`](data-model.md#reports).
- [ ] T011 Buat proses, indeks pekerjaan siap, identitas peminta awal, relasi asal dan pasangan kunci untuk referensi versi di `database/migrations/2026_12_28_100003_create_report_runs_table.php`. Acuan [`report_runs.report_id`](data-model.md#report_runs), [`report_runs.requested_by`](data-model.md#report_runs), [`report_runs.created_at`](data-model.md#report_runs), [`report_runs.base_version_no`](data-model.md#report_runs), [`report_runs.timezone`](data-model.md#report_runs), [`report_runs.client_name`](data-model.md#report_runs), [`report_runs.page_id`](data-model.md#report_runs), [`report_runs.instagram_id`](data-model.md#report_runs), [`report_runs.comparison_start`](data-model.md#report_runs), [`report_runs.comparison_end`](data-model.md#report_runs), [`report_runs.cutoff_at`](data-model.md#report_runs), [`report_runs.is_provisional`](data-model.md#report_runs), [`report_runs.started_at`](data-model.md#report_runs), [`report_runs.finished_at`](data-model.md#report_runs), [`report_runs.state`](data-model.md#report_runs), [`report_runs.stage`](data-model.md#report_runs), [`report_runs.available_at`](data-model.md#report_runs), [`report_runs.lease_id`](data-model.md#report_runs), [`report_runs.lease_until`](data-model.md#report_runs), [`report_runs.attempts`](data-model.md#report_runs), [`report_runs.error_code`](data-model.md#report_runs), [`report_runs.checkpoint`](data-model.md#report_runs), [`report_runs.evidence`](data-model.md#report_runs), [`report_runs.draft`](data-model.md#report_runs), [`report_runs.work_actor_id`](data-model.md#report_runs), [`report_runs.id`](data-model.md#report_runs).
- [x] T012 Buat penyimpanan publikasi dan indeks deduplikasi di `database/migrations/2026_12_28_100004_create_report_items_table.php`. Acuan [`report_items.run_id`](data-model.md#report_items), [`report_items.platform`](data-model.md#report_items), [`report_items.asset_id`](data-model.md#report_items), [`report_items.external_id`](data-model.md#report_items), [`report_items.published_at`](data-model.md#report_items), [`report_items.format`](data-model.md#report_items), [`report_items.permalink`](data-model.md#report_items), [`report_items.excerpt`](data-model.md#report_items), [`report_items.measured_at`](data-model.md#report_items), [`report_items.views`](data-model.md#report_items), [`report_items.scope`](data-model.md#report_items), [`report_items.organic_views`](data-model.md#report_items), [`report_items.eligibility_reason`](data-model.md#report_items), [`report_items.source_status`](data-model.md#report_items). Acuan [`report_items.paid_views`](data-model.md#report_items).
- [ ] T013 Buat skema versi dengan FK gabungan dan indeks render serta retensi di `database/migrations/2026_12_28_100005_create_report_versions_table.php`. Acuan [`report_versions.report_id`](data-model.md#report_versions), [`report_versions.run_id`](data-model.md#report_versions), [`report_versions.version_no`](data-model.md#report_versions), [`report_versions.parent_version_no`](data-model.md#report_versions), [`report_versions.created_by`](data-model.md#report_versions), [`report_versions.origin`](data-model.md#report_versions), [`report_versions.narrative`](data-model.md#report_versions), [`report_versions.model_name`](data-model.md#report_versions), [`report_versions.prompt_version`](data-model.md#report_versions), [`report_versions.layout_version`](data-model.md#report_versions), [`report_versions.expires_at`](data-model.md#report_versions), [`report_versions.pdf_state`](data-model.md#report_versions), [`report_versions.file_key`](data-model.md#report_versions), [`report_versions.page_count`](data-model.md#report_versions), [`report_versions.file_size`](data-model.md#report_versions), [`report_versions.render_id`](data-model.md#report_versions), [`report_versions.render_until`](data-model.md#report_versions), [`report_versions.error_code`](data-model.md#report_versions), [`report_versions.created_at`](data-model.md#report_versions). Kunci [`report_versions.template`](data-model.md#report_versions).
- [ ] T014 Buat audit, indeks unik kunci permintaan dan indeks pelacakan aktivitas di `database/migrations/2026_12_28_100006_create_report_events_table.php`. Atur penghapusan agar riwayat tidak hilang bersama pengguna. Acuan [`report_events.actor_id`](data-model.md#report_events), [`report_events.client_id`](data-model.md#report_events), [`report_events.report_id`](data-model.md#report_events), [`report_events.run_id`](data-model.md#report_events), [`report_events.version_id`](data-model.md#report_events), [`report_events.kind`](data-model.md#report_events), [`report_events.outcome`](data-model.md#report_events), [`report_events.occurred_at`](data-model.md#report_events), [`report_events.duration_ms`](data-model.md#report_events), [`report_events.context`](data-model.md#report_events), [`report_events.request_id`](data-model.md#report_events).
- [x] T015 [P] Implementasikan hubungan klien, proses dan versi terkini di `app/Models/Report.php`, termasuk pencarian berdasarkan periode. Siapkan factory di `database/factories/ReportFactory.php`.
- [ ] T016 [P] Implementasikan casts waktu, checkpoint terenkripsi, bukti dan relasi proses di `app/Models/ReportRun.php`. Tambahkan state factory untuk proses aktif, terhenti dan selesai di `database/factories/ReportRunFactory.php`.
- [x] T017 [P] Implementasikan format publikasi, waktu ukur dan pemisahan nol dari data hilang di `app/Models/ReportItem.php` dengan factory di `database/factories/ReportItemFactory.php`.
- [ ] T018 [P] Implementasikan asal revisi, pembacaan versi berlaku dan pemisahan isi tetap dari metadata render PDF di `app/Models/ReportVersion.php`. Tambahkan contoh siap, gagal dan kedaluwarsa di `database/factories/ReportVersionFactory.php`.
- [ ] T019 [P] Implementasikan pencatatan peristiwa berbasis daftar atribut aman di `app/Models/ReportEvent.php` dan `database/factories/ReportEventFactory.php`. Hindari pencatatan payload HTTP, prompt dan identitas eksternal.
- [x] T020 Siapkan alat bantu tes di `tests/Feature/Reports/ReportTestCase.php` untuk dua pengguna, tiga klien, jam terkontrol, disk palsu dan larangan HTTP tak terdaftar. Verifikasi skema serta audit dengan tes fase ini pada database uji yang disetujui.

**Checkpoint** Uji skema dan audit lulus. Data sintetis dapat membentuk dua klien berbeda tanpa panggilan keluar.

## Phase 3: User Story 1 - Menetapkan akses klien (Priority: P1)

**Tujuan** Admin menetapkan akun dan penugasan. Team hanya melihat klien yang ditugaskan.

**Uji mandiri** Masuk sebagai Admin, Team dan pengguna tanpa tugas. Bandingkan pencarian serta sidebar sebelum dan sesudah pencabutan. U01–U04 dapat diuji tanpa laporan baru. Uji akses file diulang setelah US4.

### Tests for User Story 1

- [ ] T021 [P] [US1] Uji U01–U02 dan U04 di `tests/Feature/Reports/ReportAccountTest.php` untuk PATCH /users/{user}, perubahan hak serentak, Admin terakhir, penugasan kosong, login, sesi aktif dan pencabutan akses.
- [x] T022 [P] [US1] Uji U01–U03 di `tests/Feature/Reports/ReportVisibilityTest.php` untuk GET /reports, filter, jumlah, sidebar dan partial request. Coba klien di luar hak akses pengguna saat pengecualian lokal aktif dan cache avatar kosong. Uji modul mati, daftar pilot kosong, salah format, satu klien diizinkan dan pencabutan di tengah sesi untuk kedua peran.
- [x] T023 [P] [US1] Uji FR-002 dan FR-003 di `tests/Feature/Reports/ReportClientSettingsTest.php` untuk penetapan zona laporan, status klien, koneksi satu pasangan dan penolakan Team. Pastikan perubahan zona laporan tidak menggeser jadwal. Uji kedua jalur penonaktifan serta kegagalan pembatalan jadwal saat mengganti Page atau memutus koneksi.

### Implementation for User Story 1

- [x] T024 [US1] Terapkan FR-001 dan FR-017 di `app/Policies/ReportPolicy.php` serta lingkup daftar di `app/Services/VisibleClients.php`. Wajibkan modul aktif dan klien dalam daftar pilot untuk kedua peran. Periksa Admin sebenarnya atau penugasan terbaru, status pengguna dan kepemilikan berjenjang. Acuan [`users.role`](data-model.md#entitas-lama), [`clients.is_active`](data-model.md#entitas-lama), [`client_user.user_id`](data-model.md#entitas-lama), [`client_user.client_id`](data-model.md#entitas-lama).
- [ ] T025 [US1] Periksa status saat autentikasi di `app/Providers/FortifyServiceProvider.php` dan setiap permintaan di `app/Http/Middleware/EnsureActiveUser.php` yang didaftarkan di `bootstrap/app.php`. Akhiri sesi yang dicabut, termasuk akses melalui ingatan login.
- [ ] T026 [US1] Validasi daftar atribut yang boleh diubah di `app/Http/Requests/UpdateWorkspaceUserRequest.php`. Tambahkan users.update di `routes/web.php` dan transaksi akun di `app/Http/Controllers/UserController.php`. Lindungi Admin terakhir, catat dampak penugasan dan pertahankan PUT penugasan yang sudah ada.
- [x] T027 [US1] Perluas `app/Http/Requests/SaveClientRequest.php`, `app/Http/Controllers/ClientController.php` dan `app/Http/Controllers/ClientMetaController.php` untuk zona laporan dan konfirmasi pasangan saat membuat atau mengubah klien. Pakai Connect Meta yang ada tanpa menarik metrik. Pertahankan transaksi FacebookSchedule dan jalur status di `app/Http/Controllers/ClientWorkspaceController.php`.
- [x] T028 [US1] Batasi data bersama di `app/Http/Middleware/HandleInertiaRequests.php` khusus halaman laporan. Gunakan daftar berizin, lewati pengambilan avatar jaringan dan cegah bocornya jumlah klien lewat kunjungan parsial.
- [x] T029 [US1] Buat GET /reports di `routes/web.php` dan `app/Http/Controllers/ReportController.php` dengan feature flag, daftar klien, pencarian, filter periode dan riwayat awal dengan pagination. Gunakan data tersimpan dan respons privat.
- [ ] T030 [P] [US1] Tambahkan kontrol status, peran dan preview selisih penugasan sebelum konfirmasi pada `resources/js/pages/users/index.tsx` serta tipe di `resources/js/types/auth.ts`. Tampilkan kesalahan per kolom.
- [x] T031 [P] [US1] Lengkapi pengaturan zona, status dan petunjuk penyambungan kembali di `resources/js/pages/clients/connect-meta.tsx` dan `resources/js/components/client-meta-management.tsx` bagi Admin yang berhak.
- [x] T032 [P] [US1] Tambahkan menu dan halaman daftar di `resources/js/components/app-sidebar.tsx` dan `resources/js/pages/reports/index.tsx`. Gunakan Wayfinder dan kontrol lokal. Bedakan memuat, kosong U02, gagal dan siap tanpa menampilkan data lintas klien.
- [x] T033 [US1] Jalankan tes akses fase ini dan regresi `tests/Feature/TeamAssignmentTest.php`, `tests/Feature/DevelopmentWorkspaceAccessTest.php` serta `tests/Feature/ClientManagementTest.php`. Demonstrasikan pergantian tugas dan penonaktifan tanpa pengambilan data laporan.

**Checkpoint** Daftar dan kontrol akun lulus uji isolasi.

## Phase 4: User Story 2 - Membuat laporan untuk periode pilihan (Priority: P1)

**Tujuan** Pengguna menentukan periode dan memulai satu proses yang dapat dilanjutkan tanpa mengganggu penerbitan.

**Uji mandiri** Gunakan dua akun Meta palsu. Pastikan klik serentak membuat satu proses, pemulihan melanjutkan cursor, periode sementara memiliki waktu potong dan perubahan halaman tidak mengambil data. Uji sampai bukti masukan perhitungan tersedia tanpa AI atau PDF.

### Tests for User Story 2

- [x] T034 [P] [US2] Uji U05–U07 di `tests/Unit/Reports/ReportPeriodTest.php` untuk tanggal kosong, urutan terbalik, zona, pergantian tahun, kabisat, satu hari, periode berjalan dan dua aturan pembanding.
- [x] T035 [P] [US2] Uji U03–U10, U24–U25 di `tests/Feature/Reports/GenerateReportTest.php` untuk GET/POST C, GET C/runs/{run}, respons formulir, pergantian konteks, pengguna nonaktif, klik ganda, permintaan ulang dan status tanpa jaringan. Kirim ulang kunci kedua setelah proses selesai dan saat proses lain aktif. Uji konflik pelaku atau rentang dan akses yang telah dicabut. Uji FR-020 dan U27 untuk pencarian, empat status, pengelompokan per periode dan pencabutan hak.
- [ ] T036 [P] [US2] Uji kontrak Meta di `tests/Feature/Reports/MetaReportReaderTest.php` dengan dua akun palsu, pasangan salah, izin hilang, cursor berulang, halaman gagal, pembatasan, interval berlubang serta daftar lengkap kosong. Uji publikasi langsung dan lewat alat lain tanpa data lokal, ID berulang lintas halaman, batas kedua rentang, jadwal belum terbit dan status lokal tertinggal.
- [ ] T037 [P] [US2] Uji pemroses di `tests/Feature/Reports/ReportTickTest.php` untuk CLI, POST /_cron/reports, token salah, kondisi idle, pemicu mati, pemulihan klaim, hasil terlambat dan isolasi jadwal penerbitan. Uji penonaktifan klien dan pergantian salah satu akun saat menunggu respons. Pastikan tidak ada rekonsiliasi publikasi.
- [x] T038 [P] [US2] Uji dua koneksi di `tests/Feature/Reports/ReportConcurrencyTest.php` untuk U08 dan U24. Sinkronkan dua permintaan pada klien dan rentang sama, cek satu run dan dua klien independen. Tandai kebutuhan lingkungan persisten terisolasi. Pastikan dua kunci berbeda tercatat untuk satu run. Ulangi pula kunci sama secara bersamaan tanpa efek ganda.

### Implementation for User Story 2

- [x] T039 [US2] Implementasikan FR-006 dan FR-011 di `app/Services/Reports/ReportPeriod.php`. Hitung kedua rentang kalender lokal, batas eksklusif UTC, waktu potong dan penanda sementara dari jam server.
- [x] T040 [US2] Buat `app/Http/Requests/GenerateReportRequest.php` untuk identitas permintaan, klien aktif, zona terkonfirmasi, hak akses dan tanggal. Tolak masukan tidak valid sebelum I/O eksternal dan hitung ulang pembanding di server.
- [x] T041 [US2] Terapkan FR-004 dan FR-014 di `app/Services/Reports/StartReport.php`. Kunci induk, cari kunci di audit sebelum mencari run aktif, lalu catat setiap permintaan yang bergabung secara atomik. Pulihkan konflik unik sesuai model data. Kunci pasangan dan periode serta periksa kesehatan dan kuota sebelum membuat run baru.
- [ ] T042 [US2] Buat `app/Services/Reports/MetaReportReader.php` memakai authenticatedRequest dari `app/Services/MetaGraph.php`. Verifikasi A01, M02, M01, M04, token yang sesuai dan izin baca terpisah dari izin publikasi. Hentikan bila pasangan berubah. Gunakan koneksi dari `app/Models/ClientMetaConnection.php`. Acuan [`client_meta_connections.client_id`](data-model.md#entitas-lama), [`client_meta_connections.access_token`](data-model.md#entitas-lama), [`client_meta_connections.instagram_user_access_token`](data-model.md#entitas-lama).
- [ ] T043 [US2] Lengkapi pembacaan dua platform dan kedua rentang di `app/Services/Reports/MetaReportReader.php` mengikuti `specs/001-generate-reports/contracts/integrations.md`. Bangun ulang cursor aman, pecah interval, pisahkan Story, upsert publikasi dan simpan alasan serta waktu per sumber. Baca semua kanal unggah tanpa filter ID lokal. Gunakan waktu terbit aktual dari Meta dan cuplikan caption tanpa kolom title. Terapkan kontrak Ads opsional FR-022 tanpa menghambat sumber wajib.
- [ ] T044 [US2] Implementasikan klaim, urutan adil, pemeriksaan ulang hak dan penyimpanan checkpoint transaksional di `app/Services/Reports/AdvanceReport.php`. Jalankan jaringan di luar transaksi. Terapkan jeda dan batas percobaan, tolak hasil dari klaim yang sudah tidak berlaku, akhiri kegagalan utama dan uji keluaran tahap collecting untuk US3. Catat pelaku, waktu, alasan aman dan durasi tiap tahap di `app/Models/ReportEvent.php`. Periksa kembali daftar pilot sebelum panggilan dan sebelum menyimpan hasil. Saat klien dikeluarkan, batalkan pekerjaan tanpa membuang versi sah. Periksa juga status klien dan kedua ID akun sebelum panggilan dan sebelum menyimpan respons. Batalkan pengambilan jika konteks berubah.
- [x] T045 [P] [US2] Sediakan perintah reports:tick dengan anggaran waktu di `app/Console/Commands/TickReports.php`. Pilih mode scheduler di `routes/console.php`, perbarui tanda kesehatan saat idle dan hindari penundaan tugas publikasi.
- [ ] T046 [P] [US2] Buat jalur pemicu privat di `app/Http/Controllers/ReportCronController.php` dan `routes/web.php` untuk mode HTTP. Periksa rahasia khusus, batas frekuensi, kunci terpisah dan respons ringkas. Jangan menerima identitas klien atau perintah pemanggil.
- [x] T047 [US2] Daftarkan clients.reports.index, store dan runs.show di `routes/web.php`. Implementasikan pemilihan serta pembanding di `app/Http/Controllers/ReportController.php` dan pengajuan serta status di `app/Http/Controllers/ReportRunController.php`. Terapkan 303, 404 generik dan pemulihan status lokal. Kelompokkan periode sebelum pagination. Terapkan q, period dan status sesuai FR-020.
- [x] T048 [US2] Buat tipe halaman dan kondisi sumber di `resources/js/types/report.ts`, lalu hubungkan pilihan klien ke `resources/js/pages/reports/index.tsx`. Kosongkan pilihan lama ketika berganti klien. Hubungkan Reports dengan `resources/js/components/nav-client-accounts.tsx` pada klien aktif dan modal Generate Report. Bersihkan filter saat klien berubah.
- [x] T049 [P] [US2] Implementasikan pilihan periode, zona, pembanding dan alasan tombol tidak aktif di `resources/js/components/report-period-picker.tsx`. Gunakan pembaruan parsial tanpa memanggil Meta. Jelaskan cakupan semua kanal dan izinkan daftar konten lokal kosong.
- [ ] T050 [P] [US2] Implementasikan tampilan Kondisi Data di `resources/js/components/report-source-status.tsx` dengan progres per tahap, jam pengambilan, keterbatasan dan tindakan pemulihan tanpa token.
- [x] T051 [US2] Rangkai `resources/js/pages/reports/show.tsx` untuk Generate, Generate ulang dan status dengan polling parsial. Abaikan respons dari konteks lama, hentikan polling saat selesai dan buka proses yang sama setelah navigasi kembali. Gunakan kembali UUID saat mengirim ulang tindakan sama dan buat UUID baru pada Generate ulang eksplisit.
- [x] T052 [US2] Jalankan tes US2 dan `tests/Feature/ClientMetaConnectionTest.php`, `tests/Feature/CronEndpointTest.php` serta `tests/Feature/ClientInsightsTest.php`. Buktikan nol permintaan saat navigasi dan pemulihan halaman tanpa duplikasi. Jangan aktifkan pemicu produksi pada tahap ini. Sertakan `tests/Feature/RefreshPublicationStatusTest.php` dan `tests/Feature/RemoveContentTitlesTest.php`.

**Checkpoint** Sumber siap dianalisis atau pengguna mendapat penyebab kegagalan yang aman.

## Phase 5: User Story 3 - Memeriksa angka dan saran (Priority: P1)

**Tujuan** Pengguna memeriksa empat metrik tiap platform, peringkat organik, dua ringkasan dan tiga saran berbukti.

**Uji mandiri** Mulai dari run berisi fakta uji. Bandingkan hasil hitung dengan U11–U15. Simulasikan U16 dan pastikan kedua peran dapat memperbaiki draf hingga menghasilkan versi valid tanpa layanan AI langsung atau PDF renderer.

### Tests for User Story 3

- [x] T053 [P] [US3] Uji U11–U14 di `tests/Unit/Reports/ReportMetricsTest.php` untuk nol, N/A, sampel 2/3, pengikut, periode sementara, album, seri, 0–4 kandidat, dimensi iklan dan waktu ukur yang tidak sebanding. Uji +30 menit dan +30 menit 1 detik, waktu hilang, tautan tiruan, akses tidak diketahui dan campuran periode ukur. Siapkan tes pemetaan lokal delapan kombinasi di `tests/Feature/Reports/ReportMetricEvidenceTest.php` sebelum implementasi. Uji dua ID berbeda dengan waktu terbit dan tayangan sama serta satu ID berulang. Pastikan urutan menurut ID teks. Uji FR-022 dan U29 termasuk izin Ads hilang, duplikasi, seri dan Total.
- [ ] T054 [P] [US3] Uji U16 di `tests/Unit/Reports/ReportNarrativeTest.php` untuk tiga saran sah, duplikasi, perintah dalam caption, angka bebas, fakta asing, pemenang fiktif, target tindakan dan tren yang dilarang.
- [ ] T055 [P] [US3] Uji kontrak AI di `tests/Feature/Reports/ReportAiTest.php` dengan HTTP palsu untuk pembatasan data, keberhasilan, timeout, penolakan, model tidak aktif, keluaran salah dan percobaan ulang tanpa penagihan otomatis.
- [ ] T056 [P] [US3] Uji POST retry-ai, cancel dan penyimpanan teks manual awal di `tests/Feature/Reports/ReportDraftTest.php`. Coba kedua peran, proses klien lain, klik ganda dan hasil AI setelah pembatalan. Verifikasi U10 dan U16 sebelum membuat versi. Simulasikan pembatalan dan percobaan ulang bersamaan. Tepat satu transisi dari awaiting_text boleh berhasil. Uji FR-024 dan U31 untuk draf AI valid tanpa versi otomatis, penyimpanan identik dan konflik serentak.

### Implementation for User Story 3

- [x] T057 [US3] Implementasikan FR-005, FR-006 dan FR-013 di `app/Services/Reports/ReportMetrics.php`. Pisahkan metrik akun per platform dan rentang, hitung pertumbuhan serta perubahan, bedakan batasan sah dari kegagalan utama, dan simpan snapshot fakta dengan sumbernya.
- [x] T058 [US3] Lengkapi FR-007 dan FR-008 di `app/Services/Reports/ReportMetrics.php` untuk pengelompokan format, sampel, rata-rata, Story dan Top 3 Organik. Ikuti urutan pemecah seri serta alasan kandidat dikeluarkan dalam kontrak integrasi. Terapkan jendela waktu inklusif serta pemeriksaan permalink dan keterbacaan sesuai kontrak. Pisahkan Top 3 Ads berdasarkan paid_views sesuai FR-022 dan U29.
- [ ] T059 [US3] Buat pemeriksa `app/Services/Reports/ReportNarrative.php` untuk FR-009. Terapkan kontrak yang sama untuk teks AI dan manual, periksa bukti per akun, susun angka dari referensi dan pisahkan target usulan dari hasil aktual.
- [ ] T060 [US3] Implementasikan penyimpanan awal dan revisi atomik di `app/Services/Reports/SaveReportVersion.php`. Kunci induk, periksa nomor asal serta kepemilikan run, gunakan ulang bukti, jadwalkan render PDF melalui status versi dan rekam pelaku. Tolak hasil yang sudah usang. Hitung usia setiap versi sejak dibuat dan pertahankan versi induk selama masih berlaku. Terapkan FR-024, bandingkan isi dan template dalam transaksi sebelum menaikkan nomor.
- [ ] T061 [US3] Buat `app/Services/Reports/ReportAi.php` dengan HTTP client Laravel dan keluaran terstruktur sesuai `specs/001-generate-reports/contracts/integrations.md`. Kirim hanya fakta tersensor, catat model, pemakaian dan durasi. Jangan kirim data nyata saat pengujian.
- [ ] T062 [US3] Hubungkan penghitungan, validasi kelayakan, AI dan penyimpanan draf ke `app/Services/Reports/AdvanceReport.php`. Lindungi versi lama. Alihkan kegagalan AI atau status tagihan tak pasti ke awaiting_text serta izinkan jalur manual tanpa Meta. Simpan hasil valid sebagai draft_ready tanpa membuat PDF.
- [ ] T063 [US3] Tambahkan validasi `app/Http/Requests/SaveReportVersionRequest.php`, rute retry-ai, cancel dan versions.store di `routes/web.php` serta tindakan di `app/Http/Controllers/ReportRunController.php` dan `app/Http/Controllers/ReportVersionController.php`. Periksa status, throttle, izin dan konflik sebelum mutasi. Izinkan pembatalan manual dari awaiting_text atau draft_ready dengan pembaruan status bersyarat. Tolak tindakan lain yang berjalan bersamaan atau hasil AI yang sudah tidak berlaku. Validasi daftar bagian FR-023 dan status asal FR-024.
- [x] T064 [US3] Tambahkan bentuk fakta dan narasi ke `resources/js/types/report.ts` berdasarkan kedua kontrak. Bedakan kode alasan, angka terukur, peringkat, bukti sumber dan target rekomendasi.
- [x] T065 [P] [US3] Buat tabel aksesibel dan peringkat di `resources/js/components/report-evidence.tsx` dengan format angka Indonesia, sampel, alasan N/A, label cakupan, waktu ukur dan tautan tervalidasi. Sediakan Compare Previous Period dan dua kategori peringkat sesuai U28–U29.
- [ ] T066 [P] [US3] Buat editor bersama di `resources/js/components/report-narrative-editor.tsx` untuk dua ringkasan, pilihan bukti dan tiga saran. Tampilkan kesalahan per bidang, peringatan perubahan, Batal dan Simpan. Kunci seluruh data sumber.
- [ ] T067 [US3] Hubungkan hasil, editor manual dan tindakan pemulihan ke `resources/js/pages/reports/show.tsx`. Sediakan hasil versi awal di `resources/js/pages/reports/preview.tsx` melalui GET V pada `app/Http/Controllers/ReportVersionController.php` dan `routes/web.php`. Tampilkan versi pending dengan snapshot data tanpa unduhan. Bedakan Batal mengedit dari pembatalan seluruh draf yang memerlukan konfirmasi. Bangun lima tab FR-021 di `resources/js/components/report-tabs.tsx`. Tampilkan Kondisi Data di Overview, status tanpa versi dan Generate New Report.
- [x] T068 [US3] Jalankan ulang uji pemetaan delapan kombinasi U15 dan FR-016 dengan contoh tersensor di `tests/Feature/Reports/ReportMetricEvidenceTest.php`. Periksa kelengkapan bukti dan status selisih tanpa jaringan. Jalankan tes US3. Lanjutkan US4 tanpa menunggu akun pilot.

**Checkpoint** Pengguna dapat menelusuri bukti dan menyimpan narasi valid.

## Phase 6: User Story 4 - Meninjau, mengedit dan mengunduh (Priority: P1)

**Tujuan** Pengguna meninjau halaman, memperbaiki narasi, mengunduh versi pilihan dan menelusuri riwayat.

**Uji mandiri** Gunakan versi sintetis valid, dua tab, dua pengguna dan dua periode. Uji U17–U23 serta U26 tanpa koneksi Meta atau AI. PDF harus identik dengan preview, DOCX harus memuat isi yang sama dan dapat diedit dan pengguna yang kehilangan akses tidak dapat mengunduh.

### Tests for User Story 4

- [ ] T069 [P] [US4] Uji U18–U21 dan U24 di `tests/Feature/Reports/ReportRevisionTest.php` untuk GET V dan POST versions.store, Batal, perubahan angka, konflik dua tab, Generate aktif, revisi lintas klien dan bukti yang tetap sama. Uji pula GET V untuk versi lama dan kepemilikan yang salah. Uji FR-023 dan U30 untuk ID asing, bagian wajib, urutan, visibilitas dan versi yang sudah dikunci.
- [x] T070 [P] [US4] Uji U17–U23 di `tests/Feature/Reports/ReportPreviewTest.php` untuk POST preview, GET inline, POST complete dan download. Tolak halaman hilang, nomor palsu, sesi lain, akses dicabut dan konfirmasi yang sudah tidak berlaku. Bandingkan byte file yang sama. Uji konfirmasi sebelum membuka inline, render yang berganti, nomor ganda dan kedaluwarsa sesi. Ulangi kontrol akses untuk pdf dan docx. Uji format kosong atau salah, MIME, nama lampiran, serta pencabutan dan revisi saat membuat DOCX. Uji FR-025 dan U32 dengan membuka kembali v1, mengunduh kedua format serta menolak konfirmasi silang.
- [ ] T071 [P] [US4] Uji U22–U23 di `tests/Feature/Reports/ReportPdfTest.php` untuk dua rentang, versi sementara, urutan halaman, teks panjang, tautan khusus, gagal tulis, render macet dan POST retry-pdf tanpa Meta atau AI. Tambahkan `tests/Feature/Reports/ReportDocxTest.php` untuk U18 dan U21–U23. Periksa struktur, teks, tabel, tautan, label sementara, kesamaan isi, kegagalan ekspor terisolasi, percobaan ulang dan pembersihan.
- [x] T072 [P] [US4] Uji FR-015 dan U24–U26 di `tests/Feature/Reports/ReportHistoryTest.php` untuk filter, pagination, percobaan gagal, waktu, editor, format unduhan, akses versi lama, hasil unduhan dan ketiadaan status kirim.

### Implementation for User Story 4

- [ ] T073 [US4] Buat penyusun isi versi `app/Services/Reports/ReportDocument.php` untuk Blade, DOCX dan tabel React. Ambil identitas, bukti, teks, waktu ukur dan urutan bagian dari satu versi tanpa membaca koneksi terkini atau memanggil penyedia. Terapkan template yang tersimpan per versi FR-023 untuk kedua format.
- [ ] T074 [US4] Implementasikan FR-010 dalam `resources/views/reports/pdf.blade.php` menggunakan merek resmi lokal, tabel cetak, nomor halaman dan label sementara di setiap halaman. Escape teks, sediakan deskripsi pengganti gambar dan tautan aman.
- [ ] T075 [US4] Implementasikan `app/Services/Reports/ReportPdf.php` dengan Dompdf terisolasi, font lokal, batas direktori aset dan pemuatan jarak jauh nonaktif. Tulis objek baru per render, validasi ukuran serta jumlah halaman, terbitkan hanya referensi sukses. Implementasikan `app/Services/Reports/ReportDocx.php` terpisah dengan PHPWord dan ReportDocument sesuai kontrak integrasi. Buat DOCX privat sesuai permintaan, periksa kelengkapan dan bersihkan file sementara.
- [ ] T076 [US4] Hubungkan antrean render PDF ke `app/Services/Reports/AdvanceReport.php`. Klaim versi pending dan tangani render gagal atau terlambat tanpa menimpa objek sah. Tambahkan retry-pdf di `app/Http/Controllers/ReportVersionController.php` dan `routes/web.php` untuk FR-019.
- [ ] T077 [US4] Lengkapi GET V dan penyimpanan revisi FR-018 di `app/Http/Controllers/ReportVersionController.php`. Batasi versi lama ke mode baca dan unduh, verifikasi bukti ulang, kembalikan konflik tanpa menimpa pekerjaan dan arahkan ke versi terbaru setelah berhasil.
- [x] T078 [US4] Terapkan bukti sesi di `app/Services/Reports/ReportPreview.php`. Ikat pengguna, sesi, versi, render dan kelengkapan halaman sesuai FR-012. Tolak tanda konfirmasi yang sudah tidak berlaku dan pastikan bukti tidak berpindah antarversi. Catat pembukaan inline dan cocokkan himpunan halaman dengan jumlah yang ditentukan server untuk unduhan resmi. Ikat konfirmasi pada nomor versi terbaru saat pembukaan sesuai FR-025.
- [x] T079 [US4] Implementasikan empat rute preview, inline, complete dan download di `routes/web.php` serta `app/Http/Controllers/ReportFileController.php`. Periksa ulang hak dan masa simpan, gunakan header privat, nama file aman, respons konflik serta audit penyajian per format. Validasi format, layani PDF tersimpan atau buat DOCX, periksa kembali izin, sesi dan versi sebelum mengirim lampiran. Tangani ekspor gagal tanpa mengirim file parsial.
- [x] T080 [US4] Lengkapi riwayat di `app/Http/Controllers/ReportController.php` dan `resources/js/pages/reports/index.tsx` dengan filter berizin, format dan hasil unduhan, versi dan percobaan gagal. Pisahkan hasil lama dari status proses baru.
- [ ] T081 [P] [US4] Buat PDF viewer `resources/js/components/report-pdf-viewer.tsx` dengan pdfjs-dist dan worker lokal. Hitung halaman yang berhasil ditampilkan, lepaskan canvas yang tidak terlihat, tampilkan text layer, tautan dan navigasi keyboard. Bersihkan data saat ditolak.
- [x] T082 [P] [US4] Buat kontrol sesi di `resources/js/hooks/use-report-preview.ts` untuk permintaan CSRF, inisiasi, konfirmasi seluruh halaman dan unduhan biner dengan pilihan pdf atau docx. Batalkan permintaan lama dan tangani sesi berakhir, konflik dan akses dicabut.
- [ ] T083 [US4] Integrasikan preview, tabel, revisi, Batal, percobaan ulang render PDF dan unduhan di `resources/js/pages/reports/preview.tsx`. Sediakan Unduh PDF dan Unduh DOCX setelah preview lengkap. Matikan keduanya selama edit. Tampilkan kegagalan DOCX dan coba ulang terpisah. Setelah simpan wajibkan tinjauan baru. Kosongkan tampilan lama saat kembali dari riwayat browser. Tambahkan editor `resources/js/components/report-template-editor.tsx` sesuai FR-023 dengan seret, tombol, Reset, Batal dan Apply. Hubungkan panel metadata dan Report Version History untuk U32.
- [ ] T084 [US4] Jalankan tes US4 dan skenario dua pengguna pada `specs/001-generate-reports/quickstart.md` untuk SC-03 dan SC-05. Bandingkan seluruh halaman PDF dan isi DOCX. Pastikan DOCX bisa diedit. Uji unduh ulang tanpa layanan eksternal dan buktikan aplikasi hanya mencatat unduhan.

**Checkpoint** Unduhan resmi berasal dari versi pilihan yang sudah ditinjau.

## Phase 7: Polish & Cross-Cutting Concerns

**Tujuan** Buktikan retensi, stabilitas operasional, aksesibilitas dan kesiapan rilis terbatas.

- [ ] T085 [P] Tulis tes waktu simulasi di `tests/Feature/Reports/ReportRetentionTest.php` untuk usia 12 bulan, tanggal kabisat, penghapusan dini, dua versi berbagi bukti, objek gagal dihapus, klien dihapus dan akses sesudah batas waktu. Uji batas usia draf gagal, dibatalkan dan menunggu teks, polling tanpa perpanjangan, serta permintaan dengan proses terhapus tetapi kunci audit masih ada.
- [ ] T086 [P] Uji jalur lengkap U01–U26 di `tests/Feature/Reports/ReportJourneyTest.php` dengan respons tersensor. Periksa jumlah panggilan lintas tahap untuk kedua format, data antar-klien, pembatasan dan tidak adanya data sensitif di log. Uji kegagalan pembatalan jadwal dan rollback setelah pembatalan. Pastikan bukti dan file tetap utuh.
- [ ] T087 Terapkan pembersihan idempoten di `app/Services/Reports/PurgeReports.php` dan `app/Console/Commands/PurgeReports.php`. Cabut akses tepat saat jatuh tempo, hapus objek sebelum metadata, pertahankan bukti yang dirujuk dan bersihkan objek yatim termasuk DOCX sementara yang ditinggalkan proses mati. Terapkan batas draf dan audit sesuai [retensi](data-model.md#retensi-dan-penghapusan), termasuk pemutusan referensi saat objek dihapus lebih awal.
- [ ] T088 Hubungkan laporan dengan `app/Http/Controllers/ClientController.php`, `routes/console.php` dan `app/Http/Controllers/ReportCronController.php` untuk penghapusan klien dan pembersihan harian kedua profil. Pertahankan pembersihan ketika modul dinonaktifkan. Jangan menghapus laporan saat hanya memutus Meta. Ambil kunci objek sebelum klien dihapus, hapus file hanya setelah commit dan uji ulang `tests/Feature/FacebookScheduleTest.php`.
- [ ] T089 Hubungkan profil pemicu terpilih sesuai `specs/001-generate-reports/contracts/integrations.md`. Untuk scheduler verifikasi `routes/console.php`. Untuk hosting HTTP, buat `scripts/report-cron-runner.mjs` dan `.github/workflows/cron-reports.yml` hanya bila diperlukan mengikuti pola runner yang ada. Pastikan satu pemicu aktif, tanda kesehatan, log aman dan alarm keterlambatan tanpa menghambat publikasi. Uji aktivasi satu klien, penarikan akses dan pembersihan saat modul mati.
- [ ] T090 Selaraskan tujuan pemrosesan, kebijakan privasi provider, penyimpanan PDF dan ekspor DOCX sementara dan prosedur penghapusan pada `resources/js/pages/legal/privacy-policy.tsx` serta `resources/js/pages/legal/data-deletion.tsx` dengan persetujuan pemilik sebelum akun eksternal diaktifkan.
- [ ] T091 Ukur SC-01, SC-06 dan SC-07 sesuai `specs/001-generate-reports/quickstart.md`. Catat dua pengguna, sepuluh klien, dua puluh pembukaan, waktu halaman pertama dan seluruh halaman, bukti keyboard serta biaya aktual AI. Perbaiki hambatan yang terukur. Jalankan U27–U32 dan SC-08 dengan kedua tema dan keyboard.
- [ ] T092 Validasi langsung U15, FR-016 dan SC-02 pada pilot internal berizin. Lengkapi delapan catatan atau alasan keterbatasan yang teramati di `docs/fitur-laporan/gpt/05-metrik-dan-validasi.xlsx`. Tahan rilis eksternal jika bukti belum ada. Verifikasi SC-03–SC-05, konkurensi, pemadaman dan regresi penerbitan sesuai `specs/001-generate-reports/quickstart.md`.
- [ ] T093 Verifikasi `composer.json` dan `package.json` dengan Pint untuk PHP yang diubah, tes terdampak, `rtk composer ci:check` dan `rtk composer ci:check-local` di lingkungan uji yang diizinkan. Periksa diff, batas 500 baris, persetujuan produksi dan seluruh kriteria rilis sebelum membuka akses klien eksternal.

**Checkpoint** Seluruh syarat SC-01 sampai SC-08 terbukti, penghapusan tidak merusak versi lain dan penerbitan lama tetap berfungsi. Catat kegagalan atau uji tertunda sebagai penghalang rilis terkait.

## Dependencies & Execution Order

T068 hanya memerlukan data lokal. Bukti Meta langsung pada T092 menjadi syarat rilis
eksternal. Aktifkan pilot Mixasian terbatas setelah pemeriksaan dasar dan izin yang
diperlukan, sebelum mengukur hasil langsung. Jika izin tertunda, lanjutkan tes lokal
serta CI T093 dan tunda keputusan rilis.

### Phase Dependencies

```mermaid
flowchart LR
  A["Setup T001–T006"] --> B["Fondasi T007–T020"]
  B --> C["US1 Akses T021–T033"]
  C --> D["US2 Generate T034–T052"]
  D --> E["US3 Bukti T053–T068"]
  E --> F["US4 PDF dan DOCX T069–T084"]
  F --> G["Validasi T085–T093"]
```

### User Story Dependencies

| Cerita | Prasyarat integrasi                           | Hasil yang dipakai tahap berikutnya                         |
| ------ | --------------------------------------------- | ----------------------------------------------------------- |
| US1    | Fondasi dan akun uji                          | Akses pengguna, klien, zona dan koneksi yang telah disaring |
| US2    | US1 untuk otorisasi dan konfigurasi klien     | Run, kondisi sumber dan publikasi unik untuk dihitung       |
| US3    | US2 untuk data uji terstruktur                | Snapshot bukti dan satu versi siap dibuat menjadi PDF       |
| US4    | US3 untuk narasi yang sudah lolos pemeriksaan | File privat, hak unduh, revisi serta audit untuk uji rilis  |

### Within Each User Story

1. Mulai dengan kontrak positif dan negatif, lanjutkan ke model atau layanan, rute, lalu UI.
2. Gunakan data uji dari T020 untuk menjalankan setiap cerita secara terpisah.
   Jangan memakai penundaan persetujuan Meta untuk menghalangi pengujian lokal.
3. Perlakukan akses file, retensi dan pencabutan sebagai bagian dari penerimaan akhir.
   Jangan aktifkan modul secara publik ketika hanya sebagian cerita selesai.

### Parallel Opportunities

Kerjakan berurutan kecuali pemeriksaan lokal T093 yang disebut di atas dan kelompok berikut. Selesaikan semua anggota kelompok sebelum
melanjutkan ke tugas berikutnya. Paralel berlaku untuk penulisan file yang berbeda.
Jalankan tes yang memakai database atau sesi yang sama secara bergantian.

| Fase    | Kelompok independen setelah prasyarat selesai                          |
| ------- | ---------------------------------------------------------------------- |
| Setup   | T003–T004 setelah T002                                                 |
| Fondasi | T007–T008 setelah T006, lalu T015–T019 setelah T014                    |
| US1     | T021–T023 setelah T020, lalu T030–T032 setelah T029                    |
| US2     | T034–T038 setelah T033, T045–T046 setelah T044, T049–T050 setelah T048 |
| US3     | T053–T056 setelah T052, lalu T065–T066 setelah T064                    |
| US4     | T069–T072 setelah T068, lalu T081–T082 setelah T080                    |
| Rilis   | T085–T086 setelah T084                                                 |

## Parallel Example: User Story 1

Setelah T029, satu developer menangani formulir akun (T030), satu menangani zona
dan koneksi (T031), dan satu menangani daftar laporan (T032). Gabungkan sebelum T033.

## Parallel Example: User Story 2

Setelah T044, buat perintah scheduler (T045) dan pemicu HTTP (T046) di jalur terpisah.
Keduanya memanggil pemroses sama. Hanya satu profil pemicu yang aktif per lingkungan.

## Parallel Example: User Story 3

Setelah bentuk fakta stabil di T064, kembangkan tabel bukti (T065) bersamaan dengan
editor narasi (T066). Integrasikan keduanya di T067 dengan referensi fakta yang sama.

## Parallel Example: User Story 4

Setelah T080, kerjakan PDF viewer (T081) dan kontrol sesi (T082) terpisah.
Hubungkan peristiwa halaman selesai ke bukti sesi saat T083.

## Implementation Strategy

### MVP First (User Story 1 Only)

T001–T033 menghasilkan demo internal akses dan penugasan yang dapat dinilai sendiri.
**MVP laporan yang dapat diunduh memerlukan US1–US4** dan pemeriksaan rilis fase 7.

### Incremental Delivery

Utamakan perjalanan dengan data sintetis, lalu buktikan masukan Meta dan keluaran AI
di pilot berizin. Jalur manual harus tetap bekerja jika AI tidak diaktifkan.
Ulangi uji pencabutan setelah setiap penambahan endpoint dan bandingkan dua versi dalam kedua format
sebelum aktivasi klien. Ruang lingkup berakhir pada unduhan, tanpa pengiriman otomatis.

### Parallel Team Strategy

Gunakan kelompok paralel di atas bila ada beberapa developer. Koordinasikan perubahan
`routes/web.php`, `app/Services/Reports/AdvanceReport.php` dan tipe bersama secara
berurutan. Satu developer dapat mengikuti nomor tugas dan menunda hanya pemeriksaan langsung bila akses belum tersedia.

## Notes

- Bukti sesi mengendalikan unduhan resmi. Browser yang menampilkan PDF sudah menerima
  byte file sehingga aplikasi tidak dapat menjamin pengguna benar-benar membaca isinya.
- Hasil uji aplikasi lama tidak membuktikan fitur laporan. Simpan bukti kelulusan per fase
  dan bedakan hasil simulasi dari hasil akun pilot.

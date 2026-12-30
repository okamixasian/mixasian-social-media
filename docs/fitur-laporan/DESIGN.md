---
version: alpha
name: Mixasian Dark Growth
description: High-contrast, neon-accented dark editorial system for a conversion-focused digital agency.
colors:
    primary: '#bc2266'
    secondary: '#f25c9b'
    tertiary: '#fbba04'
    neutral: '#07070a'
    surface: '#0d0d12'
    on-surface: '#f3f1f5'
    text-muted: '#b2aeb8'
    border: '#23232c'
    border-strong: '#34343f'
    overlay: '#0000008c'
    success: '#22c55e'
    error: '#ef4444'
typography:
    headline-display:
        fontFamily: 'Unbounded Variable'
        fontSize: 76px
        fontWeight: 800
        lineHeight: 79.04px
        letterSpacing: -1.52px
    headline-lg:
        fontFamily: 'Unbounded Variable'
        fontSize: 48px
        fontWeight: 600
        lineHeight: 52.8px
        letterSpacing: 0px
    headline-md:
        fontFamily: 'Unbounded Variable'
        fontSize: 32px
        fontWeight: 600
        lineHeight: 1.15
        letterSpacing: 0px
    headline-sm:
        fontFamily: 'Unbounded Variable'
        fontSize: 24px
        fontWeight: 600
        lineHeight: 1.2
        letterSpacing: 0px
    body-lg:
        fontFamily: 'Manrope Variable'
        fontSize: 20px
        fontWeight: 600
        lineHeight: 30px
        letterSpacing: 0px
    body-md:
        fontFamily: 'Manrope Variable'
        fontSize: 15px
        fontWeight: 400
        lineHeight: 24px
        letterSpacing: 0px
    body-sm:
        fontFamily: 'Manrope Variable'
        fontSize: 14px
        fontWeight: 400
        lineHeight: 20px
        letterSpacing: 0px
    label-lg:
        fontFamily: 'Manrope Variable'
        fontSize: 16px
        fontWeight: 700
        lineHeight: 1.2
        letterSpacing: 0px
    label-md:
        fontFamily: 'Manrope Variable'
        fontSize: 15px
        fontWeight: 700
        lineHeight: 24px
        letterSpacing: 0px
    label-sm:
        fontFamily: 'Manrope Variable'
        fontSize: 12px
        fontWeight: 700
        lineHeight: 1
        letterSpacing: 0.12em
    caption-md:
        fontFamily: 'Manrope Variable'
        fontSize: 11px
        fontWeight: 600
        lineHeight: 1
        letterSpacing: 0.18em
    caption-sm:
        fontFamily: 'Manrope Variable'
        fontSize: 10px
        fontWeight: 600
        lineHeight: 1
        letterSpacing: 0.18em
rounded:
    none: 0px
    sm: 4px
    md: 10px
    lg: 20px
    xl: 999px
    full: 9999px
spacing:
    xs: 2px
    sm: 10px
    md: 18px
    lg: 30px
    xl: 120px
components:
    button-primary:
        backgroundColor: '{colors.primary}'
        textColor: '{colors.on-surface}'
        typography: '{typography.label-lg}'
        rounded: '{rounded.full}'
        padding: 16px 26px
        height: 44px
    button-primary-hover:
        backgroundColor: '{colors.secondary}'
        textColor: '{colors.on-surface}'
        rounded: '{rounded.full}'
    button-secondary:
        backgroundColor: 'transparent'
        textColor: '{colors.on-surface}'
        typography: '{typography.label-lg}'
        rounded: '{rounded.full}'
        padding: 16px 26px
        height: 44px
    button-secondary-hover:
        backgroundColor: 'transparent'
        textColor: '{colors.secondary}'
        rounded: '{rounded.full}'
    button-link:
        backgroundColor: 'transparent'
        textColor: '{colors.on-surface}'
        typography: '{typography.body-md}'
        rounded: '{rounded.none}'
        padding: 0px
    card:
        backgroundColor: '{colors.surface}'
        textColor: '{colors.on-surface}'
        rounded: '{rounded.lg}'
        padding: 26px
    input:
        backgroundColor: '{colors.surface}'
        textColor: '{colors.on-surface}'
        rounded: '{rounded.md}'
        padding: 14px 16px
    chip:
        backgroundColor: 'transparent'
        textColor: '{colors.secondary}'
        typography: '{typography.caption-md}'
        rounded: '{rounded.full}'
        padding: 6px 10px
---

# Mixasian Dark Growth

## Overview

Mixasian uses a near-black canvas, a compact layout and bright magenta for the main action. Keep supporting text and controls quieter so readers can find that action quickly.

## Colors

- **Primary (#bc2266):** The core action color, used for the main CTA, brand highlights, and the strongest interactive emphasis. It reads as a saturated rose-magenta that feels energetic and premium.
- **Secondary (#f25c9b):** A brighter pink accent used for highlight text, subtle glows, and hover states. It adds warmth and keeps the palette lively without introducing a second brand direction.
- **Tertiary (#fbba04):** A rare gold-yellow accent reserved for logo detail and occasional emphasis. It should stay sparing so it functions like a spark rather than a competing identity color.
- **Neutral (#07070a):** The page foundation and primary background. This near-black supports the glowing accents and makes the typography feel sharp and dramatic.
- **Surface (#0d0d12):** The card and elevated-panel color, slightly lifted from the background while remaining very dark. It preserves the monochrome depth of the layout.
- **On-surface (#f3f1f5):** The main text color for headlines, body copy, and button labels. It is a soft off-white rather than a pure white, which reduces harshness on the dark background.
- **Text-muted (#b2aeb8):** Secondary copy, metadata, and supporting labels. Use it for body text that should recede without disappearing.
- **Border (#23232c):** The default hairline border for cards and dividers. It creates structure without introducing heavy contrast.
- **Border-strong (#34343f):** A more visible outline for secondary buttons and stronger framing. Useful when a component needs a clearer edge on the dark background.
- **Overlay (#0000008c):** For scrims, modal backdrops, or dimming effects. It should preserve the dark atmosphere while guiding focus.
- **Success (#22c55e):** A utility green for status feedback if needed.
- **Error (#ef4444):** A utility red for validation and destructive states.

## Typography

Use **Unbounded Variable** for the large geometric headings and **Manrope Variable** for body text, navigation and controls. Manrope keeps shorter labels readable at small sizes.

Use `headline-display` for the hero statement and other major page-openers. The weight is heavy, the tracking is tight, and the scale is intentionally oversized to create impact. `headline-lg`, `headline-md`, and `headline-sm` step down cleanly for section intros and supporting titles.

`body-lg`, `body-md`, and `body-sm` handle supporting narrative and paragraph text. Body text is calm, neutral, and typically lighter in weight than the headings, with generous line-height for readability on the dark background. `label-lg` and `label-md` are used for CTAs, navigation, and other action text; they should feel confident and clean rather than decorative.

Uppercase and small-caps behavior is visible in the microcopy and stats labels. Use `label-sm`, `caption-md`, and `caption-sm` for that compact, letterspaced treatment in metadata, eyebrow labels, and stat descriptors.

## Layout

The layout is wide and editorial, with a strong left-aligned hero block and lots of negative space on the right. Sections feel full-bleed rather than boxed, but content still follows a disciplined container rhythm so the page does not become chaotic.

Spacing is relatively restrained in small increments (`xs`, `sm`, `md`) for UI controls and metadata, then opens up dramatically with `xl` for section separation and large atmospheric gaps. Use tight internal padding for pills, buttons, and nav items, and broader section padding for hero and feature areas.

Grid lines and subtle structural separators are part of the composition, so alignment should remain crisp and intentional. Avoid overly dense stacking; the design depends on breathing room between the hero, stats row, and subsequent content blocks.

## Elevation & Depth

The system is intentionally low-elevation and mostly flat. Depth comes from tonal separation between `neutral` and `surface`, fine borders, and the occasional glow rather than from heavy shadows.

Use subtle outlines for framing and a soft magenta glow only where emphasis is needed, especially around active or promotional areas. Large shadow effects should stay restrained and atmospheric; the page should feel sleek, not floating or glossy.

## Shapes

The shape language is rounded and pill-like for actions, but more measured for containers. Interactive controls lean into `rounded.full` and `rounded.xl` to feel friendly and modern, while cards use `rounded.lg` for a controlled, premium presence.

There is no sharp, angular system language here. Even when elements are minimal, the overall feel should remain soft-edged and polished.

## Components

**Buttons:** The primary button (`button-primary`) is the dominant CTA: magenta fill, off-white text, `rounded.full`, and generous horizontal padding. It should feel larger and more assertive than the secondary action. Hover states can brighten slightly via `button-primary-hover` or swap to the brighter pink accent. The secondary button (`button-secondary`) stays transparent with a border and identical shape, acting as the quieter alternative. `button-link` is used for nav-style text actions and should remain unboxed.

**Navigation:** Top-level navigation items are lightweight, readable, and spaced apart. Active states should be indicated with a magenta underline or accent rather than a filled container. Keep nav typography compact and avoid heavy weights outside the active item.

**Cards:** Use `card` for content panels, testimonials, stats blocks, or service tiles. Cards should sit on the `surface` color with a subtle `border` and `rounded.lg`. Padding should feel generous but not cushy; the structure is sharp and information-forward.

**Inputs:** Inputs should inherit the same dark surface logic as cards, with a soft border and rounded corners. They should prioritize legibility over decorative styling. Focus states can use the primary magenta to echo the brand’s CTA energy.

**Chips and micro-labels:** Use `chip` for eyebrow labels, status tags, and compact metadata. These should stay uppercase-feeling through letter spacing and should not compete with headline typography. The chip treatment is minimal and often transparent.

**Stats and proof points:** Big numerals and compact descriptors should be treated as a typographic component of their own. Keep the number bold and bright, with the descriptor in `caption-sm` or `caption-md` and a muted tone.

## Do's and Don'ts

- Do use `headline-display` only for major hero statements and headline moments.
- Do keep the background nearly black and let magenta carry the emphasis.
- Do preserve generous negative space around the hero and between major sections.
- Do use rounded pill buttons for primary actions and bordered pills for secondary actions.
- Don't introduce bright neutral backgrounds that break the dark, cinematic mood.
- Don't overuse the gold accent; reserve `tertiary` for rare highlights.
- Don't add heavy shadows or glossy glass effects that compete with the understated depth system.
- Don't use cramped line-height or dense paragraph blocks; the design depends on clean breathing room.

## Template laporan

[Editor Stitch](google-stitch/pdf_report_desain_template_pdf/screen.png) mencontohkan sebelas halaman. Gunakan sebelas bagian berikut sebagai susunan bawaan. Satu bagian boleh mengalir ke beberapa halaman. Nomor halaman, navigasi dan jumlah halaman mengikuti hasil cetak.

| ID          | Bagian                  | Aturan                                                                                |
| ----------- | ----------------------- | ------------------------------------------------------------------------------------- |
| cover       | Cover                   | Wajib, selalu pertama. Identitas klien, akun, periode, pembanding, versi dan tanggal. |
| facebook    | Insight Facebook        | Wajib. Metrik, pembanding, format dan Top 3 Organik.                                  |
| instagram   | Insight Instagram       | Wajib. Rincian setara beserta Story bila tersedia.                                    |
| explanation | Explanation             | Wajib. Kedua ringkasan, batas data dan catatan metode.                                |
| organic     | Konten Organik Non-Ads  | Opsional. Rincian tambahan dari peringkat terverifikasi.                              |
| feed        | Visual Feed Instagram   | Opsional. Cuplikan dan tautan dari publikasi Feed yang tersedia.                      |
| reels       | Reels                   | Opsional. Rincian format Reels dari periode pilihan.                                  |
| linktree    | Insight Linktree        | Nonaktif tanpa sumber terverifikasi. Tidak ada integrasi Linktree pada tahap ini.     |
| ads         | Ads Performance         | Opsional. Top 3 Ads per platform atau N/A beserta alasan.                             |
| campaign    | Summary · Next Campaign | Wajib. Tiga rekomendasi, bukti dan ukuran keberhasilan.                               |
| closing     | Thank You               | Opsional. Penutup Mixasian.                                                           |

Awalnya tampilkan semua bagian yang tersedia. Sembunyikan rincian opsional kosong dengan keterangan di editor. Seret baris atau gunakan tombol naik dan turun. Pertahankan fokus dan umumkan posisi baru. Reset mengembalikan bawaan, Apply menampilkan susunan kerja, Batal memulihkan versi asal. Pengaturan ini tidak mengubah angka atau mengganti PDF yang sudah tersimpan. Generate New Report membekukan susunan. Jumlah halaman DOCX boleh berbeda.

## Navigasi Reports

Gunakan sidebar, komponen, tipografi dan tema aplikasi. Contoh [Dark Growth](google-stitch/mixasian_dark_growth_design_system.md) dan [token Stitch](google-stitch/design_d21fb3.md) memandu aksen, hierarki dan jarak dalam modul. Aturan warna gelap di atas hanya berlaku untuk tema gelap. Menu dan tab berbahasa Inggris, narasi dan petunjuk pemulihan berbahasa Indonesia.

- [Reports](google-stitch/laporan_pilih_klien_daftar_laporan/screen.png) mengikuti klien aktif. Bedakan belum ditugaskan, belum memilih klien, belum ada laporan dan filter kosong. Tawarkan tindakan yang sesuai. Hilangkan kontrol simulasi peran.
- [Overview](google-stitch/laporan_ringkasan_status_ditahan/screen.png) menampilkan identitas, waktu ukur, status, KPI, Edit Report dan jalan ke pratinjau. Letakkan [Kondisi Data](google-stitch/kondisi_data_status_sinkronisasi/screen.png) di sini. Perlihatkan penyebab dan pemulihan saat ditahan.
- [Account Performance](google-stitch/laporan_facebook_instagram/screen.png) memuat dua platform dan kesimpulan. Gunakan toggle [Compare Previous Period](google-stitch/laporan_perbandingan_periode_sebelumnya/screen.png) sesuai [alur terbaru](google-stitch/system_flow_actors_ui_context.md). Pertahankan label tanggal pada kedua kolom.
- [Content Performance](google-stitch/laporan_top_3_konten/screen.png) memisahkan Organik dan Ads per platform. Tampilkan cuplikan, format, tanggal, angka berlabel, waktu ukur dan tautan asli. Jelaskan posisi kosong.
- [Recommendations](google-stitch/ai_insights_ringkasan_analisis_ai/screen.png) menghubungkan saran kampanye dengan bukti. Kedua peran yang berhak dapat menyunting teks.
- [Report Preview](google-stitch/pdf_report_preview_buat_pdf/screen.png) memiliki subtab Report Template Design, Preview dan [Report Version History](google-stitch/pdf_report_riwayat_versi_laporan/screen.png). Sediakan pemilih versi, nama berkas, halaman, sebelumnya/berikutnya, zoom, ukuran PDF, asal revisi, waktu, status dan dua tombol unduh. Tampilkan alasan bila tombol nonaktif.

Pada desktop tampilkan dokumen dan panel rincian berdampingan. Pada tablet pindahkan panel ke bawah jika ruang sempit. Pada ponsel susun tindakan vertikal dan beri label periode secara eksplisit saat kolom ditumpuk. Izinkan gulir lokal untuk tabel lebar. Tampilkan fokus keyboard, status dalam teks, dialog dengan fokus kembali ke pemicu, dan pesan gagal yang dapat dicoba ulang. Pertahankan konteks klien dan periode saat berpindah tab. Konfirmasi sebelum membuang perubahan.

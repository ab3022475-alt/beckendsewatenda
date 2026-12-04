# Instruksi Proyek: Tendaku BWI (Web Sewa Tenda Camping Banyuwangi)

## Stack
- Pelanggan: Next.js (React) + Tailwind CSS, static export bila hosting tanpa Node.js
- Admin: Vue 3 + Vite + Tailwind CSS
- Backend: Laravel 11 REST API + Sanctum, MySQL
- Jangan gunakan Go atau stack lain di luar daftar ini.

## Sumber kebenaran
- Logika bisnis: `docs/prd.md`
- Arsitektur: `docs/architecture.md`
- Desain visual: folder `design/stitch/` (HTML + PNG hasil Stitch)

## Aturan desain (dari Stitch)
- Palet: putih #FFFFFF, off-white #FAF7F6, blush #FDF0F3, soft pink #F8CAD6,
  primary rose #E58AA3, deep rose #B84A69, teks #2B2326, muted #8A7C80
- Font heading: Fraunces/Playfair Display, body: Plus Jakarta Sans
- Radius kartu 16px, tombol pill, shadow halus, border 1px
- Definisikan warna dan font sebagai design token di `tailwind.config`, jangan hardcode hex di komponen.

## Aturan menerjemahkan desain
1. Baca file HTML dan PNG layar terkait sebelum menulis komponen.
2. Pertahankan tata letak, jarak, dan hierarki visual sesuai desain.
3. Pecah menjadi komponen reusable (Navbar, TentCard, StatusBadge, Stepper, DataTable, dll.).
4. Ganti data statis dengan data dari API Laravel. Jangan menyalin teks dummy ke produksi.
5. Semua teks UI berbahasa Indonesia. Format uang `Rp 85.000`, tanggal format Indonesia.
6. Responsif mobile-first. Tambahkan state loading, empty, dan error.
7. Jangan menambah fitur di luar PRD.
# Panduan Arsitektur & Aturan Teknis: web sewa tenda camping bwi

## Pilihan Teknologi (Tech Stack)
- **Fullstack Framework**: Next.js
- **Frontend**: Vue
- **Backend**: Laravel
- **Database**: MySQL
- **Pola Arsitektur**: separate

## Keputusan Spesifikasi & Pertanyaan Terjawab
- **q1**: Transfer Bank
- **q2**: Manual Admin
- **q3**: Multi-step

## Konvensi Rekayasa Perangkat Lunak
1. **Keterbacaan**: Utamakan kode yang jelas dan memiliki kepemilikan layer yang tegas.
2. **Keamanan Boundary**: Validasi semua input pengguna di API boundary (server-side).
3. **Konsistensi Gaya**: Ikuti pola penamaan file dan struktur folder yang sudah ada di codebase.

## Autentikasi
- Login Google ditangani Laravel Socialite. Atur `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, dan `FRONTEND_URL` di environment backend; jangan commit secret.
- Callback Google lokal: `http://127.0.0.1:8000/auth/google/callback`. Tambahkan URL yang sama sebagai Authorized redirect URI di Google Cloud.
- Pendaftaran email/password wajib diverifikasi lewat tautan email sebelum login; akun Google diterima hanya jika klaim `email_verified` dari Google bernilai true.
- Setelah OAuth Google berhasil, backend mengirim OTP enam digit ke email pengguna. Token Sanctum baru diterbitkan setelah OTP benar; OTP berlaku 10 menit, maksimal lima percobaan, jeda kirim ulang 60 detik, dan maksimal tiga kali kirim ulang.
- Pengiriman email menggunakan SMTP Laravel. Untuk opsi gratis, Brevo menyediakan paket gratis dan SMTP relay; konfigurasikan `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, dan `MAIL_FROM_NAME` pada backend, serta verifikasi alamat/domain pengirim di penyedia.
- Akses API admin harus memakai Sanctum dan role `admin`. Kredensial seeder hanya untuk pengembangan, bukan produksi.

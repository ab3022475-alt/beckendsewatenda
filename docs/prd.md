# PRD — Web Sewa Tenda Camping BWI

## 1. Ringkasan
Platform web untuk penyewaan tenda camping dengan alur pemesanan multi-step dan verifikasi pembayaran transfer bank manual oleh admin. MVP fokus pada efisiensi manajemen stok real-time dan validasi booking tanpa integrasi gateway otomatis.

## 2. Target Pengguna
*   **Pelanggan:** Individu/kelompok yang membutuhkan sewa tenda cepat dengan konfirmasi manual.
*   **Admin Operasional:** Staff internal yang mengelola ketersediaan unit, memverifikasi bukti transfer, dan mengupdate status pesanan.

## 3. Fitur Utama
*   **Catalog & Inventory (Vue/Next.js):** Tampilan daftar tenda dengan filter lokasi/tanggal. Status stok (`available`, `booked`) diperbarui secara dinamis dari API Laravel.
*   **Multi-Step Booking Flow:** Form bertahap: (1) Pilih Unit & Tanggal, (2) Data Pemesan, (3) Upload Bukti Transfer. Validasi frontend ketat sebelum submit.
*   **Manual Payment Verification Dashboard:** Antarmuka admin untuk melihat pending bookings, mencocokkan nominal transfer, dan mengubah status menjadi `confirmed` atau `rejected`.
*   **User Authentication & Profile:** Login/register via email/password dengan verifikasi tautan email sebelum masuk, serta login Google dengan email terverifikasi Google dan kode OTP email dari Tendaku BWI. OTP berlaku 10 menit, maksimal 5 percobaan, dan token login hanya diberikan setelah OTP benar. Email baru setelah perubahan profil harus diverifikasi ulang. Riwayat transaksi dan status pesanan aktif tersimpan per user ID.
*   **Notification System (Email/Webhook):** Notifikasi otomatis ke pengguna saat status berubah dari `pending` ke `confirmed/rejected`.

## 4. Relasi Fitur
Frontend Vue —request→ Backend Laravel API  
Backend Laravel API —manages→ Modul Pemesanan  
Modul Pemesanan —checks→ Manajemen Stok Tenda  
Manajemen Stok Tenda —updates→ Entity Tents  
Backend Laravel API —authenticates→ Users  
Modul Pemesanan —triggers→ Manual Admin Verification  

## 5. Data Model (konsep tabel/entitas)
*   **users:** `id`, `name`, `email`, `password_hash`, `role` (customer/admin), `created_at`.
*   **tents:** `id`, `name`, `capacity`, `price_per_day`, `stock_total`, `stock_available`, `image_url`, `status`.
*   **bookings:** `id`, `user_id`, `tent_id`, `start_date`, `end_date`, `total_price`, `payment_proof_url`, `status` (pending, confirmed, rejected, completed), `admin_note`, `created_at`.
*   **inventory_logs:** `id`, `tent_id`, `change_type` (in/out), `quantity`, `booking_id`, `timestamp`.

## 6. Infrastruktur & Integrasi
*   **Stack:** Next.js (Frontend), Laravel 10+ (Backend API), MySQL 8.0 (Database).
*   **Hosting:** VPS (Ubuntu/Nginx) atau Shared Hosting dengan SSH access. Belum diputuskan final.
*   **Storage:** Local storage server untuk gambar tenda/bukti transfer (MVP), migrasi ke S3 di fase berikutnya.
*   **Security:** HTTPS wajib, CSRF protection di Laravel, sanitasi input upload file.

## 7. List Tugas
1.  Setup repo Git, struktur folder Next.js & Laravel, konfigurasi database MySQL.
2.  Buat model & migration Laravel: `users`, `tents`, `bookings`. Seed data dummy tenda.
3.  Implementasi Auth API Laravel (Sanctum) & Frontend login/register pages.
4.  Kembangkan CRUD Tenda & Logic Stok di Backend; buat endpoint GET /tents dengan filter tanggal.
5.  Bangun UI Catalog & Multi-step Booking Form di Next.js; hubungkan dengan API.
6.  Implementasi Upload Bukti Transfer & Simpan Booking Status 'Pending'.
7.  Buat Dashboard Admin Laravel/Vue untuk Verifikasi Pembayaran (Update Status Booking).
8.  Integrasi Email Notification (SMTP) untuk perubahan status booking.
9.  Testing end-to-end alur sewa, validasi stok tidak minus, dan keamanan upload.
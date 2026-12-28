# Handler Email PHP Terpisah (Untuk Hosting PHP)

> **Penting:** Website Senja Resto & Café saat ini menggunakan deployment **Vercel**. PHP **tidak berjalan secara native** pada deployment Vercel standar. Gunakan folder `backend-php/` ini **hanya** apabila website di-deploy pada hosting yang mendukung PHP (seperti cPanel, Shared Hosting, atau VPS Apache/Nginx + PHP-FPM).

Untuk deployment **Vercel**, gunakan Vercel Serverless Function yang sudah disediakan di `api/send-order-email.js`.

## Cara Mengaktifkan di Hosting PHP

1. Upload seluruh proyek ke public root hosting PHP Anda (misal `public_html/`).
2. Salin `backend-php/config.example.php` menjadi `backend-php/config.local.php`.
3. Edit `backend-php/config.local.php`:
   - Set `'email_active' => true`
   - Pastikan `'admin_email' => 'admin@khania-studio.com'` (atau email admin restoran klien)
   - Isi `'mail_from'` dengan alamat email yang valid sesuai domain hosting Anda (misal `order@domain-klien.com`) agar tidak masuk spam.
4. Pada file `js/config.js`, ubah `email.endpoint` menjadi:
   ```js
   endpoint: 'backend-php/send-order-email.php'
   ```
5. Uji dengan mengirim pesanan percobaan dari `checkout.html`. Jika hosting Anda membatasi fungsi `mail()` bawaan PHP, integrasikan PHPMailer + SMTP terautentikasi dengan kredensial disimpan di `config.local.php` (bukan di frontend).

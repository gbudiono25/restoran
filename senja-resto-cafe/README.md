# Senja Resto & Café — Online Ordering Paket A (Khania Studio)

Website restoran statis (HTML, CSS, Vanilla JavaScript) dengan sistem pemesanan online sederhana **Paket A: Online Menu & Order** berbasis `localStorage`, WhatsApp Click-to-Chat, dan struktur tembusan Email Admin siap aktif.

## Fitur Utama Paket A

- **Halaman Website Eksisting Dipertahankan**: `index.html`, `about.html`, `menu.html`, `menu-dark.html`, `testimonial.html`, `contact.html`.
- **Halaman Menu Interaktif**: Foto produk, nama menu, deskripsi, harga, label kategori, tombol **Tambah ke Keranjang**, pencarian langsung, filter kategori, toast notifikasi, badge jumlah keranjang di header, serta floating cart bar.
- **Halaman Keranjang (`cart.html`)**: Daftar produk terpilih, ubah jumlah (`+`/`-` dengan validasi minimal 1), hapus produk, kosongkan keranjang, perhitungan subtotal & total otomatis dari katalog resmi (`js/products.js`), dan persistensi `localStorage` yang sinkron antar halaman dan tab.
- **Halaman Checkout (`checkout.html`)**: Form data pelanggan (Nama, Nomor WhatsApp, Jenis Pesanan: Makan di Tempat / Ambil Sendiri / Delivery, Alamat Pengiriman kondisional, Catatan), validasi lengkap, ringkasan pesanan & total sebelum submit, tanpa payment gateway.
- **WhatsApp Click-to-Chat**: Menyusun format pesan pesanan otomatis menuju nomor WhatsApp Admin dari `js/config.js`.
- **Struktur Email Admin Siap Aktif**:
  - **Vercel Serverless Function**: `api/send-order-email.js` (berbasis Environment Variables).
  - **Handler PHP Terpisah**: `backend-php/send-order-email.php` (khusus hosting PHP).

## Konfigurasi Cepat (`js/config.js`)

Ubah nomor WhatsApp Admin, email Admin, atau endpoint email pada satu tempat di `js/config.js`:

```js
whatsapp: {
  adminNumber: '6285286939234',
  displayNumber: '0852-8693-9234'
},
email: {
  enabled: true,
  endpoint: '/api/send-order-email',
  adminEmail: 'admin@khania-studio.com'
}
```

> **Keamanan:** Jangan pernah menyimpan API Key, password SMTP, atau kredensial rahasia apapun di dalam folder `js/`.

## Menjalankan Secara Lokal

Karena fitur cart & checkout menggunakan `localStorage` dan navigasi multi-halaman, jalankan menggunakan local HTTP server:

```powershell
# Opsi 1: Menggunakan Python
python -m http.server 8080

# Opsi 2: Menggunakan Node.js (npx serve)
npx serve -l 8080
```

Lalu buka `http://localhost:8080` di browser.

> Untuk menguji Vercel Serverless Function `/api/send-order-email` secara lokal, gunakan Vercel CLI (`npx vercel dev`) dengan `.env` lokal berdasarkan `.env.example`.

## Deployment

### 1. Deployment ke Vercel (Direkomendasikan)
1. Push repository ke GitHub/GitLab atau deploy via Vercel CLI (`vercel --prod`).
2. Untuk mengaktifkan tembusan email Admin otomatis, masuk ke **Vercel Dashboard -> Project Settings -> Environment Variables**, lalu tambahkan:
   - `RESEND_API_KEY` = API key dari akun Resend Anda
   - `MAIL_FROM` = `Senja Resto & Cafe <order@domain-terverifikasi.com>`
   - `ADMIN_EMAIL` = `admin@khania-studio.com`
3. Redeploy proyek agar environment variables aktif.

### 2. Deployment ke Hosting PHP (Alternatif)
Lihat petunjuk lengkap di `backend-php/README.md`.

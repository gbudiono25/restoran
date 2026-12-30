/* ==========================================================================
   Senja Resto & Café - Konfigurasi Online Ordering (Paket A - Khania Studio)
   ==========================================================================
   Ubah konfigurasi di bawah ini untuk menyesuaikan demo/klien restoran.
   PENTING: JANGAN pernah menyimpan password SMTP, API key, atau kredensial
   rahasia apapun di file frontend ini.
   ========================================================================== */

window.SENJA_CONFIG = {
  restaurant: {
    name: 'Senja Resto & Café',
    address: 'Jl. Wibawa Mukti No.999, Jatiasih, Bekasi',
    operatingHours: 'Senin - Minggu: 08:00 - 23:00 WIB'
  },

  // Konfigurasi WhatsApp Click-to-Chat (gunakan format internasional tanpa + atau 0 di depan)
  whatsapp: {
    adminNumber: '6285286939234',
    displayNumber: '0852-8693-9234'
  },

  // Konfigurasi Integrasi Tembusan Email Admin (Backend-driven)
  // - Vercel Serverless Function: '/api/send-order-email'
  // - Hosting PHP terpisah:       'backend-php/send-order-email.php'
  email: {
    enabled: true,
    endpoint: '/api/send-order-email',
    adminEmail: 'admin@khania-studio.com',
    timeoutMs: 8000
  },

  // Konfigurasi Keranjang & Format Mata Uang
  cart: {
    storageKey: 'senja_resto_cart_v1',
    maxQtyPerItem: 99
  },

  currency: {
    locale: 'id-ID',
    symbol: 'Rp'
  }
};

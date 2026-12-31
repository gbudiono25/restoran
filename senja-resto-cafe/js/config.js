/* ==========================================================================
   Senja Resto & Café - Konfigurasi Online Ordering (Paket A - Khania Studio)
   ==========================================================================
   Ubah parameter di bawah ini sesuai kebutuhan restoran/deployment.
   PENTING: JANGAN pernah menyimpan password SMTP, API key, atau kredensial
   rahasia apapun di file JavaScript frontend ini.
   ========================================================================== */

window.SENJA_CONFIG = {
  // Identitas & koordinat resmi restoran (digunakan juga untuk hitung jarak delivery)
  restaurant: {
    name: 'Senja Resto & Café',
    address: 'Jl. Wibawa Mukti II No.4, RT.001/RW.5, Jatiasih, Kec. Jatiasih, Kota Bekasi, Jawa Barat 17423',
    latitude: -6.29189,
    longitude: 106.95743,
    operatingHours: 'Senin - Minggu: 08:00 - 23:00 WIB'
  },

  // Konfigurasi pengiriman pesanan & sinkronisasi status (Backend PHP Rumahweb)
  // Kredensial SMTP disimpan terpisah di backend-php/config.local.php
  email: {
    enabled: true,
    endpoint: 'backend-php/send-order-email.php',
    statusEndpoint: 'backend-php/order-status.php',
    uploadProofEndpoint: 'backend-php/upload-payment-proof.php',
    adminEmail: 'admin@senja-resto.my.id',
    ccEmail: 'admin@khania-studio.com',
    timeoutMs: 15000,
    pollIntervalMs: 10000
  },

  // Aturan ongkos kirim Delivery berdasarkan jarak aktual restoran ke tujuan
  delivery: {
    deliveryRadiusKm: 3,
    deliveryFeeWithinRadius: 30000,
    pendingFeeLabel: 'Menunggu Konfirmasi Ongkos Kirim',
    pendingFeeNote: 'Jarak pengantaran melebihi 3 km dari restoran. Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.',
    unverifiedLocationNote: 'Titik lokasi pengantaran belum terverifikasi di peta. Ongkos kirim akan dikonfirmasi oleh Admin setelah alamat diverifikasi.'
  },

  // Informasi kontak untuk halaman Contact & Reservasi Meja (bukan untuk pengiriman pesanan online)
  contact: {
    whatsappDisplay: '0852-8693-9234',
    reservationWhatsapp: '6285286939234'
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

/**
 * ============================================================================
 * Senja Resto & Café - Vercel Serverless Function: Kirim Tembusan Email Admin
 * Endpoint: POST /api/send-order-email
 * ============================================================================
 *
 * Cara Aktivasi di Vercel Dashboard (Settings -> Environment Variables):
 *   1. RESEND_API_KEY = re_xxxxxxxxxxxxxxxxxxxx   (API Key dari resend.com)
 *   2. MAIL_FROM      = Senja Resto & Cafe <order@domain-terverifikasi.com>
 *   3. ADMIN_EMAIL    = admin@khania-studio.com   (opsional, default di bawah)
 *
 * Catatan Keamanan:
 * - Kredensial HANYA dibaca dari Environment Variables Vercel, tidak pernah
 *   disimpan di source code frontend maupun repository.
 * - Harga, subtotal, dan total dihitung ulang di server berdasarkan katalog
 *   resmi untuk mencegah manipulasi harga dari sisi klien.
 * - Jika Environment Variables belum disetel, endpoint ini secara jujur
 *   mengembalikan status HTTP 503 (configured: false) dan tidak pernah
 *   mengklaim email berhasil terkirim.
 */

const AUTHORITATIVE_CATALOG = {
  'sirloin-steak-aus-200g': { name: 'Sirloin Steak (AUS) 200G', price: 125000 },
  'tenderloin-aus-tournedos': { name: 'Tenderloin (AUS) / Tournedos', price: 115000 },
  'lasagna-panggang': { name: 'Lasagna Panggang', price: 28000 },
  'beef-teriyaki-set': { name: 'Beef Teriyaki Set', price: 65000 },
  'oxtail-fried-rice': { name: 'Oxtail Fried Rice', price: 65000 },
  'rib-fried-rice': { name: 'Rib Fried Rice', price: 65000 },
  'mille-crepes-vanilla': { name: 'Mille Crepes Vanilla', price: 25000 },
  'pizza-senja': { name: 'Pizza Senja', price: 47000 },
  'kopi-susu-senja': { name: 'Kopi Susu Senja', price: 26000 }
};

const ORDER_TYPE_LABELS = {
  dine_in: 'Makan di Tempat (Dine-In)',
  takeaway: 'Ambil Sendiri (Takeaway)',
  delivery: 'Delivery (Antar ke Alamat)'
};

function formatRupiah(amount) {
  return 'Rp ' + Math.round(Number(amount) || 0).toLocaleString('id-ID');
}

function escapeHtml(value) {
  return String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function sanitizeSingleLine(value, maxLen) {
  return String(value || '')
    .replace(/[\r\n]+/g, ' ')
    .trim()
    .slice(0, maxLen || 200);
}

function validateAndRecalculateOrder(body) {
  if (!body || typeof body !== 'object') {
    return { error: 'Payload pesanan tidak valid.' };
  }

  const customer = body.customer || {};
  const name = sanitizeSingleLine(customer.name, 120);
  const whatsapp = sanitizeSingleLine(customer.whatsapp, 30);
  const phoneDigits = whatsapp.replace(/[^0-9]/g, '');
  const orderType = String(customer.orderType || '');
  const address = String(customer.address || '').trim().slice(0, 500);
  const notes = String(customer.notes || '').trim().slice(0, 500);
  const orderRef = sanitizeSingleLine(body.orderRef || 'SNJ-ORDER', 40);
  const timestamp = sanitizeSingleLine(body.timestamp || new Date().toISOString(), 60);

  if (name.length < 2) {
    return { error: 'Nama pelanggan wajib diisi.' };
  }
  if (phoneDigits.length < 9 || phoneDigits.length > 15) {
    return { error: 'Nomor WhatsApp pelanggan tidak valid.' };
  }
  if (!ORDER_TYPE_LABELS[orderType]) {
    return { error: 'Jenis pesanan tidak valid.' };
  }
  if (orderType === 'delivery' && address.length < 5) {
    return { error: 'Alamat pengiriman wajib diisi untuk pesanan Delivery.' };
  }

  if (!Array.isArray(body.items) || body.items.length === 0) {
    return { error: 'Daftar produk tidak boleh kosong.' };
  }

  const verifiedItems = [];
  let totalAmount = 0;

  for (const rawItem of body.items) {
    const product = rawItem && typeof rawItem.id === 'string' ? AUTHORITATIVE_CATALOG[rawItem.id] : null;
    if (!product) {
      return { error: 'Terdapat produk yang tidak dikenali dalam pesanan.' };
    }

    const qty = parseInt(rawItem.qty, 10);
    if (isNaN(qty) || qty < 1 || qty > 99) {
      return { error: 'Jumlah produk tidak valid (harus 1–99).' };
    }

    const subtotal = product.price * qty;
    totalAmount += subtotal;

    verifiedItems.push({
      id: rawItem.id,
      name: product.name,
      qty,
      unitPrice: product.price,
      subtotal
    });
  }

  return {
    order: {
      orderRef,
      timestamp,
      customer: {
        name,
        whatsapp,
        orderType,
        orderTypeLabel: ORDER_TYPE_LABELS[orderType],
        address: orderType === 'delivery' ? address : '',
        notes
      },
      items: verifiedItems,
      totalAmount
    }
  };
}

function buildEmailTemplates(order) {
  const rowsHtml = order.items
    .map(
      (item, index) => `
      <tr>
        <td style="padding:8px;border:1px solid #e2e8f0;">${index + 1}</td>
        <td style="padding:8px;border:1px solid #e2e8f0;">${escapeHtml(item.name)}</td>
        <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${item.qty}</td>
        <td style="padding:8px;border:1px solid #e2e8f0;text-align:right;">${escapeHtml(formatRupiah(item.unitPrice))}</td>
        <td style="padding:8px;border:1px solid #e2e8f0;text-align:right;"><strong>${escapeHtml(formatRupiah(item.subtotal))}</strong></td>
      </tr>`
    )
    .join('');

  const deliveryHtml =
    order.customer.orderType === 'delivery'
      ? `<p><strong>Alamat Pengiriman:</strong><br>${escapeHtml(order.customer.address).replace(/\n/g, '<br>')}</p>`
      : '';

  const html = `
    <div style="font-family:Arial,sans-serif;max-width:640px;margin:0 auto;color:#0f172a;">
      <div style="background:#113921;color:#ffffff;padding:20px 24px;border-radius:10px 10px 0 0;">
        <h2 style="margin:0;">Pesanan Online Baru - Senja Resto &amp; Café</h2>
        <p style="margin:6px 0 0;color:#bbf7d0;font-size:14px;">No. Referensi: ${escapeHtml(order.orderRef)} | ${escapeHtml(order.timestamp)}</p>
      </div>
      <div style="padding:24px;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 10px 10px;">
        <h3 style="margin-top:0;color:#113921;">Data Pelanggan</h3>
        <p><strong>Nama Pelanggan:</strong> ${escapeHtml(order.customer.name)}</p>
        <p><strong>Nomor WhatsApp:</strong> ${escapeHtml(order.customer.whatsapp)}</p>
        <p><strong>Jenis Pesanan:</strong> ${escapeHtml(order.customer.orderTypeLabel)}</p>
        ${deliveryHtml}
        <p><strong>Catatan Pelanggan:</strong> ${escapeHtml(order.customer.notes || '-')}</p>

        <h3 style="color:#113921;margin-top:24px;">Ringkasan Pesanan</h3>
        <table style="width:100%;border-collapse:collapse;font-size:14px;">
          <thead>
            <tr style="background:#edfbe2;color:#113921;">
              <th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">No</th>
              <th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">Menu</th>
              <th style="padding:8px;border:1px solid #e2e8f0;text-align:center;">Qty</th>
              <th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Harga Satuan</th>
              <th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            ${rowsHtml}
          </tbody>
          <tfoot>
            <tr style="background:#f8fafc;">
              <td colspan="4" style="padding:10px;border:1px solid #e2e8f0;text-align:right;"><strong>Total Pesanan</strong></td>
              <td style="padding:10px;border:1px solid #e2e8f0;text-align:right;color:#113921;font-size:16px;"><strong>${escapeHtml(formatRupiah(order.totalAmount))}</strong></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  `;

  const itemsText = order.items
    .map(
      (item, idx) =>
        `${idx + 1}. ${item.name} (${item.qty} x ${formatRupiah(item.unitPrice)}) = ${formatRupiah(item.subtotal)}`
    )
    .join('\n');

  const text = [
    `PESANAN ONLINE BARU - SENJA RESTO & CAFE`,
    `No. Referensi: ${order.orderRef}`,
    `Waktu: ${order.timestamp}`,
    `--------------------------------`,
    `Nama Pelanggan: ${order.customer.name}`,
    `Nomor WhatsApp: ${order.customer.whatsapp}`,
    `Jenis Pesanan: ${order.customer.orderTypeLabel}`,
    order.customer.orderType === 'delivery' ? `Alamat Pengiriman: ${order.customer.address}` : null,
    `Catatan: ${order.customer.notes || '-'}`,
    `--------------------------------`,
    `DAFTAR PRODUK:`,
    itemsText,
    `--------------------------------`,
    `TOTAL PESANAN: ${formatRupiah(order.totalAmount)}`
  ]
    .filter(Boolean)
    .join('\n');

  return {
    subject: `[Pesanan Baru ${order.orderRef}] ${order.customer.name} - ${formatRupiah(order.totalAmount)}`,
    html,
    text
  };
}

module.exports = async function handler(req, res) {
  res.setHeader('Content-Type', 'application/json; charset=utf-8');

  if (req.method === 'OPTIONS') {
    res.setHeader('Allow', 'POST, OPTIONS');
    return res.status(204).end();
  }

  if (req.method !== 'POST') {
    res.setHeader('Allow', 'POST, OPTIONS');
    return res.status(405).json({
      success: false,
      message: 'Method tidak diizinkan. Gunakan POST.'
    });
  }

  const parsedBody = typeof req.body === 'string' ? (() => {
    try { return JSON.parse(req.body); } catch (e) { return null; }
  })() : req.body;

  const { error, order } = validateAndRecalculateOrder(parsedBody);
  if (error) {
    return res.status(400).json({
      success: false,
      message: error
    });
  }

  const resendApiKey = process.env.RESEND_API_KEY || '';
  const mailFrom = process.env.MAIL_FROM || '';
  const adminEmail = process.env.ADMIN_EMAIL || 'admin@khania-studio.com';

  // Jangan pernah mengklaim email terkirim jika environment variable belum diisi
  if (!resendApiKey || !mailFrom) {
    return res.status(503).json({
      success: false,
      configured: false,
      message: 'Layanan email Admin belum aktif. Setel RESEND_API_KEY dan MAIL_FROM di Vercel Environment Variables.'
    });
  }

  const templates = buildEmailTemplates(order);

  try {
    const emailResponse = await fetch('https://api.resend.com/emails', {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${resendApiKey}`,
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        from: mailFrom,
        to: [adminEmail],
        subject: templates.subject,
        html: templates.html,
        text: templates.text
      })
    });

    if (!emailResponse.ok) {
      return res.status(502).json({
        success: false,
        configured: true,
        message: 'Provider email gagal memproses pengiriman.'
      });
    }

    const resultData = await emailResponse.json().catch(() => ({}));
    return res.status(200).json({
      success: true,
      configured: true,
      emailId: resultData.id || null,
      message: 'Tembusan pesanan berhasil dikirim ke email Admin.'
    });
  } catch (err) {
    return res.status(502).json({
      success: false,
      configured: true,
      message: 'Gagal menghubungi layanan email.'
    });
  }
};

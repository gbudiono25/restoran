/* ==========================================================================
   Senja Resto & Café - Checkout & WhatsApp/Email Order Controller
   ========================================================================== */

window.SenjaOrderHelper = (function () {
  var ORDER_TYPE_LABELS = {
    dine_in: 'Makan di Tempat (Dine-In)',
    takeaway: 'Ambil Sendiri (Takeaway)',
    delivery: 'Delivery (Antar ke Alamat)'
  };

  function generateOrderRef() {
    var now = new Date();
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var datePart = String(now.getFullYear()) + pad(now.getMonth() + 1) + pad(now.getDate());
    var randomPart = String(Math.floor(1000 + Math.random() * 9000));
    return 'SNJ-' + datePart + '-' + randomPart;
  }

  function formatOrderTimestamp(dateObj) {
    var d = dateObj || new Date();
    try {
      return d.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
      }) + ' WIB';
    } catch (e) {
      return d.toISOString();
    }
  }

  function normalizePhoneDigits(phone) {
    return String(phone || '').replace(/[^0-9]/g, '');
  }

  function validateOrderInput(input, summary) {
    var errors = {};

    if (!summary || !Array.isArray(summary.items) || summary.items.length === 0) {
      errors.cart = 'Keranjang belanja masih kosong. Silakan pilih menu terlebih dahulu.';
    }

    var name = String(input.name || '').trim();
    if (!name) {
      errors.name = 'Nama pelanggan wajib diisi.';
    } else if (name.length < 2) {
      errors.name = 'Nama pelanggan minimal 2 karakter.';
    }

    var phoneRaw = String(input.whatsapp || '').trim();
    var phoneDigits = normalizePhoneDigits(phoneRaw);
    if (!phoneRaw) {
      errors.whatsapp = 'Nomor WhatsApp wajib diisi.';
    } else if (phoneDigits.length < 9 || phoneDigits.length > 15) {
      errors.whatsapp = 'Masukkan nomor WhatsApp yang valid (9–15 digit angka).';
    }

    var orderType = input.orderType;
    if (!ORDER_TYPE_LABELS[orderType]) {
      errors.orderType = 'Pilih jenis pesanan terlebih dahulu.';
    }

    var address = String(input.address || '').trim();
    if (orderType === 'delivery' && address.length < 5) {
      errors.address = 'Alamat pengiriman wajib diisi lengkap untuk pesanan Delivery.';
    }

    return {
      isValid: Object.keys(errors).length === 0,
      errors: errors,
      cleaned: {
        name: name,
        whatsapp: phoneRaw,
        orderType: orderType,
        orderTypeLabel: ORDER_TYPE_LABELS[orderType] || orderType,
        address: orderType === 'delivery' ? address : '',
        notes: String(input.notes || '').trim()
      }
    };
  }

  function buildWhatsAppMessage(orderData) {
    var restoName = (window.SENJA_CONFIG && window.SENJA_CONFIG.restaurant && window.SENJA_CONFIG.restaurant.name) || 'Senja Resto & Café';
    var fmt = window.SenjaCart.formatRupiah;
    var lines = [];

    lines.push('*PESANAN ONLINE - ' + restoName.toUpperCase() + '*');
    lines.push('No. Referensi: ' + orderData.orderRef);
    lines.push('Waktu: ' + orderData.timestamp);
    lines.push('--------------------------------');
    lines.push('*Data Pelanggan*');
    lines.push('Nama: ' + orderData.customer.name);
    lines.push('No. WhatsApp: ' + orderData.customer.whatsapp);
    lines.push('Jenis Pesanan: ' + orderData.customer.orderTypeLabel);

    if (orderData.customer.orderType === 'delivery' && orderData.customer.address) {
      lines.push('Alamat Pengiriman: ' + orderData.customer.address);
    }

    lines.push('--------------------------------');
    lines.push('*Rincian Pesanan*');

    orderData.summary.items.forEach(function (item, idx) {
      lines.push(
        (idx + 1) + '. ' + item.name +
        '\n   ' + item.qty + ' x ' + fmt(item.price) + ' = ' + fmt(item.subtotal)
      );
    });

    lines.push('--------------------------------');
    lines.push('*Total Pesanan: ' + fmt(orderData.summary.totalAmount) + '*');

    if (orderData.customer.notes) {
      lines.push('Catatan: ' + orderData.customer.notes);
    } else {
      lines.push('Catatan: -');
    }

    lines.push('--------------------------------');
    lines.push('Mohon konfirmasi ketersediaan dan total pesanan saya. Terima kasih.');

    return lines.join('\n');
  }

  function buildWhatsAppUrl(message) {
    var adminNumber = (window.SENJA_CONFIG && window.SENJA_CONFIG.whatsapp && window.SENJA_CONFIG.whatsapp.adminNumber) || '';
    var cleanedAdmin = normalizePhoneDigits(adminNumber);
    return 'https://wa.me/' + cleanedAdmin + '?text=' + encodeURIComponent(message);
  }

  function sendAdminEmailCopy(orderData) {
    var emailCfg = window.SENJA_CONFIG && window.SENJA_CONFIG.email;
    if (!emailCfg || !emailCfg.enabled || !emailCfg.endpoint) {
      return Promise.resolve({
        sent: false,
        reason: 'not_configured'
      });
    }

    // Kirim id & qty (server menghitung ulang harga dari katalog resmi)
    var payload = {
      orderRef: orderData.orderRef,
      timestamp: orderData.timestamp,
      customer: {
        name: orderData.customer.name,
        whatsapp: orderData.customer.whatsapp,
        orderType: orderData.customer.orderType,
        orderTypeLabel: orderData.customer.orderTypeLabel,
        address: orderData.customer.address,
        notes: orderData.customer.notes
      },
      items: orderData.summary.items.map(function (item) {
        return {
          id: item.id,
          name: item.name,
          qty: item.qty,
          unitPrice: item.price,
          subtotal: item.subtotal
        };
      }),
      totalAmount: orderData.summary.totalAmount
    };

    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeoutId = null;
    if (controller) {
      timeoutId = setTimeout(function () {
        controller.abort();
      }, emailCfg.timeoutMs || 8000);
    }

    return fetch(emailCfg.endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(payload),
      keepalive: true,
      signal: controller ? controller.signal : undefined
    })
      .then(function (response) {
        if (timeoutId) clearTimeout(timeoutId);
        return response.json().catch(function () { return {}; }).then(function (data) {
          if (response.ok && data && data.success === true) {
            return { sent: true, reason: 'ok' };
          }
          if (data && data.configured === false) {
            return { sent: false, reason: 'not_configured' };
          }
          return { sent: false, reason: 'unavailable' };
        });
      })
      .catch(function () {
        if (timeoutId) clearTimeout(timeoutId);
        return { sent: false, reason: 'unavailable' };
      });
  }

  return {
    ORDER_TYPE_LABELS: ORDER_TYPE_LABELS,
    generateOrderRef: generateOrderRef,
    formatOrderTimestamp: formatOrderTimestamp,
    validateOrderInput: validateOrderInput,
    buildWhatsAppMessage: buildWhatsAppMessage,
    buildWhatsAppUrl: buildWhatsAppUrl,
    sendAdminEmailCopy: sendAdminEmailCopy
  };
})();

document.addEventListener('DOMContentLoaded', function () {
  var checkoutGrid = document.getElementById('checkout-grid');
  var emptyState = document.getElementById('checkout-empty-state');
  var summaryItemsEl = document.getElementById('checkout-summary-items');
  var summaryCountEl = document.getElementById('checkout-total-items');
  var summaryTotalEl = document.getElementById('checkout-total-amount');
  var form = document.getElementById('checkout-form');

  var nameInput = document.getElementById('customer-name');
  var waInput = document.getElementById('customer-whatsapp');
  var addressGroup = document.getElementById('delivery-address-group');
  var addressInput = document.getElementById('delivery-address');
  var notesInput = document.getElementById('customer-notes');
  var submitBtn = document.getElementById('btn-submit-order');

  var resultPanel = document.getElementById('order-confirmation-panel');
  var resultRefEl = document.getElementById('confirm-order-ref');
  var resultWaLink = document.getElementById('confirm-wa-link');
  var resultPreviewEl = document.getElementById('confirm-message-preview');
  var resultEmailStatus = document.getElementById('confirm-email-status');
  var clearAfterOrderBtn = document.getElementById('btn-clear-after-order');

  if (!checkoutGrid || !form) return;

  function getSelectedOrderType() {
    var checked = form.querySelector('input[name="order_type"]:checked');
    return checked ? checked.value : '';
  }

  function toggleDeliveryAddress() {
    var isDelivery = getSelectedOrderType() === 'delivery';
    if (addressGroup) {
      addressGroup.style.display = isDelivery ? 'block' : 'none';
    }
    if (addressInput) {
      addressInput.required = isDelivery;
      if (!isDelivery) {
        clearFieldError('address');
      }
    }
  }

  function setFieldError(fieldKey, message) {
    var errEl = document.getElementById('error-' + fieldKey);
    if (errEl) {
      errEl.textContent = message || '';
      errEl.style.display = message ? 'block' : 'none';
    }
    var fieldMap = {
      name: nameInput,
      whatsapp: waInput,
      address: addressInput
    };
    var inputEl = fieldMap[fieldKey];
    if (inputEl) {
      inputEl.classList.toggle('is-invalid', Boolean(message));
    }
  }

  function clearFieldError(fieldKey) {
    setFieldError(fieldKey, '');
  }

  function clearAllErrors() {
    ['cart', 'name', 'whatsapp', 'orderType', 'address'].forEach(clearFieldError);
  }

  function renderOrderSummary() {
    var summary = window.SenjaCart.getSummary();

    if (summary.items.length === 0) {
      if (resultPanel && resultPanel.style.display === 'block') {
        return;
      }
      checkoutGrid.style.display = 'none';
      if (emptyState) emptyState.style.display = 'block';
      return;
    }

    if (emptyState) emptyState.style.display = 'none';
    checkoutGrid.style.display = 'grid';

    if (summaryItemsEl) {
      summaryItemsEl.innerHTML = '';
      summary.items.forEach(function (item) {
        var row = document.createElement('div');
        row.className = 'checkout-summary-item';

        var left = document.createElement('div');
        left.className = 'checkout-summary-item-info';

        var title = document.createElement('strong');
        title.textContent = item.name;

        var meta = document.createElement('span');
        meta.textContent = item.qty + ' x ' + window.SenjaCart.formatRupiah(item.price);

        left.appendChild(title);
        left.appendChild(meta);

        var right = document.createElement('div');
        right.className = 'checkout-summary-item-subtotal';
        right.textContent = window.SenjaCart.formatRupiah(item.subtotal);

        row.appendChild(left);
        row.appendChild(right);
        summaryItemsEl.appendChild(row);
      });
    }

    if (summaryCountEl) {
      summaryCountEl.textContent = summary.totalItems + ' item';
    }
    if (summaryTotalEl) {
      summaryTotalEl.textContent = window.SenjaCart.formatRupiah(summary.totalAmount);
    }
  }

  var radioInputs = form.querySelectorAll('input[name="order_type"]');
  radioInputs.forEach(function (radio) {
    radio.addEventListener('change', function () {
      toggleDeliveryAddress();
      clearFieldError('orderType');
    });
  });

  if (nameInput) nameInput.addEventListener('input', function () { clearFieldError('name'); });
  if (waInput) waInput.addEventListener('input', function () { clearFieldError('whatsapp'); });
  if (addressInput) addressInput.addEventListener('input', function () { clearFieldError('address'); });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    clearAllErrors();

    // Hitung ulang langsung dari katalog resmi sebelum mengirim pesanan
    var summary = window.SenjaCart.getSummary();
    var validation = window.SenjaOrderHelper.validateOrderInput({
      name: nameInput ? nameInput.value : '',
      whatsapp: waInput ? waInput.value : '',
      orderType: getSelectedOrderType(),
      address: addressInput ? addressInput.value : '',
      notes: notesInput ? notesInput.value : ''
    }, summary);

    if (!validation.isValid) {
      Object.keys(validation.errors).forEach(function (key) {
        setFieldError(key, validation.errors[key]);
      });

      var firstInvalid = form.querySelector('.is-invalid');
      if (firstInvalid) {
        firstInvalid.focus();
      }
      return;
    }

    var orderData = {
      orderRef: window.SenjaOrderHelper.generateOrderRef(),
      timestamp: window.SenjaOrderHelper.formatOrderTimestamp(new Date()),
      customer: validation.cleaned,
      summary: summary
    };

    var message = window.SenjaOrderHelper.buildWhatsAppMessage(orderData);
    var waUrl = window.SenjaOrderHelper.buildWhatsAppUrl(message);

    // Tampilkan panel konfirmasi pesanan & preview pesan WhatsApp
    if (resultPanel) {
      resultPanel.style.display = 'block';
      if (resultRefEl) resultRefEl.textContent = orderData.orderRef;
      if (resultWaLink) resultWaLink.href = waUrl;
      if (resultPreviewEl) resultPreviewEl.textContent = message;
      if (resultEmailStatus) {
        resultEmailStatus.className = 'email-status-badge pending';
        resultEmailStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses salinan notifikasi pesanan ke Admin...';
      }
    }

    // Buka WhatsApp Click-to-Chat langsung dalam gesture klik pengguna
    window.open(waUrl, '_blank', 'noopener,noreferrer');

    if (submitBtn) {
      submitBtn.disabled = true;
      setTimeout(function () {
        submitBtn.disabled = false;
      }, 1500);
    }

    // Kirim tembusan email ke backend (jika backend aktif & terkonfigurasi)
    window.SenjaOrderHelper.sendAdminEmailCopy(orderData).then(function (emailResult) {
      if (!resultEmailStatus) return;

      if (emailResult.sent) {
        resultEmailStatus.className = 'email-status-badge success';
        resultEmailStatus.innerHTML = '<i class="fas fa-envelope-circle-check"></i> Tembusan ringkasan pesanan telah dikirim ke email Admin.';
      } else {
        // Jujur tanpa mengklaim terkirim & tanpa menampilkan error teknis ke pelanggan
        resultEmailStatus.className = 'email-status-badge info';
        resultEmailStatus.innerHTML = '<i class="fas fa-info-circle"></i> Pesanan diproses melalui WhatsApp Admin. Silakan tekan tombol <strong>Kirim</strong> pada aplikasi WhatsApp Anda.';
      }
    });

    if (resultPanel) {
      resultPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });

  if (clearAfterOrderBtn) {
    clearAfterOrderBtn.addEventListener('click', function () {
      window.SenjaCart.clearCart();
      window.location.href = 'menu.html';
    });
  }

  window.addEventListener('senja:cart-updated', renderOrderSummary);
  toggleDeliveryAddress();
  renderOrderSummary();
});

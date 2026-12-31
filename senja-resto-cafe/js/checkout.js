/* ==========================================================================
   Senja Resto & Café - Checkout, Live Status Sync & Payment Proof Controller
   ==========================================================================
   Mengirim pesanan ke server PHP (database + email), menyinkronkan status
   ongkos kirim & pembayaran secara otomatis dari database, dan menangani
   unggah bukti transfer manual pelanggan.
   ========================================================================== */

window.SenjaOrderHelper = (function () {
  var ACTIVE_ORDER_STORAGE_KEY = 'senja_active_order_v1';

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

  function saveActiveOrder(orderRef, accessToken) {
    if (!orderRef || !accessToken) return;
    try {
      window.localStorage.setItem(ACTIVE_ORDER_STORAGE_KEY, JSON.stringify({
        orderRef: String(orderRef),
        accessToken: String(accessToken),
        savedAt: Date.now()
      }));
    } catch (e) {
      // Abaikan bila localStorage tidak tersedia
    }
  }

  function getActiveOrder() {
    try {
      var raw = window.localStorage.getItem(ACTIVE_ORDER_STORAGE_KEY);
      if (!raw) return null;
      var parsed = JSON.parse(raw);
      if (!parsed || !parsed.orderRef || !parsed.accessToken) return null;
      return parsed;
    } catch (e) {
      return null;
    }
  }

  function clearActiveOrder() {
    try {
      window.localStorage.removeItem(ACTIVE_ORDER_STORAGE_KEY);
    } catch (e) {
      // Abaikan
    }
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

    var emailRaw = String(input.email || '').trim();
    if (emailRaw !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailRaw)) {
      errors.email = 'Format alamat email tidak valid (contoh: nama@email.com).';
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
        email: emailRaw,
        orderType: orderType,
        orderTypeLabel: ORDER_TYPE_LABELS[orderType] || orderType,
        address: orderType === 'delivery' ? address : '',
        notes: String(input.notes || '').trim()
      }
    };
  }

  function computeOrderTotals(summary, orderType, deliveryEvaluation) {
    var itemsSubtotal = summary ? summary.totalAmount : 0;

    if (orderType !== 'delivery') {
      return {
        itemsSubtotal: itemsSubtotal,
        shippingStatus: 'not_applicable',
        shippingFee: 0,
        shippingLabel: 'Rp 0',
        shippingNote: '',
        distanceKm: null,
        grandTotal: itemsSubtotal,
        totalLabel: 'Total Pesanan',
        isShippingPending: false
      };
    }

    var evalResult = deliveryEvaluation || (window.SenjaDelivery ? window.SenjaDelivery.evaluateDeliveryFee(null) : {
      status: 'pending_confirmation',
      distanceKm: null,
      fee: null,
      label: 'Menunggu Konfirmasi Ongkos Kirim',
      note: 'Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.'
    });

    if (evalResult.status === 'fixed' && typeof evalResult.fee === 'number') {
      return {
        itemsSubtotal: itemsSubtotal,
        shippingStatus: 'fixed',
        shippingFee: evalResult.fee,
        shippingLabel: window.SenjaCart.formatRupiah(evalResult.fee),
        shippingNote: evalResult.note,
        distanceKm: evalResult.distanceKm,
        grandTotal: itemsSubtotal + evalResult.fee,
        totalLabel: 'Total Pesanan (Termasuk Ongkir)',
        isShippingPending: false
      };
    }

    return {
      itemsSubtotal: itemsSubtotal,
      shippingStatus: 'pending_confirmation',
      shippingFee: null,
      shippingLabel: evalResult.label || 'Menunggu Konfirmasi Ongkos Kirim',
      shippingNote: evalResult.note || 'Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.',
      distanceKm: evalResult.distanceKm,
      grandTotal: itemsSubtotal,
      totalLabel: 'Total Harga Produk (Belum Termasuk Ongkir)',
      isShippingPending: true
    };
  }

  function submitOrderByEmail(orderData) {
    var emailCfg = window.SENJA_CONFIG && window.SENJA_CONFIG.email;
    if (!emailCfg || !emailCfg.enabled || !emailCfg.endpoint) {
      return Promise.resolve({
        success: false,
        message: 'Konfigurasi layanan pengiriman email belum aktif. Silakan hubungi Admin.'
      });
    }

    var payload = {
      orderRef: orderData.orderRef,
      idempotencyKey: orderData.idempotencyKey || '',
      timestamp: orderData.timestamp,
      customer: {
        name: orderData.customer.name,
        whatsapp: orderData.customer.whatsapp,
        email: orderData.customer.email || '',
        orderType: orderData.customer.orderType,
        orderTypeLabel: orderData.customer.orderTypeLabel,
        address: orderData.customer.address,
        notes: orderData.customer.notes
      },
      delivery: orderData.customer.orderType === 'delivery' ? {
        latitude: orderData.deliveryCoords ? orderData.deliveryCoords.lat : null,
        longitude: orderData.deliveryCoords ? orderData.deliveryCoords.lng : null,
        distanceKm: orderData.totals.distanceKm,
        distanceMethod: orderData.deliveryMethod || 'unverified'
      } : null,
      items: orderData.summary.items.map(function (item) {
        return {
          id: item.id,
          qty: item.qty
        };
      })
    };

    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeoutId = null;
    if (controller) {
      timeoutId = setTimeout(function () {
        controller.abort();
      }, emailCfg.timeoutMs || 15000);
    }

    return fetch(emailCfg.endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(payload),
      signal: controller ? controller.signal : undefined
    })
      .then(function (response) {
        if (timeoutId) clearTimeout(timeoutId);
        return response.json()
          .catch(function () { return null; })
          .then(function (data) {
            if (response.ok && data && data.success === true) {
              return {
                success: true,
                orderSaved: true,
                emailSent: true,
                message: data.message || 'Pesanan berhasil dikirim melalui email.',
                serverOrder: data.order || null
              };
            }

            if (data && data.message) {
              return {
                success: false,
                orderSaved: Boolean(data.orderSaved),
                emailSent: false,
                orderRef: data.orderRef || null,
                serverOrder: data.order || null,
                message: data.message
              };
            }

            return {
              success: false,
              message: 'Gagal mengirim pesanan ke email Admin (status ' + response.status + '). Silakan coba kembali.'
            };
          });
      })
      .catch(function (err) {
        if (timeoutId) clearTimeout(timeoutId);
        if (err && err.name === 'AbortError') {
          return {
            success: false,
            message: 'Waktu pengiriman pesanan habis (timeout). Periksa koneksi internet Anda lalu coba kirim ulang.'
          };
        }
        return {
          success: false,
          message: 'Tidak dapat terhubung ke server pengiriman email. Pastikan koneksi internet aktif dan coba kembali.'
        };
      });
  }

  function fetchLatestOrderStatus(orderRef, accessToken) {
    var emailCfg = window.SENJA_CONFIG && window.SENJA_CONFIG.email;
    var endpoint = (emailCfg && emailCfg.statusEndpoint) || 'backend-php/order-status.php';
    var url = endpoint +
      '?ref=' + encodeURIComponent(orderRef) +
      '&token=' + encodeURIComponent(accessToken) +
      '&_t=' + Date.now();

    return fetch(url, {
      method: 'GET',
      cache: 'no-store',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (data) {
          if (res.ok && data && data.success === true && data.order) {
            return { success: true, order: data.order };
          }
          return {
            success: false,
            status: res.status,
            message: (data && data.message) || 'Gagal mengambil status terbaru pesanan.'
          };
        });
      })
      .catch(function () {
        return {
          success: false,
          status: 0,
          message: 'Koneksi ke server terputus saat memeriksa status pesanan.'
        };
      });
  }

  function uploadPaymentProof(orderRef, accessToken, file) {
    var emailCfg = window.SENJA_CONFIG && window.SENJA_CONFIG.email;
    var endpoint = (emailCfg && emailCfg.uploadProofEndpoint) || 'backend-php/upload-payment-proof.php';

    var formData = new FormData();
    formData.append('order_ref', orderRef);
    formData.append('access_token', accessToken);
    formData.append('payment_proof', file);

    return fetch(endpoint, {
      method: 'POST',
      body: formData,
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        return res.json().catch(function () { return null; }).then(function (data) {
          if (res.ok && data && data.success === true) {
            return {
              success: true,
              message: data.message || 'Bukti pembayaran berhasil dikirim.',
              order: data.order || null
            };
          }
          return {
            success: false,
            message: (data && data.message) || 'Gagal mengunggah bukti pembayaran. Silakan coba lagi.'
          };
        });
      })
      .catch(function () {
        return {
          success: false,
          message: 'Gagal terhubung ke server saat mengunggah bukti pembayaran.'
        };
      });
  }

  return {
    ORDER_TYPE_LABELS: ORDER_TYPE_LABELS,
    generateOrderRef: generateOrderRef,
    formatOrderTimestamp: formatOrderTimestamp,
    saveActiveOrder: saveActiveOrder,
    getActiveOrder: getActiveOrder,
    clearActiveOrder: clearActiveOrder,
    validateOrderInput: validateOrderInput,
    computeOrderTotals: computeOrderTotals,
    submitOrderByEmail: submitOrderByEmail,
    fetchLatestOrderStatus: fetchLatestOrderStatus,
    uploadPaymentProof: uploadPaymentProof
  };
})();

document.addEventListener('DOMContentLoaded', function () {
  var checkoutGrid = document.getElementById('checkout-grid');
  var emptyState = document.getElementById('checkout-empty-state');
  var summaryItemsEl = document.getElementById('checkout-summary-items');
  var summaryCountEl = document.getElementById('checkout-total-items');
  var summarySubtotalEl = document.getElementById('checkout-subtotal-amount');
  var shippingLabelEl = document.getElementById('checkout-shipping-label');
  var shippingAmountEl = document.getElementById('checkout-shipping-amount');
  var shippingNoteEl = document.getElementById('checkout-shipping-note');
  var summaryTotalLabelEl = document.getElementById('checkout-total-label');
  var summaryTotalEl = document.getElementById('checkout-total-amount');
  var form = document.getElementById('checkout-form');

  var activeOrderShortcut = document.getElementById('active-order-shortcut');
  var shortcutOrderRefEl = document.getElementById('shortcut-order-ref');
  var btnOpenActiveOrder = document.getElementById('btn-open-active-order');

  var nameInput = document.getElementById('customer-name');
  var waInput = document.getElementById('customer-whatsapp');
  var emailInput = document.getElementById('customer-email');
  var addressGroup = document.getElementById('delivery-address-group');
  var addressInput = document.getElementById('delivery-address');
  var notesInput = document.getElementById('customer-notes');
  var submitBtn = document.getElementById('btn-submit-order');
  var submitErrorAlert = document.getElementById('checkout-submit-error');

  // Map & Distance DOM elements
  var btnGeocode = document.getElementById('btn-geocode-address');
  var btnUseGps = document.getElementById('btn-use-gps');
  var geocodeFeedback = document.getElementById('geocode-feedback');
  var geocodeResultsEl = document.getElementById('geocode-results');
  var mapContainer = document.getElementById('delivery-map');
  var distanceStatusBox = document.getElementById('delivery-distance-status');
  var distanceValueEl = document.getElementById('delivery-distance-value');
  var feeBadgeEl = document.getElementById('delivery-fee-status-badge');
  var distanceNoteEl = document.getElementById('delivery-distance-note');

  // Live Order & Payment Panel DOM elements
  var resultPanel = document.getElementById('order-confirmation-panel');
  var confirmStatusIcon = document.getElementById('confirm-status-icon');
  var confirmMainHeading = document.getElementById('confirm-main-heading');
  var resultRefEl = document.getElementById('confirm-order-ref');
  var resultTimeEl = document.getElementById('confirm-order-time');
  var btnRefreshStatus = document.getElementById('btn-refresh-order-status');
  var orderLastSyncEl = document.getElementById('order-last-sync');
  var liveOrderStatusPill = document.getElementById('live-order-status-pill');
  var liveShippingStatusPill = document.getElementById('live-shipping-status-pill');
  var livePaymentStatusPill = document.getElementById('live-payment-status-pill');
  var orderLiveBanner = document.getElementById('order-live-banner');
  var liveCustomerMeta = document.getElementById('live-customer-meta');
  var liveItemsList = document.getElementById('live-items-list');
  var liveItemsSubtotalEl = document.getElementById('live-items-subtotal');
  var liveShippingRowLabel = document.getElementById('live-shipping-row-label');
  var liveShippingAmountEl = document.getElementById('live-shipping-amount');
  var liveGrandTotalLabel = document.getElementById('live-grand-total-label');
  var liveGrandTotalEl = document.getElementById('live-grand-total');

  var paymentLockedShipping = document.getElementById('payment-locked-shipping');
  var paymentReadyArea = document.getElementById('payment-ready-area');
  var liveBankAccountsEl = document.getElementById('live-bank-accounts');
  var livePaymentInstructionsEl = document.getElementById('live-payment-instructions');
  var paymentRejectedAlert = document.getElementById('payment-rejected-alert');
  var proofForm = document.getElementById('payment-proof-form');
  var proofFileInput = document.getElementById('payment-proof-file');
  var proofFileHint = document.getElementById('proof-file-hint');
  var proofPreviewWrap = document.getElementById('proof-preview-wrap');
  var proofPreviewImg = document.getElementById('proof-preview-img');
  var proofPreviewName = document.getElementById('proof-preview-name');
  var proofFeedback = document.getElementById('proof-upload-feedback');
  var btnUploadProof = document.getElementById('btn-upload-proof');
  var paymentWaitingVerify = document.getElementById('payment-waiting-verify');
  var paymentUploadedTimeText = document.getElementById('payment-uploaded-time-text');
  var paymentVerifiedBox = document.getElementById('payment-verified-box');
  var paymentVerifiedTimeText = document.getElementById('payment-verified-time-text');
  var btnStartNewOrder = document.getElementById('btn-start-new-order');

  if (!checkoutGrid || !form) return;

  var deliveryState = {
    coords: null,
    distanceKm: null,
    method: 'unverified',
    evaluation: window.SenjaDelivery ? window.SenjaDelivery.evaluateDeliveryFee(null) : null
  };

  var leafletMap = null;
  var customerMarker = null;
  var isViewingLiveOrder = false;
  var currentLiveOrder = null;
  var pollTimerId = null;
  var activeIdempotencyKey = '';
  var activeOrderRef = '';

  function resetSubmissionToken() {
    activeIdempotencyKey = 'IDEMP-' + Date.now() + '-' + Math.floor(100000 + Math.random() * 900000);
    activeOrderRef = window.SenjaOrderHelper.generateOrderRef();
  }
  resetSubmissionToken();

  function getSelectedOrderType() {
    var checked = form.querySelector('input[name="order_type"]:checked');
    return checked ? checked.value : '';
  }

  function showSubmitError(message) {
    if (!submitErrorAlert) return;
    if (!message) {
      submitErrorAlert.style.display = 'none';
      submitErrorAlert.textContent = '';
      return;
    }
    submitErrorAlert.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span></span>';
    submitErrorAlert.querySelector('span').textContent = message;
    submitErrorAlert.style.display = 'flex';
    submitErrorAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function showProofFeedback(message, type) {
    if (!proofFeedback) return;
    if (!message) {
      proofFeedback.style.display = 'none';
      proofFeedback.textContent = '';
      return;
    }
    proofFeedback.className = 'proof-upload-feedback ' + (type || 'info');
    proofFeedback.textContent = message;
    proofFeedback.style.display = 'block';
  }

  function showGeocodeFeedback(message, isError) {
    if (!geocodeFeedback) return;
    if (!message) {
      geocodeFeedback.style.display = 'none';
      geocodeFeedback.textContent = '';
      return;
    }
    geocodeFeedback.textContent = message;
    geocodeFeedback.className = 'geocode-feedback ' + (isError ? 'is-error' : 'is-info');
    geocodeFeedback.style.display = 'block';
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
      email: emailInput,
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
    ['cart', 'name', 'whatsapp', 'email', 'orderType', 'address'].forEach(clearFieldError);
    showSubmitError('');
  }

  function stopPolling() {
    if (pollTimerId) {
      clearInterval(pollTimerId);
      pollTimerId = null;
    }
  }

  function shouldPollOrder(order) {
    if (!order) return false;
    if (order.orderStatus === 'dibatalkan' || order.orderStatus === 'selesai') return false;
    return order.shippingStatus === 'pending_confirmation' || order.paymentStatus === 'waiting_verification';
  }

  function startPollingIfNeeded(order) {
    stopPolling();
    if (!shouldPollOrder(order)) return;

    var intervalMs = (window.SENJA_CONFIG && window.SENJA_CONFIG.email && window.SENJA_CONFIG.email.pollIntervalMs) || 10000;
    pollTimerId = setInterval(function () {
      if (!currentLiveOrder || !currentLiveOrder.orderRef || !currentLiveOrder.accessToken) {
        stopPolling();
        return;
      }
      refreshLiveOrderStatus(true);
    }, intervalMs);
  }

  function renderLiveOrderPanel(order, highlightTransitionMessage) {
    if (!order || !resultPanel) return;

    var prevOrder = currentLiveOrder;
    currentLiveOrder = order;
    isViewingLiveOrder = true;

    if (order.orderRef && order.accessToken) {
      window.SenjaOrderHelper.saveActiveOrder(order.orderRef, order.accessToken);
      try {
        var newUrl = 'checkout.html?ref=' + encodeURIComponent(order.orderRef) + '&token=' + encodeURIComponent(order.accessToken);
        if (window.location.search !== ('?ref=' + encodeURIComponent(order.orderRef) + '&token=' + encodeURIComponent(order.accessToken))) {
          window.history.replaceState(null, '', newUrl);
        }
      } catch (e) {
        // Abaikan bila history API terbatas
      }
    }

    if (activeOrderShortcut) activeOrderShortcut.style.display = 'none';
    if (checkoutGrid) checkoutGrid.style.display = 'none';
    if (emptyState) emptyState.style.display = 'none';
    resultPanel.style.display = 'block';

    var fmt = window.SenjaCart.formatRupiah;
    var isShippingPending = order.shippingStatus === 'pending_confirmation';
    var payStatus = order.paymentStatus || (isShippingPending ? 'waiting_shipping_confirmation' : 'unpaid');

    if (resultRefEl) resultRefEl.textContent = order.orderRef;
    if (resultTimeEl) resultTimeEl.textContent = order.timestamp || '-';
    if (orderLastSyncEl) {
      var nowStr = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
      orderLastSyncEl.textContent = 'Sinkron terakhir: ' + nowStr + ' WIB';
    }

    // Header title & icon sesuai tahap workflow saat ini
    if (payStatus === 'verified') {
      if (confirmMainHeading) confirmMainHeading.textContent = 'Pembayaran Terverifikasi — Pesanan Diproses';
      if (confirmStatusIcon) {
        confirmStatusIcon.className = 'confirm-icon confirm-icon-email';
        confirmStatusIcon.innerHTML = '<i class="fas fa-check-double"></i>';
      }
    } else if (payStatus === 'waiting_verification') {
      if (confirmMainHeading) confirmMainHeading.textContent = 'Bukti Pembayaran Terkirim — Menunggu Verifikasi';
      if (confirmStatusIcon) {
        confirmStatusIcon.className = 'confirm-icon confirm-icon-info';
        confirmStatusIcon.innerHTML = '<i class="fas fa-hourglass-half"></i>';
      }
    } else if (isShippingPending) {
      if (confirmMainHeading) confirmMainHeading.textContent = 'Pesanan Terkirim — Menunggu Konfirmasi Ongkos Kirim';
      if (confirmStatusIcon) {
        confirmStatusIcon.className = 'confirm-icon confirm-icon-warning';
        confirmStatusIcon.innerHTML = '<i class="fas fa-truck"></i>';
      }
    } else {
      if (confirmMainHeading) confirmMainHeading.textContent = 'Siap Melanjutkan Pembayaran';
      if (confirmStatusIcon) {
        confirmStatusIcon.className = 'confirm-icon confirm-icon-email';
        confirmStatusIcon.innerHTML = '<i class="fas fa-wallet"></i>';
      }
    }

    // Status Pills
    if (liveOrderStatusPill) {
      liveOrderStatusPill.textContent = 'Status: ' + (order.orderStatusLabel || order.orderStatus);
      liveOrderStatusPill.className = 'status-pill ' + (payStatus === 'verified' ? 'pill-success' : (isShippingPending ? 'pill-warning' : 'pill-info'));
    }
    if (liveShippingStatusPill) {
      liveShippingStatusPill.textContent = 'Ongkir: ' + (order.shippingStatusLabel || order.shippingStatus);
      liveShippingStatusPill.className = 'status-pill ' + (isShippingPending ? 'pill-warning' : 'pill-success');
    }
    if (livePaymentStatusPill) {
      livePaymentStatusPill.textContent = 'Pembayaran: ' + (order.paymentStatusLabel || payStatus);
      livePaymentStatusPill.className = 'status-pill ' + (
        payStatus === 'verified' ? 'pill-success' :
        payStatus === 'rejected' ? 'pill-danger' :
        payStatus === 'waiting_verification' ? 'pill-info' : 'pill-warning'
      );
    }

    // Deteksi transisi status otomatis untuk notifikasi pelanggan
    var autoTransitionMsg = highlightTransitionMessage || '';
    if (!autoTransitionMsg && prevOrder && prevOrder.orderRef === order.orderRef) {
      if (prevOrder.shippingStatus === 'pending_confirmation' && order.shippingStatus !== 'pending_confirmation') {
        autoTransitionMsg = 'Pembaruan otomatis: Admin telah mengonfirmasi ongkos kirim sebesar ' + fmt(order.shippingFee || 0) + '! Total pembayaran akhir Anda adalah ' + fmt(order.grandTotal) + '. Silakan lanjutkan pembayaran di bawah ini.';
      } else if (prevOrder.paymentStatus !== 'verified' && payStatus === 'verified') {
        autoTransitionMsg = 'Pembaruan otomatis: Pembayaran Anda telah diverifikasi dan disetujui oleh Admin!';
      } else if (prevOrder.paymentStatus !== 'rejected' && payStatus === 'rejected') {
        autoTransitionMsg = 'Pembaruan otomatis: Bukti pembayaran ditolak oleh Admin. Silakan periksa alasan dan unggah ulang bukti transfer.';
      }
    }

    // Live Banner
    if (orderLiveBanner) {
      if (autoTransitionMsg) {
        orderLiveBanner.className = 'order-live-banner ' + (payStatus === 'rejected' ? 'danger' : 'success');
        orderLiveBanner.innerHTML = '<i class="fas fa-bell"></i> <span></span>';
        orderLiveBanner.querySelector('span').textContent = autoTransitionMsg;
      } else if (payStatus === 'verified') {
        orderLiveBanner.className = 'order-live-banner success';
        orderLiveBanner.innerHTML = '<i class="fas fa-check-circle"></i> <span>Pembayaran Anda telah diverifikasi oleh Admin. Pesanan Anda sedang diproses sesuai antrean dapur Senja Resto &amp; Café.</span>';
      } else if (payStatus === 'waiting_verification') {
        orderLiveBanner.className = 'order-live-banner info';
        orderLiveBanner.innerHTML = '<i class="fas fa-hourglass-half"></i> <span>Bukti pembayaran Anda sudah diterima dan notifikasi telah dikirim ke Admin. Halaman ini otomatis memeriksa hasil verifikasi setiap 10 detik.</span>';
      } else if (payStatus === 'rejected') {
        orderLiveBanner.className = 'order-live-banner danger';
        orderLiveBanner.innerHTML = '<i class="fas fa-exclamation-circle"></i> <span>Bukti transfer sebelumnya ditolak Admin. Silakan unggah ulang bukti transfer yang benar di panel pembayaran.</span>';
      } else if (isShippingPending) {
        orderLiveBanner.className = 'order-live-banner warning';
        orderLiveBanner.innerHTML = '<i class="fas fa-clock"></i> <span>Pesanan Anda sudah tercatat dan dikirim ke Admin. Menunggu konfirmasi ongkos kirim — halaman ini akan <strong>otomatis diperbarui</strong> begitu Admin menyimpan ongkos kirim.</span>';
      } else {
        orderLiveBanner.className = 'order-live-banner success';
        orderLiveBanner.innerHTML = '<i class="fas fa-check-circle"></i> <span>Ongkos kirim dan total pembayaran akhir sudah tersedia! Silakan lakukan transfer manual ke rekening resmi dan unggah bukti transfer di panel sebelah kanan.</span>';
      }
    }

    // Customer Metadata
    if (liveCustomerMeta && order.customer) {
      liveCustomerMeta.innerHTML = '';
      var metaRows = [
        ['Nama Pembeli', order.customer.name],
        ['No. WhatsApp', order.customer.whatsapp],
        order.customer.email ? ['Email', order.customer.email] : null,
        ['Jenis Pesanan', order.customer.orderTypeLabel || order.customer.orderType],
        order.customer.orderType === 'delivery' ? ['Alamat Pengiriman', order.customer.address || '-'] : null,
        order.customer.orderType === 'delivery' && order.distanceKm !== null
          ? ['Jarak Pengiriman', window.SenjaDelivery ? window.SenjaDelivery.formatKm(order.distanceKm) : (order.distanceKm + ' km')]
          : null,
        order.customer.notes ? ['Catatan', order.customer.notes] : null
      ].filter(Boolean);

      metaRows.forEach(function (pair) {
        var row = document.createElement('div');
        row.className = 'live-meta-row';
        var label = document.createElement('span');
        label.textContent = pair[0] + ':';
        var val = document.createElement('strong');
        val.textContent = pair[1];
        row.appendChild(label);
        row.appendChild(val);
        liveCustomerMeta.appendChild(row);
      });
    }

    // Items list
    if (liveItemsList) {
      liveItemsList.innerHTML = '';
      (order.items || []).forEach(function (item) {
        var row = document.createElement('div');
        row.className = 'checkout-summary-item';

        var left = document.createElement('div');
        left.className = 'checkout-summary-item-info';
        var title = document.createElement('strong');
        title.textContent = item.name;
        var meta = document.createElement('span');
        meta.textContent = item.qty + ' x ' + fmt(item.unitPrice);
        left.appendChild(title);
        left.appendChild(meta);

        var right = document.createElement('div');
        right.className = 'checkout-summary-item-subtotal';
        right.textContent = fmt(item.subtotal);

        row.appendChild(left);
        row.appendChild(right);
        liveItemsList.appendChild(row);
      });
    }

    // Totals (dihitung dari data server: Total Pembayaran = Total Harga Produk + Ongkos Kirim)
    var itemsSub = Number(order.itemsSubtotal) || 0;
    var shipFee = (order.shippingFee !== null && order.shippingFee !== undefined) ? Number(order.shippingFee) : null;
    var computedGrandTotal = (!isShippingPending && shipFee !== null) ? (itemsSub + shipFee) : itemsSub;

    if (liveItemsSubtotalEl) liveItemsSubtotalEl.textContent = fmt(itemsSub);
    if (liveShippingRowLabel) {
      liveShippingRowLabel.textContent = order.shippingStatus === 'confirmed'
        ? 'Ongkos Kirim (Terkonfirmasi)'
        : (order.shippingStatus === 'fixed' ? 'Ongkos Kirim (≤ 3 km)' : 'Ongkos Kirim');
    }
    if (liveShippingAmountEl) {
      liveShippingAmountEl.textContent = isShippingPending ? 'Menunggu Konfirmasi Ongkos Kirim' : fmt(shipFee || 0);
      liveShippingAmountEl.className = isShippingPending ? 'shipping-pending-text' : 'text-success-strong';
    }
    if (liveGrandTotalLabel) {
      liveGrandTotalLabel.textContent = isShippingPending
        ? 'Total Harga Produk (Belum Termasuk Ongkir)'
        : 'Total Pembayaran Akhir';
    }
    if (liveGrandTotalEl) {
      liveGrandTotalEl.textContent = fmt(computedGrandTotal);
    }

    // Payment Panel State
    if (isShippingPending) {
      if (paymentLockedShipping) paymentLockedShipping.style.display = 'flex';
      if (paymentReadyArea) paymentReadyArea.style.display = 'none';
    } else {
      if (paymentLockedShipping) paymentLockedShipping.style.display = 'none';
      if (paymentReadyArea) paymentReadyArea.style.display = 'block';

      // Bank accounts
      if (liveBankAccountsEl) {
        liveBankAccountsEl.innerHTML = '';
        var accounts = (order.paymentInfo && Array.isArray(order.paymentInfo.bankAccounts)) ? order.paymentInfo.bankAccounts : [];
        accounts.forEach(function (acc) {
          var card = document.createElement('div');
          card.className = 'bank-account-item';

          var info = document.createElement('div');
          var bankName = document.createElement('strong');
          bankName.textContent = acc.bank_name || 'Transfer Bank';
          var accNum = document.createElement('div');
          accNum.className = 'bank-account-number';
          accNum.textContent = acc.account_number || '-';
          var accHolder = document.createElement('small');
          accHolder.textContent = 'a.n. ' + (acc.account_holder || 'Senja Resto & Café');

          info.appendChild(bankName);
          info.appendChild(accNum);
          info.appendChild(accHolder);

          var copyBtn = document.createElement('button');
          copyBtn.type = 'button';
          copyBtn.className = 'btn btn-outline-dark btn-sm copy-acc-btn';
          copyBtn.innerHTML = '<i class="fas fa-copy"></i> Salin';
          copyBtn.addEventListener('click', function () {
            if (navigator.clipboard && acc.account_number) {
              navigator.clipboard.writeText(acc.account_number).then(function () {
                copyBtn.innerHTML = '<i class="fas fa-check"></i> Tersalin';
                setTimeout(function () {
                  copyBtn.innerHTML = '<i class="fas fa-copy"></i> Salin';
                }, 1500);
              }).catch(function () {});
            }
          });

          card.appendChild(info);
          card.appendChild(copyBtn);
          liveBankAccountsEl.appendChild(card);
        });
      }

      if (livePaymentInstructionsEl) {
        livePaymentInstructionsEl.textContent = (order.paymentInfo && order.paymentInfo.instructions)
          || 'Silakan transfer sesuai Total Pembayaran Akhir lalu unggah bukti transfer di bawah ini.';
      }

      if (proofFileHint && order.paymentInfo && order.paymentInfo.maxProofSizeMb) {
        proofFileHint.textContent = 'Format yang diterima: JPG, PNG, WEBP, atau PDF (maksimal ' + order.paymentInfo.maxProofSizeMb + ' MB).';
      }

      // Rejection alert
      if (paymentRejectedAlert) {
        if (payStatus === 'rejected' && order.paymentRejectionReason) {
          paymentRejectedAlert.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span></span>';
          paymentRejectedAlert.querySelector('span').textContent = 'Bukti sebelumnya ditolak Admin: ' + order.paymentRejectionReason;
          paymentRejectedAlert.style.display = 'flex';
        } else {
          paymentRejectedAlert.style.display = 'none';
        }
      }

      if (proofForm) {
        proofForm.style.display = order.canUploadPaymentProof ? 'block' : 'none';
      }

      if (paymentWaitingVerify) {
        paymentWaitingVerify.style.display = payStatus === 'waiting_verification' ? 'flex' : 'none';
        if (paymentUploadedTimeText && order.paymentProofUploadedAt) {
          paymentUploadedTimeText.textContent = 'Bukti transfer diunggah pada ' + order.paymentProofUploadedAt + '. Halaman ini otomatis diperbarui setelah Admin menyetujui pembayaran Anda.';
        }
      }

      if (paymentVerifiedBox) {
        paymentVerifiedBox.style.display = payStatus === 'verified' ? 'flex' : 'none';
        if (paymentVerifiedTimeText && order.paymentVerifiedAt) {
          paymentVerifiedTimeText.textContent = 'Pembayaran terverifikasi pada ' + order.paymentVerifiedAt + '. Terima kasih, pesanan Anda segera diproses!';
        }
      }
    }

    startPollingIfNeeded(order);
  }

  function refreshLiveOrderStatus(isSilent) {
    if (!currentLiveOrder || !currentLiveOrder.orderRef || !currentLiveOrder.accessToken) return;

    if (!isSilent && btnRefreshStatus) {
      btnRefreshStatus.disabled = true;
      btnRefreshStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memeriksa...';
    }

    window.SenjaOrderHelper.fetchLatestOrderStatus(currentLiveOrder.orderRef, currentLiveOrder.accessToken).then(function (res) {
      if (!isSilent && btnRefreshStatus) {
        btnRefreshStatus.disabled = false;
        btnRefreshStatus.innerHTML = '<i class="fas fa-sync-alt"></i> Cek Status Terbaru';
      }

      if (res.success && res.order) {
        renderLiveOrderPanel(res.order);
      } else if (!isSilent && orderLiveBanner) {
        orderLiveBanner.className = 'order-live-banner warning';
        orderLiveBanner.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span></span>';
        orderLiveBanner.querySelector('span').textContent = res.message || 'Gagal memeriksa status terbaru. Silakan coba lagi.';
      }
    });
  }

  function loadOrderFromRefAndToken(ref, token) {
    return window.SenjaOrderHelper.fetchLatestOrderStatus(ref, token).then(function (res) {
      if (res.success && res.order) {
        renderLiveOrderPanel(res.order);
        return true;
      }
      return false;
    });
  }

  // Delivery Map Logic
  function updateDeliveryStatusUI() {
    if (!distanceStatusBox || !window.SenjaDelivery) return;
    var evalRes = deliveryState.evaluation || window.SenjaDelivery.evaluateDeliveryFee(null);

    if (distanceValueEl) {
      if (evalRes.distanceKm !== null) {
        var methodSuffix = deliveryState.method === 'osrm_road' ? ' (jarak rute jalan)' : ' (jarak koordinat peta)';
        distanceValueEl.textContent = window.SenjaDelivery.formatKm(evalRes.distanceKm) + methodSuffix;
      } else {
        distanceValueEl.textContent = 'Belum ditentukan';
      }
    }

    if (feeBadgeEl) feeBadgeEl.textContent = evalRes.label;
    if (distanceNoteEl) distanceNoteEl.textContent = evalRes.note;
    distanceStatusBox.className = 'delivery-distance-status ' + (evalRes.status === 'fixed' ? 'fixed' : 'pending');
  }

  function setCustomerLocation(lat, lng, options) {
    var numLat = Number(lat);
    var numLng = Number(lng);
    if (isNaN(numLat) || isNaN(numLng)) return;

    deliveryState.coords = { lat: numLat, lng: numLng };

    if (leafletMap && typeof window.L !== 'undefined') {
      if (!customerMarker) {
        customerMarker = window.L.marker([numLat, numLng], { draggable: true }).addTo(leafletMap);
        customerMarker.bindPopup('<strong>Titik Pengiriman Anda</strong><br>Geser pin jika perlu.').openPopup();
        customerMarker.on('dragend', function (evt) {
          var pos = evt.target.getLatLng();
          setCustomerLocation(pos.lat, pos.lng, { panMap: false });
        });
      } else {
        customerMarker.setLatLng([numLat, numLng]);
      }

      if (!options || options.panMap !== false) {
        var cfg = window.SenjaDelivery.getDeliveryConfig();
        var bounds = window.L.latLngBounds(
          [cfg.restaurantLat, cfg.restaurantLng],
          [numLat, numLng]
        );
        leafletMap.fitBounds(bounds.pad(0.25), { maxZoom: 15 });
      }
    }

    if (distanceValueEl) distanceValueEl.textContent = 'Menghitung jarak...';

    window.SenjaDelivery.calculateRouteDistanceKm(numLat, numLng).then(function (result) {
      deliveryState.distanceKm = result.distanceKm;
      deliveryState.method = result.method;
      deliveryState.evaluation = window.SenjaDelivery.evaluateDeliveryFee(result.distanceKm);
      updateDeliveryStatusUI();
      renderOrderSummary();
    });
  }

  function initDeliveryMap() {
    if (!mapContainer || leafletMap) return;

    if (typeof window.L === 'undefined') {
      mapContainer.innerHTML = '<div class="map-fallback-notice"><i class="fas fa-map-marker-alt"></i> Peta interaktif sedang tidak tersedia. Silakan lengkapi alamat pengiriman; ongkos kirim akan dikonfirmasi oleh Admin.</div>';
      return;
    }

    var cfg = window.SenjaDelivery.getDeliveryConfig();
    leafletMap = window.L.map(mapContainer, { scrollWheelZoom: false }).setView([cfg.restaurantLat, cfg.restaurantLng], 13);

    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(leafletMap);

    var restoIcon = window.L.divIcon({
      className: 'senja-map-resto-pin',
      html: '<div class="resto-pin-inner"><i class="fas fa-utensils"></i></div>',
      iconSize: [34, 34],
      iconAnchor: [17, 17]
    });

    window.L.marker([cfg.restaurantLat, cfg.restaurantLng], { icon: restoIcon })
      .addTo(leafletMap)
      .bindPopup('<strong>Senja Resto &amp; Café</strong><br>' + cfg.restaurantAddress);

    window.L.circle([cfg.restaurantLat, cfg.restaurantLng], {
      radius: cfg.deliveryRadiusKm * 1000,
      color: '#379237',
      fillColor: '#54B435',
      fillOpacity: 0.12,
      weight: 2,
      dashArray: '6, 6'
    }).addTo(leafletMap);

    leafletMap.on('click', function (evt) {
      showGeocodeFeedback('', false);
      if (geocodeResultsEl) geocodeResultsEl.style.display = 'none';
      setCustomerLocation(evt.latlng.lat, evt.latlng.lng, { panMap: false });
    });
  }

  function toggleDeliveryAddress() {
    var isDelivery = getSelectedOrderType() === 'delivery';
    if (addressGroup) addressGroup.style.display = isDelivery ? 'block' : 'none';
    if (addressInput) {
      addressInput.required = isDelivery;
      if (!isDelivery) clearFieldError('address');
    }

    if (isDelivery) {
      initDeliveryMap();
      if (leafletMap) {
        setTimeout(function () { leafletMap.invalidateSize(); }, 120);
      }
      updateDeliveryStatusUI();
    }

    renderOrderSummary();
  }

  function renderOrderSummary() {
    if (isViewingLiveOrder) return;

    var summary = window.SenjaCart.getSummary();
    var savedActive = window.SenjaOrderHelper.getActiveOrder();

    if (summary.items.length === 0) {
      checkoutGrid.style.display = 'none';
      if (emptyState) emptyState.style.display = 'block';
      return;
    }

    if (savedActive && activeOrderShortcut && shortcutOrderRefEl) {
      shortcutOrderRefEl.textContent = savedActive.orderRef;
      activeOrderShortcut.style.display = 'flex';
    } else if (activeOrderShortcut) {
      activeOrderShortcut.style.display = 'none';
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

    var orderType = getSelectedOrderType();
    var totals = window.SenjaOrderHelper.computeOrderTotals(summary, orderType, deliveryState.evaluation);

    if (summaryCountEl) summaryCountEl.textContent = summary.totalItems + ' item';
    if (summarySubtotalEl) summarySubtotalEl.textContent = window.SenjaCart.formatRupiah(totals.itemsSubtotal);
    if (shippingLabelEl) {
      shippingLabelEl.textContent = (orderType === 'delivery' && totals.distanceKm !== null)
        ? 'Ongkos Kirim (' + window.SenjaDelivery.formatKm(totals.distanceKm) + ')'
        : 'Ongkos Kirim';
    }
    if (shippingAmountEl) {
      shippingAmountEl.textContent = totals.shippingLabel;
      shippingAmountEl.className = totals.isShippingPending ? 'shipping-pending-text' : '';
    }
    if (shippingNoteEl) {
      if (orderType === 'delivery' && totals.shippingNote) {
        shippingNoteEl.textContent = totals.shippingNote;
        shippingNoteEl.className = 'summary-shipping-note ' + (totals.isShippingPending ? 'is-pending' : 'is-fixed');
        shippingNoteEl.style.display = 'block';
      } else {
        shippingNoteEl.style.display = 'none';
      }
    }
    if (summaryTotalLabelEl) summaryTotalLabelEl.textContent = totals.totalLabel;
    if (summaryTotalEl) summaryTotalEl.textContent = window.SenjaCart.formatRupiah(totals.grandTotal);
  }

  // Event handlers
  if (btnGeocode) {
    btnGeocode.addEventListener('click', function () {
      var query = addressInput ? addressInput.value.trim() : '';
      if (query.length < 4) {
        setFieldError('address', 'Ketik alamat pengiriman terlebih dahulu sebelum mencari di peta.');
        if (addressInput) addressInput.focus();
        return;
      }

      clearFieldError('address');
      showGeocodeFeedback('Mencari lokasi alamat di peta...', false);
      if (geocodeResultsEl) geocodeResultsEl.style.display = 'none';
      btnGeocode.disabled = true;

      window.SenjaDelivery.geocodeAddress(query).then(function (results) {
        btnGeocode.disabled = false;

        if (!results || results.length === 0) {
          showGeocodeFeedback('Alamat tidak ditemukan otomatis. Silakan klik langsung lokasi Anda di peta atau gunakan tombol GPS.', true);
          return;
        }

        if (results.length === 1) {
          showGeocodeFeedback('Lokasi ditemukan: ' + results[0].displayName, false);
          setCustomerLocation(results[0].lat, results[0].lng, { panMap: true });
          return;
        }

        showGeocodeFeedback('Pilih titik lokasi yang paling sesuai di bawah ini:', false);
        if (geocodeResultsEl) {
          geocodeResultsEl.innerHTML = '';
          results.forEach(function (item) {
            var li = document.createElement('li');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'geocode-result-btn';
            btn.innerHTML = '<i class="fas fa-map-pin"></i> <span></span>';
            btn.querySelector('span').textContent = item.displayName;
            btn.addEventListener('click', function () {
              geocodeResultsEl.style.display = 'none';
              showGeocodeFeedback('Titik dipilih: ' + item.displayName, false);
              setCustomerLocation(item.lat, item.lng, { panMap: true });
            });
            li.appendChild(btn);
            geocodeResultsEl.appendChild(li);
          });
          geocodeResultsEl.style.display = 'block';
        }
      });
    });
  }

  if (btnUseGps) {
    btnUseGps.addEventListener('click', function () {
      if (!navigator.geolocation) {
        showGeocodeFeedback('Browser Anda tidak mendukung GPS otomatis. Silakan klik titik lokasi langsung di peta.', true);
        return;
      }

      showGeocodeFeedback('Mengambil titik GPS perangkat Anda...', false);
      btnUseGps.disabled = true;

      navigator.geolocation.getCurrentPosition(
        function (position) {
          btnUseGps.disabled = false;
          showGeocodeFeedback('Titik lokasi GPS berhasil ditemukan. Geser pin biru jika perlu penyesuaian.', false);
          setCustomerLocation(position.coords.latitude, position.coords.longitude, { panMap: true });
        },
        function () {
          btnUseGps.disabled = false;
          showGeocodeFeedback('Izin lokasi tidak aktif atau gagal membaca GPS. Silakan cari alamat atau klik peta.', true);
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    });
  }

  var radioInputs = form.querySelectorAll('input[name="order_type"]');
  radioInputs.forEach(function (radio) {
    radio.addEventListener('change', function () {
      toggleDeliveryAddress();
      clearFieldError('orderType');
      showSubmitError('');
    });
  });

  if (nameInput) nameInput.addEventListener('input', function () { clearFieldError('name'); });
  if (waInput) waInput.addEventListener('input', function () { clearFieldError('whatsapp'); });
  if (emailInput) emailInput.addEventListener('input', function () { clearFieldError('email'); });
  if (addressInput) addressInput.addEventListener('input', function () { clearFieldError('address'); });

  if (btnRefreshStatus) {
    btnRefreshStatus.addEventListener('click', function () {
      refreshLiveOrderStatus(false);
    });
  }

  if (btnOpenActiveOrder) {
    btnOpenActiveOrder.addEventListener('click', function () {
      var saved = window.SenjaOrderHelper.getActiveOrder();
      if (saved) {
        loadOrderFromRefAndToken(saved.orderRef, saved.accessToken);
      }
    });
  }

  if (btnStartNewOrder) {
    btnStartNewOrder.addEventListener('click', function () {
      stopPolling();
      window.SenjaOrderHelper.clearActiveOrder();
      window.location.href = 'menu.html';
    });
  }

  // Preview file bukti transfer sebelum diunggah
  if (proofFileInput) {
    proofFileInput.addEventListener('change', function () {
      showProofFeedback('', 'info');
      var file = proofFileInput.files && proofFileInput.files[0];
      if (!file) {
        if (proofPreviewWrap) proofPreviewWrap.style.display = 'none';
        return;
      }

      var maxMb = (currentLiveOrder && currentLiveOrder.paymentInfo && currentLiveOrder.paymentInfo.maxProofSizeMb) || 5;
      if (file.size > maxMb * 1024 * 1024) {
        showProofFeedback('Ukuran file melebihi batas maksimal ' + maxMb + ' MB.', 'error');
        proofFileInput.value = '';
        if (proofPreviewWrap) proofPreviewWrap.style.display = 'none';
        return;
      }

      if (proofPreviewWrap && proofPreviewName) {
        proofPreviewName.textContent = file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
        if (file.type && file.type.indexOf('image/') === 0 && proofPreviewImg) {
          var reader = new FileReader();
          reader.onload = function (ev) {
            proofPreviewImg.src = ev.target.result;
            proofPreviewImg.style.display = 'block';
          };
          reader.readAsDataURL(file);
        } else if (proofPreviewImg) {
          proofPreviewImg.style.display = 'none';
        }
        proofPreviewWrap.style.display = 'flex';
      }
    });
  }

  // Submit unggah bukti transfer
  if (proofForm) {
    proofForm.addEventListener('submit', function (event) {
      event.preventDefault();
      showProofFeedback('', 'info');

      if (!currentLiveOrder || !currentLiveOrder.orderRef || !currentLiveOrder.accessToken) {
        showProofFeedback('Data pesanan aktif tidak ditemukan. Silakan muat ulang halaman.', 'error');
        return;
      }

      var file = proofFileInput && proofFileInput.files ? proofFileInput.files[0] : null;
      if (!file) {
        showProofFeedback('Silakan pilih foto atau file PDF bukti transfer terlebih dahulu.', 'error');
        return;
      }

      var origHtml = btnUploadProof ? btnUploadProof.innerHTML : '';
      if (btnUploadProof) {
        btnUploadProof.disabled = true;
        btnUploadProof.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengunggah Bukti Pembayaran...';
      }

      window.SenjaOrderHelper.uploadPaymentProof(currentLiveOrder.orderRef, currentLiveOrder.accessToken, file)
        .then(function (res) {
          if (btnUploadProof) {
            btnUploadProof.disabled = false;
            btnUploadProof.innerHTML = origHtml;
          }

          if (!res.success) {
            showProofFeedback(res.message || 'Gagal mengunggah bukti transfer.', 'error');
            return;
          }

          if (proofFileInput) proofFileInput.value = '';
          if (proofPreviewWrap) proofPreviewWrap.style.display = 'none';

          if (res.order) {
            renderLiveOrderPanel(res.order, res.message);
          } else {
            refreshLiveOrderStatus(false);
          }
        });
    });
  }

  // Submit pesanan baru
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    clearAllErrors();

    var summary = window.SenjaCart.getSummary();
    var orderType = getSelectedOrderType();
    var validation = window.SenjaOrderHelper.validateOrderInput({
      name: nameInput ? nameInput.value : '',
      whatsapp: waInput ? waInput.value : '',
      email: emailInput ? emailInput.value : '',
      orderType: orderType,
      address: addressInput ? addressInput.value : '',
      notes: notesInput ? notesInput.value : ''
    }, summary);

    if (!validation.isValid) {
      Object.keys(validation.errors).forEach(function (key) {
        setFieldError(key, validation.errors[key]);
      });

      var firstInvalid = form.querySelector('.is-invalid');
      if (firstInvalid) firstInvalid.focus();
      return;
    }

    var totals = window.SenjaOrderHelper.computeOrderTotals(summary, orderType, deliveryState.evaluation);
    var orderData = {
      orderRef: activeOrderRef || window.SenjaOrderHelper.generateOrderRef(),
      idempotencyKey: activeIdempotencyKey,
      timestamp: window.SenjaOrderHelper.formatOrderTimestamp(new Date()),
      customer: validation.cleaned,
      summary: summary,
      totals: totals,
      deliveryCoords: orderType === 'delivery' ? deliveryState.coords : null,
      deliveryMethod: orderType === 'delivery' ? deliveryState.method : 'not_applicable'
    };

    var originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim Pesanan ke Email...';
    }

    window.SenjaOrderHelper.submitOrderByEmail(orderData).then(function (result) {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
      }

      if (!result.success) {
        // Jika pesanan tetap tersimpan di server, simpan tokennya agar pelanggan tetap bisa melacak
        if (result.serverOrder && result.serverOrder.orderRef && result.serverOrder.accessToken) {
          window.SenjaOrderHelper.saveActiveOrder(result.serverOrder.orderRef, result.serverOrder.accessToken);
        }
        showSubmitError(result.message || 'Gagal mengirim pesanan melalui email. Silakan coba lagi.');
        return;
      }

      window.SenjaCart.clearCart();

      var liveOrderPayload = result.serverOrder || {
        orderRef: orderData.orderRef,
        accessToken: '',
        timestamp: orderData.timestamp,
        customer: orderData.customer,
        items: orderData.summary.items,
        itemsSubtotal: orderData.totals.itemsSubtotal,
        distanceKm: orderData.totals.distanceKm,
        shippingStatus: orderData.totals.shippingStatus,
        shippingStatusLabel: orderData.totals.shippingLabel,
        shippingFee: orderData.totals.shippingFee,
        shippingLabel: orderData.totals.shippingLabel,
        grandTotal: orderData.totals.grandTotal,
        orderStatus: orderData.totals.isShippingPending ? 'menunggu_konfirmasi_ongkir' : 'menunggu_pembayaran',
        orderStatusLabel: orderData.totals.isShippingPending ? 'Menunggu Konfirmasi Ongkos Kirim' : 'Menunggu Pembayaran',
        paymentStatus: orderData.totals.isShippingPending ? 'waiting_shipping_confirmation' : 'unpaid',
        paymentStatusLabel: orderData.totals.isShippingPending ? 'Menunggu Konfirmasi Ongkos Kirim' : 'Menunggu Pembayaran',
        canUploadPaymentProof: !orderData.totals.isShippingPending,
        paymentInfo: { bankAccounts: [], instructions: '', maxProofSizeMb: 5 }
      };

      renderLiveOrderPanel(liveOrderPayload, result.message);
      if (resultPanel) {
        resultPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });

  window.SenjaCheckoutController = {
    setDeliveryLocation: function (lat, lng) {
      setCustomerLocation(lat, lng, { panMap: true });
    },
    getDeliveryState: function () {
      return deliveryState;
    },
    refreshOrderNow: function () {
      refreshLiveOrderStatus(false);
    }
  };

  window.addEventListener('senja:cart-updated', function () {
    if (!isViewingLiveOrder) {
      resetSubmissionToken();
      renderOrderSummary();
    }
  });

  // Inisialisasi: cek URL (?ref=...&token=...) atau pesanan aktif di localStorage
  (function bootstrapPage() {
    var params = typeof URLSearchParams !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    var urlRef = params ? (params.get('ref') || '').trim() : '';
    var urlToken = params ? (params.get('token') || '').trim() : '';

    if (urlRef && urlToken) {
      loadOrderFromRefAndToken(urlRef, urlToken).then(function (found) {
        if (!found) {
          toggleDeliveryAddress();
          renderOrderSummary();
        }
      });
      return;
    }

    var cartSummary = window.SenjaCart.getSummary();
    var savedActive = window.SenjaOrderHelper.getActiveOrder();

    if (cartSummary.items.length === 0 && savedActive) {
      loadOrderFromRefAndToken(savedActive.orderRef, savedActive.accessToken).then(function (found) {
        if (!found) {
          window.SenjaOrderHelper.clearActiveOrder();
          renderOrderSummary();
        }
      });
      return;
    }

    toggleDeliveryAddress();
    renderOrderSummary();
  })();
});

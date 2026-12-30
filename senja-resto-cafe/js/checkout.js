/* ==========================================================================
   Senja Resto & Café - Checkout, Delivery Distance & Email Order Controller
   ==========================================================================
   Mengirim rincian pesanan langsung melalui Email Admin (backend PHP/SMTP).
   Pengiriman pesanan diproses melalui endpoint server email tanpa ketergantungan WhatsApp.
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

  function buildOrderSummaryText(orderData) {
    var restoName = (window.SENJA_CONFIG && window.SENJA_CONFIG.restaurant && window.SENJA_CONFIG.restaurant.name) || 'Senja Resto & Café';
    var fmt = window.SenjaCart.formatRupiah;
    var totals = orderData.totals;
    var lines = [];

    lines.push('PESANAN ONLINE - ' + restoName.toUpperCase());
    lines.push('No. Referensi: ' + orderData.orderRef);
    lines.push('Tanggal & Waktu: ' + orderData.timestamp);
    lines.push('----------------------------------------');
    lines.push('Nama Pelanggan: ' + orderData.customer.name);
    lines.push('No. WhatsApp: ' + orderData.customer.whatsapp);
    if (orderData.customer.email) {
      lines.push('Email Pembeli: ' + orderData.customer.email);
    }
    lines.push('Jenis Pesanan: ' + orderData.customer.orderTypeLabel);

    if (orderData.customer.orderType === 'delivery') {
      lines.push('Alamat Pengiriman: ' + orderData.customer.address);
      if (totals.distanceKm !== null) {
        lines.push('Estimasi Jarak: ' + window.SenjaDelivery.formatKm(totals.distanceKm));
      } else {
        lines.push('Estimasi Jarak: Belum diverifikasi di peta');
      }
    }

    lines.push('Catatan: ' + (orderData.customer.notes || '-'));
    lines.push('----------------------------------------');
    lines.push('RINCIAN PRODUK:');

    orderData.summary.items.forEach(function (item, idx) {
      lines.push(
        (idx + 1) + '. ' + item.name +
        ' (' + item.qty + ' x ' + fmt(item.price) + ') = ' + fmt(item.subtotal)
      );
    });

    lines.push('----------------------------------------');
    lines.push('Total Harga Produk: ' + fmt(totals.itemsSubtotal));
    lines.push('Ongkos Kirim: ' + totals.shippingLabel);

    if (totals.isShippingPending) {
      lines.push('Total Pesanan: ' + fmt(totals.itemsSubtotal) + ' (Belum termasuk ongkos kirim)');
      lines.push('Keterangan: Ongkos kirim akan dikonfirmasi Admin setelah data pesanan diterima.');
    } else {
      lines.push('Total Pesanan: ' + fmt(totals.grandTotal));
    }

    return lines.join('\n');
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
                message: data.message
              };
            }

            return {
              success: false,
              message: 'Gagal mengirim pesanan ke email Admin (server merespons status ' + response.status + '). Silakan coba kembali beberapa saat lagi.'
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
          message: 'Tidak dapat terhubung ke server pengiriman email. Pastikan koneksi internet aktif dan layanan email server berjalan.'
        };
      });
  }

  return {
    ORDER_TYPE_LABELS: ORDER_TYPE_LABELS,
    generateOrderRef: generateOrderRef,
    formatOrderTimestamp: formatOrderTimestamp,
    validateOrderInput: validateOrderInput,
    computeOrderTotals: computeOrderTotals,
    buildOrderSummaryText: buildOrderSummaryText,
    submitOrderByEmail: submitOrderByEmail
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

  // Confirmation Panel DOM elements
  var resultPanel = document.getElementById('order-confirmation-panel');
  var resultRefEl = document.getElementById('confirm-order-ref');
  var resultTimeEl = document.getElementById('confirm-order-time');
  var resultShippingNoticeEl = document.getElementById('confirm-shipping-notice');
  var resultPreviewEl = document.getElementById('confirm-message-preview');

  if (!checkoutGrid || !form) return;

  // Delivery location state
  var deliveryState = {
    coords: null,          // { lat, lng }
    distanceKm: null,
    method: 'unverified',
    evaluation: window.SenjaDelivery ? window.SenjaDelivery.evaluateDeliveryFee(null) : null
  };

  var leafletMap = null;
  var customerMarker = null;
  var orderSubmittedSuccess = false;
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

    if (feeBadgeEl) {
      feeBadgeEl.textContent = evalRes.label;
    }

    if (distanceNoteEl) {
      distanceNoteEl.textContent = evalRes.note;
    }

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

    if (distanceValueEl) {
      distanceValueEl.textContent = 'Menghitung jarak...';
    }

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

    // Marker Restoran
    var restoIcon = window.L.divIcon({
      className: 'senja-map-resto-pin',
      html: '<div class="resto-pin-inner"><i class="fas fa-utensils"></i></div>',
      iconSize: [34, 34],
      iconAnchor: [17, 17]
    });

    window.L.marker([cfg.restaurantLat, cfg.restaurantLng], { icon: restoIcon })
      .addTo(leafletMap)
      .bindPopup('<strong>Senja Resto &amp; Café</strong><br>' + cfg.restaurantAddress);

    // Lingkaran radius 3 km
    window.L.circle([cfg.restaurantLat, cfg.restaurantLng], {
      radius: cfg.deliveryRadiusKm * 1000,
      color: '#379237',
      fillColor: '#54B435',
      fillOpacity: 0.12,
      weight: 2,
      dashArray: '6, 6'
    }).addTo(leafletMap);

    // Klik peta untuk menetapkan titik tujuan
    leafletMap.on('click', function (evt) {
      showGeocodeFeedback('', false);
      if (geocodeResultsEl) geocodeResultsEl.style.display = 'none';
      setCustomerLocation(evt.latlng.lat, evt.latlng.lng, { panMap: false });
    });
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

    if (isDelivery) {
      initDeliveryMap();
      if (leafletMap) {
        setTimeout(function () {
          leafletMap.invalidateSize();
        }, 120);
      }
      updateDeliveryStatusUI();
    }

    renderOrderSummary();
  }

  function renderOrderSummary() {
    if (orderSubmittedSuccess) return;

    var summary = window.SenjaCart.getSummary();

    if (summary.items.length === 0) {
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

    var orderType = getSelectedOrderType();
    var totals = window.SenjaOrderHelper.computeOrderTotals(summary, orderType, deliveryState.evaluation);

    if (summaryCountEl) {
      summaryCountEl.textContent = summary.totalItems + ' item';
    }
    if (summarySubtotalEl) {
      summarySubtotalEl.textContent = window.SenjaCart.formatRupiah(totals.itemsSubtotal);
    }
    if (shippingLabelEl) {
      if (orderType === 'delivery' && totals.distanceKm !== null) {
        shippingLabelEl.textContent = 'Ongkos Kirim (' + window.SenjaDelivery.formatKm(totals.distanceKm) + ')';
      } else {
        shippingLabelEl.textContent = 'Ongkos Kirim';
      }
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
    if (summaryTotalLabelEl) {
      summaryTotalLabelEl.textContent = totals.totalLabel;
    }
    if (summaryTotalEl) {
      summaryTotalEl.textContent = window.SenjaCart.formatRupiah(totals.grandTotal);
    }
  }

  // Tombol Cari Alamat di Peta (Nominatim Geocoding)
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
          showGeocodeFeedback('Alamat tidak ditemukan otomatis. Silakan klik langsung lokasi Anda di peta atau gunakan tombol GPS. Jika tidak ditandai, ongkos kirim akan dikonfirmasi Admin.', true);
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

  // Tombol Gunakan Lokasi Saya (Browser Geolocation)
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
          showGeocodeFeedback('Titik lokasi GPS berhasil ditemukan. Anda dapat menggeser pin biru jika perlu penyesuaian.', false);
          setCustomerLocation(position.coords.latitude, position.coords.longitude, { panMap: true });
        },
        function () {
          btnUseGps.disabled = false;
          showGeocodeFeedback('Izin lokasi tidak aktif atau gagal membaca GPS. Silakan cari alamat atau klik langsung titik Anda di peta.', true);
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    });
  }

  // Event listeners form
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

  // Expose helper for programmatic testing / map coordinate updates
  window.SenjaCheckoutController = {
    setDeliveryLocation: function (lat, lng) {
      setCustomerLocation(lat, lng, { panMap: true });
    },
    getDeliveryState: function () {
      return deliveryState;
    }
  };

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
      if (firstInvalid) {
        firstInvalid.focus();
      }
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
        // JANGAN menyatakan pesanan berhasil dikirim apabila email gagal
        showSubmitError(result.message || 'Gagal mengirim pesanan melalui email. Silakan coba lagi.');
        return;
      }

      // Gunakan hasil verifikasi server jika tersedia agar tampilan 100% sinkron dengan email terkirim
      if (result.serverOrder) {
        orderData.totals = {
          itemsSubtotal: result.serverOrder.itemsSubtotal,
          shippingStatus: result.serverOrder.shippingStatus,
          shippingFee: result.serverOrder.shippingFee,
          shippingLabel: result.serverOrder.shippingLabel,
          shippingNote: result.serverOrder.shippingNote || totals.shippingNote,
          distanceKm: result.serverOrder.distanceKm,
          grandTotal: result.serverOrder.grandTotal,
          totalLabel: result.serverOrder.shippingStatus === 'pending_confirmation'
            ? 'Total Harga Produk (Belum Termasuk Ongkir)'
            : 'Total Pesanan',
          isShippingPending: result.serverOrder.shippingStatus === 'pending_confirmation'
        };
      }

      orderSubmittedSuccess = true;
      window.SenjaCart.clearCart();

      if (checkoutGrid) checkoutGrid.style.display = 'none';
      if (emptyState) emptyState.style.display = 'none';

      if (resultPanel) {
        if (resultRefEl) resultRefEl.textContent = orderData.orderRef;
        if (resultTimeEl) resultTimeEl.textContent = orderData.timestamp;
        if (resultPreviewEl) resultPreviewEl.textContent = window.SenjaOrderHelper.buildOrderSummaryText(orderData);

        if (resultShippingNoticeEl) {
          if (orderData.customer.orderType === 'delivery' && orderData.totals.isShippingPending) {
            resultShippingNoticeEl.innerHTML = '<i class="fas fa-clock"></i> <strong>Status Ongkos Kirim: Menunggu Konfirmasi Ongkos Kirim.</strong> Total harga produk sebesar <strong>' + window.SenjaCart.formatRupiah(orderData.totals.itemsSubtotal) + '</strong> belum termasuk ongkos kirim. Admin akan mengonfirmasi ongkos kirim kepada Anda.';
            resultShippingNoticeEl.style.display = 'block';
          } else {
            resultShippingNoticeEl.style.display = 'none';
          }
        }

        resultPanel.style.display = 'block';
        resultPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });

  window.addEventListener('senja:cart-updated', function () {
    resetSubmissionToken();
    renderOrderSummary();
  });
  toggleDeliveryAddress();
  renderOrderSummary();
});

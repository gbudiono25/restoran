/* ==========================================================================
   Senja Resto & Café - Cart Manager & UI Sync (localStorage)
   ==========================================================================
   Mengelola keranjang belanja secara terpusat:
   - Sinkronisasi antar halaman (Menu, Cart, Checkout) & antar tab browser.
   - Harga & subtotal selalu dihitung ulang dari SenjaCatalog (anti-tampering).
   - Validasi jumlah produk agar selalu bilangan bulat positif (>= 1).
   ========================================================================== */

window.SenjaCart = (function () {
  function getStorageKey() {
    return (window.SENJA_CONFIG && window.SENJA_CONFIG.cart && window.SENJA_CONFIG.cart.storageKey) || 'senja_resto_cart_v1';
  }

  function getMaxQty() {
    return (window.SENJA_CONFIG && window.SENJA_CONFIG.cart && window.SENJA_CONFIG.cart.maxQtyPerItem) || 99;
  }

  function sanitizeQty(qty) {
    var parsed = parseInt(qty, 10);
    if (isNaN(parsed) || parsed < 1) {
      return 1;
    }
    var maxQty = getMaxQty();
    return parsed > maxQty ? maxQty : parsed;
  }

  function readRawCart() {
    try {
      var raw = window.localStorage.getItem(getStorageKey());
      if (!raw) return [];
      var parsed = JSON.parse(raw);
      if (!Array.isArray(parsed)) return [];

      // Validasi & deduplikasi berdasarkan katalog resmi
      var merged = new Map();
      parsed.forEach(function (entry) {
        if (!entry || typeof entry.id !== 'string') return;
        var product = window.SenjaCatalog ? window.SenjaCatalog.getById(entry.id) : null;
        if (!product) return;

        var qty = parseInt(entry.qty, 10);
        if (isNaN(qty) || qty < 1) return;

        var prev = merged.get(product.id) || 0;
        var next = Math.min(prev + qty, getMaxQty());
        merged.set(product.id, next);
      });

      var cleaned = [];
      merged.forEach(function (qty, id) {
        cleaned.push({ id: id, qty: qty });
      });
      return cleaned;
    } catch (err) {
      return [];
    }
  }

  function writeRawCart(items) {
    try {
      window.localStorage.setItem(getStorageKey(), JSON.stringify(items));
    } catch (err) {
      // Abaikan error penyimpanan tanpa menampilkan error teknis ke pelanggan
    }
    updateCartBadges();
    window.dispatchEvent(new CustomEvent('senja:cart-updated', { detail: getSummary() }));
  }

  function getSummary() {
    var rawItems = readRawCart();
    var items = [];
    var totalItems = 0;
    var totalAmount = 0;

    rawItems.forEach(function (entry) {
      var product = window.SenjaCatalog ? window.SenjaCatalog.getById(entry.id) : null;
      if (!product) return;

      var qty = sanitizeQty(entry.qty);
      var unitPrice = product.price;
      var subtotal = unitPrice * qty;

      items.push({
        id: product.id,
        name: product.name,
        category: product.category,
        categoryLabel: product.categoryLabel,
        price: unitPrice,
        image: product.image,
        qty: qty,
        subtotal: subtotal
      });

      totalItems += qty;
      totalAmount += subtotal;
    });

    return {
      items: items,
      totalItems: totalItems,
      totalAmount: totalAmount
    };
  }

  function addItem(productId, qtyToAdd) {
    var product = window.SenjaCatalog ? window.SenjaCatalog.getById(productId) : null;
    if (!product) return null;

    var increment = sanitizeQty(qtyToAdd === undefined ? 1 : qtyToAdd);
    var items = readRawCart();
    var found = items.find(function (item) { return item.id === product.id; });

    if (found) {
      found.qty = Math.min(found.qty + increment, getMaxQty());
    } else {
      items.push({ id: product.id, qty: increment });
    }

    writeRawCart(items);
    return product;
  }

  function updateQuantity(productId, newQty) {
    var product = window.SenjaCatalog ? window.SenjaCatalog.getById(productId) : null;
    if (!product) return false;

    var parsed = parseInt(newQty, 10);
    if (isNaN(parsed) || parsed < 1) {
      parsed = 1;
    }
    if (parsed > getMaxQty()) {
      parsed = getMaxQty();
    }

    var items = readRawCart();
    var found = items.find(function (item) { return item.id === product.id; });
    if (!found) return false;

    found.qty = parsed;
    writeRawCart(items);
    return true;
  }

  function incrementItem(productId) {
    var items = readRawCart();
    var found = items.find(function (item) { return item.id === productId; });
    if (!found) return false;

    found.qty = Math.min(found.qty + 1, getMaxQty());
    writeRawCart(items);
    return true;
  }

  function decrementItem(productId) {
    var items = readRawCart();
    var found = items.find(function (item) { return item.id === productId; });
    if (!found) return false;

    if (found.qty > 1) {
      found.qty -= 1;
      writeRawCart(items);
      return true;
    }
    return false;
  }

  function removeItem(productId) {
    var items = readRawCart();
    var filtered = items.filter(function (item) { return item.id !== productId; });
    writeRawCart(filtered);
    return true;
  }

  function clearCart() {
    writeRawCart([]);
  }

  function formatRupiah(amount) {
    var num = Number(amount);
    if (isNaN(num) || num < 0) num = 0;
    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
  }

  function updateCartBadges() {
    var summary = getSummary();
    var badges = document.querySelectorAll('[data-cart-count]');
    badges.forEach(function (badge) {
      badge.textContent = String(summary.totalItems);
      if (summary.totalItems > 0) {
        badge.classList.add('has-items');
      } else {
        badge.classList.remove('has-items');
      }
    });

    var floatingBar = document.getElementById('floating-cart-bar');
    if (floatingBar) {
      var barCount = floatingBar.querySelector('[data-floating-count]');
      var barTotal = floatingBar.querySelector('[data-floating-total]');
      if (barCount) barCount.textContent = summary.totalItems + ' item';
      if (barTotal) barTotal.textContent = formatRupiah(summary.totalAmount);
      floatingBar.classList.toggle('visible', summary.totalItems > 0);
    }
  }

  var toastTimer = null;

  function showToast(title, subtitle) {
    var container = document.getElementById('senja-toast');
    if (!container) {
      container = document.createElement('div');
      container.id = 'senja-toast';
      container.className = 'senja-toast';
      container.setAttribute('role', 'status');
      container.setAttribute('aria-live', 'polite');
      document.body.appendChild(container);
    }

    container.innerHTML = '';

    var iconWrap = document.createElement('div');
    iconWrap.className = 'senja-toast-icon';
    iconWrap.innerHTML = '<i class="fas fa-check-circle"></i>';

    var textWrap = document.createElement('div');
    textWrap.className = 'senja-toast-text';

    var titleEl = document.createElement('strong');
    titleEl.textContent = title;
    textWrap.appendChild(titleEl);

    if (subtitle) {
      var subEl = document.createElement('span');
      subEl.textContent = subtitle;
      textWrap.appendChild(subEl);
    }

    var actionLink = document.createElement('a');
    actionLink.href = 'cart.html';
    actionLink.className = 'senja-toast-link';
    actionLink.textContent = 'Lihat Keranjang';

    container.appendChild(iconWrap);
    container.appendChild(textWrap);
    container.appendChild(actionLink);

    container.classList.add('show');

    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      container.classList.remove('show');
    }, 3200);
  }

  // Sinkronkan antar tab browser ketika localStorage berubah
  window.addEventListener('storage', function (event) {
    if (event.key === getStorageKey()) {
      updateCartBadges();
      window.dispatchEvent(new CustomEvent('senja:cart-updated', { detail: getSummary() }));
    }
  });

  document.addEventListener('DOMContentLoaded', function () {
    updateCartBadges();
  });

  return {
    getSummary: getSummary,
    addItem: addItem,
    updateQuantity: updateQuantity,
    incrementItem: incrementItem,
    decrementItem: decrementItem,
    removeItem: removeItem,
    clearCart: clearCart,
    formatRupiah: formatRupiah,
    updateCartBadges: updateCartBadges,
    showToast: showToast
  };
})();

/* ==========================================================================
   Senja Resto & Café - Interactive Script
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {
  // 1. Mobile Menu Toggle
  var mobileToggle = document.getElementById('mobile-toggle');
  var navMenu = document.getElementById('nav-menu');

  if (mobileToggle && navMenu) {
    mobileToggle.addEventListener('click', function () {
      navMenu.classList.toggle('active');
      var icon = mobileToggle.querySelector('i');
      if (icon) {
        icon.className = navMenu.classList.contains('active') ? 'fas fa-times' : 'fas fa-bars';
      }
    });

    navMenu.querySelectorAll('.nav-link').forEach(function (link) {
      link.addEventListener('click', function () {
        navMenu.classList.remove('active');
        var icon = mobileToggle.querySelector('i');
        if (icon) icon.className = 'fas fa-bars';
      });
    });
  }

  // 2. Menu Category Filtering + Live Search (bekerja bersama secara sinkron)
  var filterBtns = document.querySelectorAll('.filter-btn');
  var searchInput = document.getElementById('menu-search');
  var menuContainer = document.getElementById('menu-container');
  var menuCards = menuContainer ? menuContainer.querySelectorAll('.menu-card') : document.querySelectorAll('.menu-card');
  var emptySearchMsg = document.getElementById('menu-empty-search');
  var activeCategory = 'all';

  function applyMenuFilters() {
    if (!menuCards || menuCards.length === 0) return;

    var searchTerm = searchInput ? searchInput.value.toLowerCase().trim() : '';
    var visibleCount = 0;

    menuCards.forEach(function (card) {
      var category = card.getAttribute('data-category') || '';
      var titleEl = card.querySelector('.menu-card-title');
      var descEl = card.querySelector('.menu-card-desc');
      var catEl = card.querySelector('.menu-card-category');

      var title = titleEl ? titleEl.textContent.toLowerCase() : '';
      var desc = descEl ? descEl.textContent.toLowerCase() : '';
      var catText = catEl ? catEl.textContent.toLowerCase() : '';

      var matchesCategory = activeCategory === 'all' || category === activeCategory;
      var matchesSearch = !searchTerm || title.includes(searchTerm) || desc.includes(searchTerm) || catText.includes(searchTerm);

      if (matchesCategory && matchesSearch) {
        card.style.display = 'flex';
        visibleCount += 1;
      } else {
        card.style.display = 'none';
      }
    });

    if (emptySearchMsg) {
      emptySearchMsg.style.display = visibleCount === 0 ? 'block' : 'none';
    }
  }

  if (filterBtns.length > 0 && menuCards.length > 0) {
    filterBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        filterBtns.forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        activeCategory = btn.getAttribute('data-filter') || 'all';
        applyMenuFilters();
      });
    });
  }

  if (searchInput && menuCards.length > 0) {
    searchInput.addEventListener('input', applyMenuFilters);
  }

  // 3. Tombol Tambah ke Keranjang (sinkron dengan SenjaCart & SenjaCatalog)
  var addToCartButtons = document.querySelectorAll('.btn-add-to-cart[data-product-id]');
  if (addToCartButtons.length > 0 && window.SenjaCart) {
    addToCartButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var productId = btn.getAttribute('data-product-id');
        var addedProduct = window.SenjaCart.addItem(productId, 1);
        if (!addedProduct) return;

        var summary = window.SenjaCart.getSummary();
        window.SenjaCart.showToast(
          addedProduct.name + ' ditambahkan',
          'Total ' + summary.totalItems + ' item di keranjang (' + window.SenjaCart.formatRupiah(summary.totalAmount) + ')'
        );

        // Umpan balik visual singkat pada tombol
        var originalHtml = btn.getAttribute('data-original-html') || btn.innerHTML;
        if (!btn.getAttribute('data-original-html')) {
          btn.setAttribute('data-original-html', originalHtml);
        }
        btn.classList.add('added');
        btn.innerHTML = '<i class="fas fa-check"></i> Ditambahkan';

        clearTimeout(btn._resetTimer);
        btn._resetTimer = setTimeout(function () {
          btn.classList.remove('added');
          btn.innerHTML = originalHtml;
        }, 1200);
      });
    });
  }

  // 4. Sinkronisasi tampilan nomor WhatsApp Admin di halaman Contact
  var contactWaDisplay = document.getElementById('contact-wa-display');
  if (contactWaDisplay && window.SENJA_CONFIG && window.SENJA_CONFIG.contact) {
    contactWaDisplay.textContent = window.SENJA_CONFIG.contact.whatsappDisplay || window.SENJA_CONFIG.contact.reservationWhatsapp;
  }

  // 5. WhatsApp Reservation Form Handler (Contact Page - Reservasi Meja)
  var reservationForm = document.getElementById('reservation-form');
  if (reservationForm) {
    reservationForm.addEventListener('submit', function (e) {
      e.preventDefault();

      var name = (document.getElementById('res-name') || {}).value || '';
      var phone = (document.getElementById('res-phone') || {}).value || '';
      var date = (document.getElementById('res-date') || {}).value || '';
      var time = (document.getElementById('res-time') || {}).value || '';
      var guests = (document.getElementById('res-guests') || {}).value || '2';
      var notes = (document.getElementById('res-notes') || {}).value || '';

      var adminNumber = (window.SENJA_CONFIG && window.SENJA_CONFIG.contact && window.SENJA_CONFIG.contact.reservationWhatsapp) || '';
      if (!adminNumber) return;

      var lines = [
        '*RESERVASI MEJA - SENJA RESTO & CAFÉ*',
        'Nama: ' + name.trim(),
        'No. WhatsApp: ' + phone.trim(),
        'Tanggal: ' + date,
        'Jam Kedatangan: ' + time,
        'Jumlah Tamu: ' + guests + ' orang',
        'Catatan: ' + (notes.trim() || '-')
      ];

      var waUrl = 'https://wa.me/' + adminNumber.replace(/[^0-9]/g, '') + '?text=' + encodeURIComponent(lines.join('\n'));
      window.open(waUrl, '_blank', 'noopener,noreferrer');
    });
  }
});

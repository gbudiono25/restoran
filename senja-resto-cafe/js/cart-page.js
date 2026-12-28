/* ==========================================================================
   Senja Resto & Café - Cart Page Controller (cart.html)
   ========================================================================== */

document.addEventListener('DOMContentLoaded', function () {
  var cartContent = document.getElementById('cart-content');
  var emptyState = document.getElementById('cart-empty-state');
  var cartItemsList = document.getElementById('cart-items-list');
  var totalItemsEl = document.getElementById('cart-total-items');
  var totalAmountEl = document.getElementById('cart-total-amount');
  var clearBtn = document.getElementById('btn-clear-cart');

  if (!cartContent || !emptyState || !cartItemsList) return;

  function renderCart() {
    var summary = window.SenjaCart.getSummary();

    if (summary.items.length === 0) {
      cartContent.style.display = 'none';
      emptyState.style.display = 'block';
      return;
    }

    emptyState.style.display = 'none';
    cartContent.style.display = 'grid';

    cartItemsList.innerHTML = '';

    summary.items.forEach(function (item) {
      var row = document.createElement('div');
      row.className = 'cart-item-card';
      row.setAttribute('data-product-id', item.id);

      var imgWrap = document.createElement('div');
      imgWrap.className = 'cart-item-img';
      var img = document.createElement('img');
      img.src = item.image;
      img.alt = item.name;
      img.loading = 'lazy';
      imgWrap.appendChild(img);

      var infoWrap = document.createElement('div');
      infoWrap.className = 'cart-item-info';

      var catBadge = document.createElement('span');
      catBadge.className = 'cart-item-category';
      catBadge.textContent = item.categoryLabel;

      var title = document.createElement('h3');
      title.className = 'cart-item-title';
      title.textContent = item.name;

      var unitPrice = document.createElement('p');
      unitPrice.className = 'cart-item-unit-price';
      unitPrice.textContent = 'Harga satuan: ' + window.SenjaCart.formatRupiah(item.price);

      infoWrap.appendChild(catBadge);
      infoWrap.appendChild(title);
      infoWrap.appendChild(unitPrice);

      var actionsWrap = document.createElement('div');
      actionsWrap.className = 'cart-item-actions';

      var qtyControl = document.createElement('div');
      qtyControl.className = 'qty-control';

      var minusBtn = document.createElement('button');
      minusBtn.type = 'button';
      minusBtn.className = 'qty-btn qty-minus';
      minusBtn.setAttribute('aria-label', 'Kurangi jumlah ' + item.name);
      minusBtn.innerHTML = '<i class="fas fa-minus"></i>';
      if (item.qty <= 1) {
        minusBtn.disabled = true;
      }
      minusBtn.addEventListener('click', function () {
        window.SenjaCart.decrementItem(item.id);
      });

      var qtyInput = document.createElement('input');
      qtyInput.type = 'number';
      qtyInput.className = 'qty-input';
      qtyInput.min = '1';
      qtyInput.max = String((window.SENJA_CONFIG && window.SENJA_CONFIG.cart && window.SENJA_CONFIG.cart.maxQtyPerItem) || 99);
      qtyInput.value = String(item.qty);
      qtyInput.setAttribute('aria-label', 'Jumlah ' + item.name);
      qtyInput.addEventListener('change', function () {
        var val = parseInt(qtyInput.value, 10);
        if (isNaN(val) || val < 1) {
          val = 1;
        }
        window.SenjaCart.updateQuantity(item.id, val);
      });

      var plusBtn = document.createElement('button');
      plusBtn.type = 'button';
      plusBtn.className = 'qty-btn qty-plus';
      plusBtn.setAttribute('aria-label', 'Tambah jumlah ' + item.name);
      plusBtn.innerHTML = '<i class="fas fa-plus"></i>';
      plusBtn.addEventListener('click', function () {
        window.SenjaCart.incrementItem(item.id);
      });

      qtyControl.appendChild(minusBtn);
      qtyControl.appendChild(qtyInput);
      qtyControl.appendChild(plusBtn);

      var subtotalEl = document.createElement('div');
      subtotalEl.className = 'cart-item-subtotal';
      subtotalEl.textContent = window.SenjaCart.formatRupiah(item.subtotal);

      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'cart-remove-btn';
      removeBtn.setAttribute('aria-label', 'Hapus ' + item.name);
      removeBtn.innerHTML = '<i class="fas fa-trash-alt"></i> <span>Hapus</span>';
      removeBtn.addEventListener('click', function () {
        window.SenjaCart.removeItem(item.id);
      });

      actionsWrap.appendChild(qtyControl);
      actionsWrap.appendChild(subtotalEl);
      actionsWrap.appendChild(removeBtn);

      row.appendChild(imgWrap);
      row.appendChild(infoWrap);
      row.appendChild(actionsWrap);

      cartItemsList.appendChild(row);
    });

    if (totalItemsEl) {
      totalItemsEl.textContent = summary.totalItems + ' item';
    }
    if (totalAmountEl) {
      totalAmountEl.textContent = window.SenjaCart.formatRupiah(summary.totalAmount);
    }
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      if (window.confirm('Yakin ingin mengosongkan seluruh isi keranjang?')) {
        window.SenjaCart.clearCart();
      }
    });
  }

  window.addEventListener('senja:cart-updated', renderCart);
  renderCart();
});

/* ==========================================================================
   Kanaya Resto & Café - Interactive Script
   ========================================================================== */

document.addEventListener('DOMContentLoaded', () => {
  // 1. Mobile Menu Toggle
  const mobileToggle = document.getElementById('mobile-toggle');
  const navMenu = document.getElementById('nav-menu');

  if (mobileToggle && navMenu) {
    mobileToggle.addEventListener('click', () => {
      navMenu.classList.toggle('active');
      const icon = mobileToggle.querySelector('i');
      if (icon) {
        if (navMenu.classList.contains('active')) {
          icon.className = 'fas fa-times';
        } else {
          icon.className = 'fas fa-bars';
        }
      }
    });
  }

  // 2. Menu Category Filtering
  const filterBtns = document.querySelectorAll('.filter-btn');
  const menuCards = document.querySelectorAll('.menu-card');

  if (filterBtns.length > 0 && menuCards.length > 0) {
    filterBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        // Remove active class from all buttons
        filterBtns.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        const filterValue = btn.getAttribute('data-filter');

        menuCards.forEach(card => {
          const category = card.getAttribute('data-category');
          if (filterValue === 'all' || category === filterValue) {
            card.style.display = 'flex';
          } else {
            card.style.display = 'none';
          }
        });
      });
    });
  }

  // 3. Menu Live Search
  const searchInput = document.getElementById('menu-search');

  if (searchInput && menuCards.length > 0) {
    searchInput.addEventListener('input', (e) => {
      const searchTerm = e.target.value.toLowerCase().strip ? e.target.value.toLowerCase().strip() : e.target.value.toLowerCase().trim();

      menuCards.forEach(card => {
        const title = card.querySelector('.menu-card-title').textContent.toLowerCase();
        const desc = card.querySelector('.menu-card-desc') ? card.querySelector('.menu-card-desc').textContent.toLowerCase() : '';

        if (title.includes(searchTerm) || desc.includes(searchTerm)) {
          card.style.display = 'flex';
        } else {
          card.style.display = 'none';
        }
      });
    });
  }

  // 4. WhatsApp Reservation Form Handler
  const reservationForm = document.getElementById('reservation-form');

  if (reservationForm) {
    reservationForm.addEventListener('submit', (e) => {
      e.preventDefault();

      const name = document.getElementById('res-name').value;
      const phone = document.getElementById('res-phone').value;
      const date = document.getElementById('res-date').value;
      const time = document.getElementById('res-time').value;
      const guests = document.getElementById('res-guests').value;
      const notes = document.getElementById('res-notes').value || '-';

      const waNumber = '6281231333237';
      const message = `Halo Kanaya Resto & Café, saya ingin melakukan Reservasi Meja:%0A` +
                      `👤 Nama: ${encodeURIComponent(name)}%0A` +
                      `📞 No. WA: ${encodeURIComponent(phone)}%0A` +
                      `📅 Tanggal: ${encodeURIComponent(date)}%0A` +
                      `⏰ Jam: ${encodeURIComponent(time)}%0A` +
                      `👥 Jumlah Tamu: ${encodeURIComponent(guests)} Orang%0A` +
                      `📝 Catatan: ${encodeURIComponent(notes)}`;

      window.open(`https://wa.me/${waNumber}?text=${message}`, '_blank');
    });
  }
});

/* ==========================================================================
   Senja Resto & Café - Katalog Produk (Sumber Harga & Data Resmi)
   ==========================================================================
   Semua perhitungan harga, subtotal, dan total pesanan diambil dari daftar
   produk ini (bukan dari DOM atau input pengguna) demi keamanan data.
   ========================================================================== */

window.SENJA_CATEGORIES = {
  western: 'Western & Steak',
  indonesian: 'Nusantara & Asian',
  dessert: 'Dessert & Snacks',
  beverage: 'Coffee & Drinks'
};

window.SENJA_PRODUCTS = [
  {
    id: 'sirloin-steak-aus-200g',
    name: 'Sirloin Steak (AUS) 200G',
    category: 'western',
    price: 125000,
    badge: 'Chef Selection',
    description: 'Daging sirloin pilihan Australia dengan marbling lezat, dipanggang sempurna dengan saus mushroom / blackpepper.',
    image: 'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'tenderloin-aus-tournedos',
    name: 'Tenderloin (AUS) / Tournedos',
    category: 'western',
    price: 115000,
    badge: 'Premium Steak',
    description: 'Daging tenderloin super empuk rendah lemak dipadukan dengan kentang goreng krispi & tumis sayuran segar.',
    image: 'https://images.unsplash.com/photo-1558030006-450675393462?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'lasagna-panggang',
    name: 'Lasagna Panggang',
    category: 'western',
    price: 28000,
    badge: '',
    description: 'Pasta lasagna saus bolognaise berdaging tebal disiram keju mozarella melted yang melimpah.',
    image: 'https://images.unsplash.com/photo-1574894709920-11b28e7367e3?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'beef-teriyaki-set',
    name: 'Beef Teriyaki Set',
    category: 'indonesian',
    price: 65000,
    badge: '',
    description: 'Set sajian gaya Jepang: irisan daging sapi empuk saus manis gurih khas Teriyaki lengkap dengan nasi putih & salad.',
    image: 'assets/images/menu/beef-teriyaki-set.jpg'
  },
  {
    id: 'oxtail-fried-rice',
    name: 'Oxtail Fried Rice',
    category: 'indonesian',
    price: 65000,
    badge: 'Favorite Local',
    description: 'Nasi goreng rempah harum dengan topping buntut sapi empuk gurih, telur mata sapi, emping & acar.',
    image: 'https://images.unsplash.com/photo-1603133872878-684f208fb84b?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'rib-fried-rice',
    name: 'Rib Fried Rice',
    category: 'indonesian',
    price: 65000,
    badge: '',
    description: 'Nasi goreng iga bakar bumbu meresap manis gurih lengkap dengan sambal khas Senja Resto.',
    image: 'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'mille-crepes-vanilla',
    name: 'Mille Crepes Vanilla',
    category: 'dessert',
    price: 25000,
    badge: '',
    description: 'Kue crepe berlapis cream halus aroma vanilla dan buah segar untuk pelengkap pencuci mulut.',
    image: 'assets/images/mille-crepes.jpg'
  },
  {
    id: 'pizza-senja',
    name: 'Pizza Senja',
    category: 'western',
    price: 47000,
    badge: '',
    description: 'Pizza khas Senja dengan saus keju spesial, sosis, pepperoni, jamur, dan keju melted berlimpah.',
    image: 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=600&q=80'
  },
  {
    id: 'kopi-susu-senja',
    name: 'Kopi Susu Senja',
    category: 'beverage',
    price: 26000,
    badge: '',
    description: 'Perpaduan espresso arabika segar dan susu creamy gula aren racikan barista Senja.',
    image: 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?auto=format&fit=crop&w=600&q=80'
  }
];

window.SenjaCatalog = (function () {
  const map = new Map();
  (window.SENJA_PRODUCTS || []).forEach(function (product) {
    map.set(product.id, Object.freeze({
      id: product.id,
      name: product.name,
      category: product.category,
      categoryLabel: (window.SENJA_CATEGORIES && window.SENJA_CATEGORIES[product.category]) || product.category,
      price: Number(product.price),
      badge: product.badge || '',
      description: product.description || '',
      image: product.image || ''
    }));
  });

  return {
    getAll: function () {
      return Array.from(map.values());
    },
    getById: function (id) {
      if (typeof id !== 'string') return null;
      return map.get(id) || null;
    },
    getCategoryLabel: function (categoryKey) {
      return (window.SENJA_CATEGORIES && window.SENJA_CATEGORIES[categoryKey]) || categoryKey;
    }
  };
})();

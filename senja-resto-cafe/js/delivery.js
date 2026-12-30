/* ==========================================================================
   Senja Resto & Café - Delivery Distance & Shipping Fee Calculator
   ==========================================================================
   Menghitung jarak aktual antara koordinat restoran dan lokasi tujuan
   pelanggan (menggunakan OSRM road routing + fallback Haversine koordinat).
   Tidak pernah mengasumsikan jarak berdasarkan nama kecamatan/kota.
   ========================================================================== */

window.SenjaDelivery = (function () {
  var EARTH_RADIUS_KM = 6371;

  function toRadians(deg) {
    return (deg * Math.PI) / 180;
  }

  function roundKm(value) {
    return Math.round(Number(value) * 100) / 100;
  }

  function formatKm(distanceKm) {
    if (typeof distanceKm !== 'number' || isNaN(distanceKm) || distanceKm < 0) {
      return '-';
    }
    return distanceKm.toFixed(2).replace('.', ',') + ' km';
  }

  function getDeliveryConfig() {
    var cfg = (window.SENJA_CONFIG && window.SENJA_CONFIG.delivery) || {};
    var resto = (window.SENJA_CONFIG && window.SENJA_CONFIG.restaurant) || {};
    return {
      restaurantLat: Number(resto.latitude),
      restaurantLng: Number(resto.longitude),
      restaurantAddress: resto.address || '',
      deliveryRadiusKm: typeof cfg.deliveryRadiusKm === 'number' ? cfg.deliveryRadiusKm : 3,
      deliveryFeeWithinRadius: typeof cfg.deliveryFeeWithinRadius === 'number' ? cfg.deliveryFeeWithinRadius : 30000,
      pendingFeeLabel: cfg.pendingFeeLabel || 'Menunggu Konfirmasi Ongkos Kirim',
      pendingFeeNote: cfg.pendingFeeNote || 'Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.',
      unverifiedLocationNote: cfg.unverifiedLocationNote || 'Titik lokasi pengantaran belum terverifikasi di peta. Ongkos kirim akan dikonfirmasi oleh Admin.'
    };
  }

  function calculateHaversineKm(lat1, lng1, lat2, lng2) {
    var aLat = Number(lat1);
    var aLng = Number(lng1);
    var bLat = Number(lat2);
    var bLng = Number(lng2);

    if ([aLat, aLng, bLat, bLng].some(function (n) { return isNaN(n); })) {
      return null;
    }

    var dLat = toRadians(bLat - aLat);
    var dLng = toRadians(bLng - aLng);
    var radLat1 = toRadians(aLat);
    var radLat2 = toRadians(bLat);

    var a =
      Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos(radLat1) * Math.cos(radLat2) *
      Math.sin(dLng / 2) * Math.sin(dLng / 2);

    var c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return roundKm(EARTH_RADIUS_KM * c);
  }

  function evaluateDeliveryFee(distanceKm, customConfig) {
    var cfg = customConfig || getDeliveryConfig();
    var radiusKm = typeof cfg.deliveryRadiusKm === 'number' ? cfg.deliveryRadiusKm : 3;
    var feeWithin = typeof cfg.deliveryFeeWithinRadius === 'number' ? cfg.deliveryFeeWithinRadius : 30000;
    var pendingLabel = cfg.pendingFeeLabel || 'Menunggu Konfirmasi Ongkos Kirim';

    if (distanceKm === null || distanceKm === undefined || isNaN(Number(distanceKm)) || Number(distanceKm) < 0) {
      return {
        status: 'pending_confirmation',
        withinRadius: false,
        distanceKm: null,
        fee: null,
        label: pendingLabel,
        note: cfg.unverifiedLocationNote || 'Titik lokasi pengantaran belum terverifikasi di peta. Ongkos kirim akan dikonfirmasi oleh Admin.'
      };
    }

    var rounded = roundKm(distanceKm);
    if (rounded <= radiusKm) {
      var formattedFee = window.SenjaCart ? window.SenjaCart.formatRupiah(feeWithin) : ('Rp ' + feeWithin.toLocaleString('id-ID'));
      return {
        status: 'fixed',
        withinRadius: true,
        distanceKm: rounded,
        fee: feeWithin,
        label: formattedFee,
        note: 'Jarak pengantaran ' + formatKm(rounded) + ' (≤ ' + radiusKm + ' km dari restoran). Ongkos kirim ditetapkan ' + formattedFee + '.'
      };
    }

    return {
      status: 'pending_confirmation',
      withinRadius: false,
      distanceKm: rounded,
      fee: null,
      label: pendingLabel,
      note: 'Jarak pengantaran ' + formatKm(rounded) + ' (> ' + radiusKm + ' km dari restoran). Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.'
    };
  }

  function fetchWithTimeout(url, options, timeoutMs) {
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timer = null;
    var opts = Object.assign({}, options || {});

    if (controller) {
      opts.signal = controller.signal;
      timer = setTimeout(function () {
        controller.abort();
      }, timeoutMs || 7000);
    }

    return fetch(url, opts).finally(function () {
      if (timer) clearTimeout(timer);
    });
  }

  function calculateRouteDistanceKm(destLat, destLng) {
    var cfg = getDeliveryConfig();
    var haversineKm = calculateHaversineKm(cfg.restaurantLat, cfg.restaurantLng, destLat, destLng);

    if (haversineKm === null) {
      return Promise.resolve({
        distanceKm: null,
        haversineKm: null,
        method: 'unverified'
      });
    }

    var osrmUrl =
      'https://router.project-osrm.org/route/v1/driving/' +
      encodeURIComponent(cfg.restaurantLng) + ',' + encodeURIComponent(cfg.restaurantLat) + ';' +
      encodeURIComponent(destLng) + ',' + encodeURIComponent(destLat) +
      '?overview=false';

    return fetchWithTimeout(osrmUrl, { headers: { Accept: 'application/json' } }, 6000)
      .then(function (res) {
        if (!res.ok) throw new Error('OSRM unavailable');
        return res.json();
      })
      .then(function (data) {
        if (data && Array.isArray(data.routes) && data.routes.length > 0 && typeof data.routes[0].distance === 'number') {
          var roadKm = roundKm(data.routes[0].distance / 1000);
          return {
            distanceKm: roadKm,
            haversineKm: haversineKm,
            method: 'osrm_road'
          };
        }
        return {
          distanceKm: haversineKm,
          haversineKm: haversineKm,
          method: 'haversine_coords'
        };
      })
      .catch(function () {
        return {
          distanceKm: haversineKm,
          haversineKm: haversineKm,
          method: 'haversine_coords'
        };
      });
  }

  function geocodeAddress(query) {
    var cleaned = String(query || '').trim();
    if (cleaned.length < 4) {
      return Promise.resolve([]);
    }

    var cfg = getDeliveryConfig();
    // Prioritaskan pencarian di Indonesia sekitar koordinat restoran (viewbox ±0.35 derajat)
    var minLon = (cfg.restaurantLng - 0.35).toFixed(4);
    var maxLon = (cfg.restaurantLng + 0.35).toFixed(4);
    var minLat = (cfg.restaurantLat - 0.35).toFixed(4);
    var maxLat = (cfg.restaurantLat + 0.35).toFixed(4);

    var url =
      'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&countrycodes=id' +
      '&viewbox=' + minLon + ',' + maxLat + ',' + maxLon + ',' + minLat +
      '&q=' + encodeURIComponent(cleaned);

    return fetchWithTimeout(url, { headers: { Accept: 'application/json' } }, 7000)
      .then(function (res) {
        if (!res.ok) throw new Error('Geocoding unavailable');
        return res.json();
      })
      .then(function (results) {
        if (!Array.isArray(results)) return [];
        return results
          .map(function (item) {
            return {
              lat: parseFloat(item.lat),
              lng: parseFloat(item.lon),
              displayName: item.display_name || cleaned
            };
          })
          .filter(function (item) {
            return !isNaN(item.lat) && !isNaN(item.lng);
          });
      })
      .catch(function () {
        return [];
      });
  }

  return {
    getDeliveryConfig: getDeliveryConfig,
    calculateHaversineKm: calculateHaversineKm,
    evaluateDeliveryFee: evaluateDeliveryFee,
    calculateRouteDistanceKm: calculateRouteDistanceKm,
    geocodeAddress: geocodeAddress,
    formatKm: formatKm
  };
})();

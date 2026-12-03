// PlastiLink shared behaviour (no framework).
(function () {
  'use strict';

  // Mobile sidebar toggle
  var toggles = document.querySelectorAll('[data-sidebar-toggle]');
  var sidebar = document.querySelector('.sidebar');
  var backdrop = document.querySelector('.sidebar-backdrop');
  function setOpen(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    if (backdrop) backdrop.classList.toggle('open', open);
    toggles.forEach(function (t) { t.setAttribute('aria-expanded', String(open)); });
  }
  toggles.forEach(function (t) { t.addEventListener('click', function () { setOpen(!sidebar.classList.contains('open')); }); });
  if (backdrop) backdrop.addEventListener('click', function () { setOpen(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });

  // Installable app: register the service worker (needs https, or localhost for testing). It only caches static files.
  var swMeta = document.querySelector('meta[name="pl-sw"]');
  if (swMeta && 'serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
    window.addEventListener('load', function () { navigator.serviceWorker.register(swMeta.content).catch(function () { /* optional feature */ }); });
  }

  // Show/hide password
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.querySelector(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.firstElementChild.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
  });

  // Record-a-collection form: picker search + live net weight / value preview.
  // (Convenience only. The server recalculates everything and is the source of truth.)
  var cform = document.querySelector('[data-collection-form]');
  if (cform) {
    var search = cform.querySelector('#picker_search');
    var results = cform.querySelector('#picker_results');
    var pickerId = cform.querySelector('[name=picker_id]');
    var pickerLabel = cform.querySelector('[name=picker_label]');
    var chosen = cform.querySelector('#picker_chosen');
    var timer = null;

    var hideResults = function () { results.innerHTML = ''; results.hidden = true; };
    var choose = function (p) {
      pickerId.value = p.id;
      pickerLabel.value = p.name + ' (' + p.code + ')';
      chosen.textContent = 'Selected: ' + p.name + ' (' + p.code + ') · ' + p.neighbourhood;
      chosen.hidden = false;
      search.value = '';
      hideResults();
    };
    search.addEventListener('input', function () {
      clearTimeout(timer);
      pickerId.value = '';
      chosen.hidden = true;
      var q = search.value.trim();
      if (q.length < 2) { hideResults(); return; }
      timer = setTimeout(function () {
        fetch(cform.dataset.searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            results.innerHTML = '';
            if (!d.results.length) {
              var none = document.createElement('div');
              none.className = 'list-group-item text-muted';
              none.textContent = 'No active picker found.';
              results.appendChild(none);
            }
            d.results.forEach(function (p) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'list-group-item list-group-item-action';
              b.textContent = p.name + ' · ' + p.code + ' · ' + p.neighbourhood + ' · ' + p.phone;
              b.addEventListener('click', function () { choose(p); });
              results.appendChild(b);
            });
            results.hidden = false;
          })
          .catch(function () { /* the picker ID box below still works */ });
      }, 250);
    });

    var prices = {};
    try { prices = JSON.parse(cform.dataset.prices || '{}'); } catch (e) { prices = {}; }
    var calc = cform.querySelector('#calc');
    var parseKg = function (v) {
      var m = /^(\d{1,5})(?:\.(\d{1,2}))?$/.exec((v || '').trim().replace(',', '.'));
      return m ? parseInt(m[1], 10) * 100 + parseInt(((m[2] || '') + '00').slice(0, 2), 10) : null;
    };
    var update = function () {
      var hub = cform.querySelector('[name=hub_id]').value;
      var cat = cform.querySelector('[name=plastic_category_id]').value;
      var g = parseKg(cform.querySelector('[name=gross_weight_kg]').value);
      var tRaw = cform.querySelector('[name=tare_weight_kg]').value.trim();
      var t = tRaw === '' ? 0 : parseKg(tRaw);
      var price = (prices[hub] || {})[cat];
      if (g === null || t === null || g <= t) { calc.textContent = 'Enter the weights to see the net weight and value.'; return; }
      var net = g - t;
      var text = 'Net weight: ' + (net / 100).toFixed(2).replace(/\.?0+$/, '') + ' kg';
      if (price) { text += ' · Value: UGX ' + Math.floor((net * price + 50) / 100).toLocaleString('en-US') + ' (at UGX ' + price.toLocaleString('en-US') + '/kg)'; }
      else { text += ' · No price is set for this hub and material.'; }
      calc.textContent = text;
    };
    cform.addEventListener('input', update);
    cform.addEventListener('change', update);
    update();
  }

  // Report charts: Chart.js (about 200 KB) is downloaded only when someone asks to see the chart.
  var chartBtn = document.querySelector('[data-chart-toggle]');
  if (chartBtn) {
    var panel = document.getElementById('chart-panel');
    var palette = ['#086B52', '#16A085', '#F0B44D', '#202C28'];
    var draw = function () {
      var cfg = JSON.parse(panel.dataset.chart);
      new window.Chart(panel.querySelector('canvas'), {
        type: cfg.type,
        data: {
          labels: cfg.labels,
          datasets: cfg.datasets.map(function (d, i) {
            return Object.assign({ backgroundColor: palette[i % 4], borderColor: palette[i % 4], borderWidth: cfg.type === 'line' ? 2 : 0, tension: 0.25 }, d);
          })
        },
        options: { responsive: true, plugins: { title: { display: true, text: cfg.title }, legend: { display: cfg.datasets.length > 1 } }, scales: { y: { beginAtZero: true } } }
      });
      panel.dataset.drawn = '1';
    };
    chartBtn.addEventListener('click', function () {
      if (!panel.hidden) { panel.hidden = true; chartBtn.lastChild.textContent = ' Show chart'; return; }
      panel.hidden = false;
      chartBtn.lastChild.textContent = ' Hide chart';
      if (panel.dataset.drawn) return;
      if (window.Chart) { draw(); return; }
      var s = document.createElement('script');
      s.src = chartBtn.dataset.src;
      s.onload = draw;
      document.head.appendChild(s);
    });
  }

  // Public home page: sections fade up as they scroll into view, and the header gets a shadow once you scroll.
  // Elements get their hidden starting state from this script, so with JavaScript off (or reduced motion on) everything is simply visible.
  var siteNav = document.querySelector('.site-nav');
  if (siteNav) {
    var onScroll = function () { siteNav.classList.toggle('is-scrolled', window.scrollY > 8); };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (document.querySelector('.land-hero') && !reducedMotion && 'IntersectionObserver' in window) {
    var revealRan = false;
    var revealObserver = new IntersectionObserver(function (entries) {
      revealRan = true;
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-visible'); revealObserver.unobserve(en.target); }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    document.querySelectorAll('.svc-card, .about-art, .land-checks li, .feat, .land-faq .accordion-item, .cta-band, #targets .stat-card, .dark-band h2, #targets h2').forEach(function (el, i) {
      el.classList.add('reveal');
      el.style.transitionDelay = ((i % 4) * 70) + 'ms';
      revealObserver.observe(el);
    });
    // Failsafe: if the browser never reports visibility (hidden tab, unusual renderer), show everything rather than leave it blank
    setTimeout(function () {
      if (!revealRan) document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('is-visible'); });
    }, 2500);
  }

  // Dashboard charts: <div data-dash-chart='{"type":"bar","labels":[],"datasets":[{"label":"","data":[]}]}'><canvas></canvas></div>
  // Chart.js is downloaded only when a chart scrolls near the screen.
  var dashCharts = document.querySelectorAll('[data-dash-chart]');
  if (dashCharts.length) {
    var chartSrc = null;
    var chartPromise = null;
    var loadChartJs = function () {
      if (window.Chart) return Promise.resolve();
      if (!chartPromise) {
        chartPromise = new Promise(function (resolve, reject) {
          var s = document.createElement('script');
          s.src = chartSrc;
          s.onload = resolve;
          s.onerror = reject;
          document.head.appendChild(s);
        });
      }
      return chartPromise;
    };
    var green = '#0B6B57';
    var paint = function (box) {
      if (box.dataset.drawn) return;
      box.dataset.drawn = '1';
      var cfg;
      try { cfg = JSON.parse(box.dataset.dashChart); } catch (e) { return; }
      loadChartJs().then(function () {
        var unit = cfg.unit ? ' ' + cfg.unit : '';
        new window.Chart(box.querySelector('canvas'), {
          type: cfg.type || 'bar',
          data: {
            labels: cfg.labels,
            datasets: cfg.datasets.map(function (d) {
              return Object.assign({ backgroundColor: green, borderColor: green, borderRadius: 4, maxBarThickness: 28 }, d);
            })
          },
          options: {
            indexAxis: cfg.horizontal ? 'y' : 'x',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return ' ' + c.formattedValue + unit; } } } },
            scales: {
              x: { grid: { display: !!cfg.horizontal }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: cfg.horizontal ? 6 : 8 } },
              y: { beginAtZero: true, grid: { display: !cfg.horizontal } }
            }
          }
        });
      }).catch(function () { box.classList.add('chart-failed'); });
    };
    chartSrc = (document.querySelector('script[src*="app.js"]') || {}).src;
    chartSrc = chartSrc ? chartSrc.replace(/js\/app\.js.*$/, 'vendor/chartjs/chart.umd.js') : null;
    if (chartSrc) {
      if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
          entries.forEach(function (en) { if (en.isIntersecting) { io.unobserve(en.target); paint(en.target); } });
        }, { rootMargin: '200px' });
        dashCharts.forEach(function (b) { io.observe(b); });
      } else {
        dashCharts.forEach(paint);
      }
    }
  }

  // Notification bell: a small JSON request after the page has loaded, so it never slows the page down.
  var bell = document.querySelector('[data-notify]');
  if (bell && window.fetch) {
    fetch(bell.dataset.notify, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        var badge = bell.querySelector('.notify-badge');
        var list = document.querySelector('[data-notify-list]');
        if (badge) { badge.textContent = d.total > 99 ? '99+' : String(d.total); badge.hidden = d.total === 0; }
        bell.setAttribute('aria-label', d.total === 0 ? 'Notifications: nothing waiting' : 'Notifications: ' + d.total + ' waiting');
        if (!list) return;
        list.textContent = '';
        if (!d.items.length) {
          var empty = document.createElement('li');
          empty.className = 'dropdown-item-text text-muted small py-3 text-center';
          empty.textContent = "You're all caught up.";
          list.appendChild(empty);
          return;
        }
        d.items.forEach(function (it) {
          var li = document.createElement('li');
          var a = document.createElement('a');
          a.className = 'dropdown-item d-flex gap-2 align-items-start';
          a.href = it.href;
          var n = document.createElement('span');
          n.className = 'attn-count attn-count-sm';
          n.textContent = String(it.n);
          var t = document.createElement('span');
          t.className = 'small';
          t.textContent = it.label;
          a.appendChild(n);
          a.appendChild(t);
          li.appendChild(a);
          list.appendChild(li);
        });
      })
      .catch(function () { /* the bell is optional */ });
  }

  // Maps: Leaflet (about 150 KB) and the street tiles are only fetched when someone asks for a map.
  var leafletLoading = null;
  function withLeaflet(src, css, then) {
    if (window.L) { then(); return; }
    if (!leafletLoading) {
      leafletLoading = [];
      var link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = css;
      document.head.appendChild(link);
      var s = document.createElement('script');
      s.src = src;
      s.onload = function () { leafletLoading.splice(0).forEach(function (f) { f(); }); };
      document.head.appendChild(s);
    }
    leafletLoading.push(then);
  }
  function baseLayer(el) {
    return window.L.tileLayer(el.dataset.tile, { attribution: el.dataset.attribution || '', maxZoom: 19 });
  }
  function popupNode(lines) {          // built from text nodes, never from HTML strings
    var d = document.createElement('div');
    lines.forEach(function (t, i) {
      if (i) d.appendChild(document.createElement('br'));
      var n = i === 0 ? document.createElement('strong') : document.createElement('span');
      n.textContent = t;
      d.appendChild(n);
    });
    return d;
  }
  function kg(n) { return (Math.round(n * 100) / 100).toLocaleString('en-US') + ' kg'; }

  // Landing page "Find a hub": map with hub hotspots, optional live location, nearest hub and the straight-line route.
  // The visitor's position is read in the browser only; it is never sent to PlastiLink or stored.
  var hubRoot = document.querySelector('[data-hub-map]');
  if (hubRoot) {
    var hubs = [];
    try { hubs = JSON.parse(hubRoot.dataset.hubs || '[]'); } catch (e) { hubs = []; }
    var cityCenter = [2.7746, 32.2990];
    try { cityCenter = JSON.parse(hubRoot.dataset.center) || cityCenter; } catch (e) { /* keep the default */ }
    // With no hubs yet, Gulu City centre is the reference point, so the location feature still works.
    var targets = hubs.length ? hubs : [{ id: 0, name: 'Gulu City centre', area: 'Reference point', note: '', lat: cityCenter[0], lng: cityCenter[1] }];
    var q = function (sel) { return hubRoot.querySelector(sel); };
    var cover = q('[data-map-cover]'), canvas = q('[data-map-canvas]'), loadBtn = q('[data-map-load]');
    var startBtn = q('[data-track-start]'), stopBtn = q('[data-track-stop]'), statusEl = q('[data-track-status]');
    var routeBox = q('[data-route]'), osmLink = q('[data-dir-osm]'), googleLink = q('[data-dir-google]');
    var hm = { map: null, markers: {}, user: null, accuracy: null, line: null, watch: null, pos: null, picked: null, fitted: false };

    var setStatus = function (t) { statusEl.textContent = t; };
    var haversine = function (a, b, c, d) {   // kilometres between two coordinates
      var rad = Math.PI / 180, dLat = (c - a) * rad, dLng = (d - b) * rad;
      var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a * rad) * Math.cos(c * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
      return 12742 * Math.asin(Math.sqrt(x));
    };
    var fmtDist = function (km) { return km < 1 ? (Math.round(km * 100) * 10) + ' m' : (Math.round(km * 10) / 10).toLocaleString('en-US') + ' km'; };
    var targetById = function (id) { return targets.filter(function (t) { return String(t.id) === String(id); })[0] || null; };
    var nearestTarget = function () {
      var best = null;
      targets.forEach(function (t) {
        var d = haversine(hm.pos.lat, hm.pos.lng, t.lat, t.lng);
        if (!best || d < best.km) best = { t: t, km: d };
      });
      return best;
    };
    var destination = function () {
      var near = nearestTarget();
      var chosen = hm.picked !== null ? targetById(hm.picked) : null;
      return chosen ? { t: chosen, km: haversine(hm.pos.lat, hm.pos.lng, chosen.lat, chosen.lng), chosen: true } : { t: near.t, km: near.km, chosen: false };
    };
    var pinIcon = function (extra) {
      return window.L.divIcon({ className: 'hub-pin ' + extra, html: '<span class="hub-pin-pulse"></span><span class="hub-pin-dot"></span>', iconSize: [30, 30], iconAnchor: [15, 15], popupAnchor: [0, -16] });
    };

    var render = function () {
      hubRoot.querySelectorAll('[data-hub-id]').forEach(function (b) {
        var t = targetById(b.dataset.hubId);
        var dEl = b.querySelector('[data-dist]');
        if (dEl) dEl.textContent = (hm.pos && t) ? fmtDist(haversine(hm.pos.lat, hm.pos.lng, t.lat, t.lng)) : '';
        b.classList.toggle('is-active', hm.picked !== null && String(hm.picked) === b.dataset.hubId);
      });
      if (!hm.pos) { routeBox.hidden = true; return null; }
      var dest = destination();
      var far = dest.km > 150;
      routeBox.hidden = false;
      q('[data-route-label]').textContent = dest.chosen ? 'Selected:' : 'Nearest:';
      q('[data-route-name]').textContent = dest.t.name + (hubs.length ? '' : ' (reference point)');
      q('[data-route-dist]').textContent = fmtDist(dest.km);
      var walkMin = Math.max(1, Math.round(dest.km * 1.3 / 5 * 60));
      q('[data-route-walk]').textContent = dest.km * 1.3 <= 15 ? '(about ' + walkMin + ' min on foot, estimated)' : '';
      osmLink.href = 'https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=' + hm.pos.lat.toFixed(6) + ',' + hm.pos.lng.toFixed(6) + ';' + dest.t.lat + ',' + dest.t.lng;
      googleLink.href = 'https://www.google.com/maps/dir/?api=1&destination=' + dest.t.lat + ',' + dest.t.lng + '&travelmode=driving';
      if (hm.map) {
        var path = [[hm.pos.lat, hm.pos.lng], [dest.t.lat, dest.t.lng]];
        if (far) { if (hm.line) { hm.map.removeLayer(hm.line); hm.line = null; } }
        else if (hm.line) { hm.line.setLatLngs(path); }
        else { hm.line = window.L.polyline(path, { color: '#0B6B57', weight: 4, opacity: 0.9, dashArray: '9 10' }).addTo(hm.map); }
      }
      return dest;
    };

    var buildHubMap = function () {
      hm.map = window.L.map(canvas, { scrollWheelZoom: false });   // so scrolling the page never gets trapped by the map
      baseLayer(hubRoot).addTo(hm.map);
      window.L.control.scale({ imperial: false }).addTo(hm.map);
      var pts = [];
      targets.forEach(function (t) {
        var m = window.L.marker([t.lat, t.lng], { icon: pinIcon(hubs.length ? '' : 'is-reference'), title: t.name, alt: t.name })
          .bindPopup(popupNode([t.name, t.area + (t.note ? ' · ' + t.note : ''), t.hours || '', t.phone || ''].filter(Boolean)))
          .addTo(hm.map);
        m.on('click', function () { hm.picked = t.id; render(); });
        hm.markers[t.id] = m;
        pts.push([t.lat, t.lng]);
      });
      if (pts.length > 1) { hm.map.fitBounds(pts, { padding: [50, 50], maxZoom: 15 }); } else { hm.map.setView(pts[0] || cityCenter, 14); }
      hm.map.once('click', function () { hm.map.scrollWheelZoom.enable(); });
    };
    var ensureMap = function (then) {
      if (hm.map) { then(); return; }
      loadBtn.disabled = true;
      withLeaflet(hubRoot.dataset.src, hubRoot.dataset.css, function () {
        if (!hm.map) { buildHubMap(); }
        cover.hidden = true;
        hm.map.invalidateSize();
        then();
      });
    };

    var userIcon = function () {
      return window.L.divIcon({ className: 'user-pin', html: '<span class="user-pin-pulse"></span><span class="user-pin-dot"></span>', iconSize: [24, 24], iconAnchor: [12, 12] });
    };
    var onPosition = function (p) {
      hm.pos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy || 0 };
      var ll = [hm.pos.lat, hm.pos.lng];
      if (hm.map) {
        if (!hm.user) {
          hm.user = window.L.marker(ll, { icon: userIcon(), title: 'You are here', alt: 'You are here', keyboard: false, zIndexOffset: 1000 }).addTo(hm.map).bindTooltip('You are here');
          hm.accuracy = window.L.circle(ll, { radius: hm.pos.acc, color: '#2f6fdb', weight: 1, fillOpacity: 0.08 }).addTo(hm.map);
        } else {
          hm.user.setLatLng(ll);
          hm.accuracy.setLatLng(ll).setRadius(hm.pos.acc);
        }
      }
      var dest = render();
      if (dest && dest.km > 150) {
        setStatus('Live, but you appear to be ' + fmtDist(dest.km) + ' from Gulu, so the map stays on Gulu.');
      } else {
        setStatus('Live: following your location (accurate to about ' + Math.max(1, Math.round(hm.pos.acc)) + ' m).');
        if (hm.map && dest && !hm.fitted) {
          hm.fitted = true;
          hm.map.fitBounds([ll, [dest.t.lat, dest.t.lng]], { padding: [60, 60], maxZoom: 16 });
        }
      }
    };
    var stopTracking = function (message) {
      if (hm.watch !== null) { navigator.geolocation.clearWatch(hm.watch); hm.watch = null; }
      if (hm.map) {
        [hm.user, hm.accuracy, hm.line].forEach(function (l) { if (l) hm.map.removeLayer(l); });
      }
      hm.user = hm.accuracy = hm.line = null;
      hm.pos = null;
      hm.fitted = false;
      render();
      startBtn.hidden = false;
      stopBtn.hidden = true;
      setStatus(message || 'Location sharing stopped.');
    };
    var onError = function (err) {
      var msg = err.code === 1 ? 'Location permission was blocked, so we cannot show where you are. You can still pick a hub from the list and use the road-directions buttons.'
        : err.code === 3 ? 'Finding your location took too long. Check that location is switched on, then try again.'
        : 'Your location is not available right now. Try again outdoors or with location switched on.';
      stopTracking(msg);
    };

    loadBtn.addEventListener('click', function () { ensureMap(function () {}); });
    startBtn.addEventListener('click', function () {
      if (!('geolocation' in navigator)) { setStatus('This browser cannot share its location. Pick a hub from the list instead.'); return; }
      ensureMap(function () {
        setStatus('Waiting for your permission and a position fix…');
        startBtn.hidden = true;
        stopBtn.hidden = false;
        hm.watch = navigator.geolocation.watchPosition(onPosition, onError, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 });
      });
    });
    stopBtn.addEventListener('click', function () { stopTracking(); });
    hubRoot.querySelectorAll('[data-hub-id]').forEach(function (b) {
      b.addEventListener('click', function () {
        var t = targetById(b.dataset.hubId);
        if (!t) return;
        ensureMap(function () {
          hm.picked = t.id;
          render();
          hm.map.setView([t.lat, t.lng], Math.max(hm.map.getZoom(), 15));
          if (hm.markers[t.id]) hm.markers[t.id].openPopup();
        });
      });
    });
  }

  var mapBtn = document.querySelector('[data-map-toggle]');
  if (mapBtn) {
    var box = document.getElementById('monitor-map');
    var label = mapBtn.querySelector('span');
    var built = null;
    var buildMap = function () {
      var pts = JSON.parse(box.dataset.points);
      var center = JSON.parse(box.dataset.center);
      var map = window.L.map(box.querySelector('.monitor-map-canvas'));
      baseLayer(box).addTo(map);
      var maxKg = pts.hotspots.reduce(function (m, p) { return Math.max(m, p.kg); }, 0) || 1;
      var groups = {
        hotspots: window.L.layerGroup(pts.hotspots.map(function (p) {
          return window.L.circleMarker([p.lat, p.lng], { radius: 10 + 30 * Math.sqrt(p.kg / maxKg), color: '#b3261e', fillColor: '#e8590c', fillOpacity: 0.45, weight: 2 })
            .bindPopup(popupNode([p.name, kg(p.kg) + ' recovered', p.collections + ' collections · ' + p.pickers + ' pickers']));
        })),
        hubs: window.L.layerGroup(pts.hubs.map(function (p) {
          return window.L.marker([p.lat, p.lng], { title: p.name }).bindPopup(popupNode([p.name, 'Hub (' + p.status + ')', kg(p.kg) + ' collected', kg(p.stock) + ' in stock']));
        })),
        recyclers: window.L.layerGroup(pts.recyclers.map(function (p) {
          return window.L.circleMarker([p.lat, p.lng], { radius: 8, color: '#0b3d91', fillColor: '#2f6fdb', fillOpacity: 0.9, weight: 2 }).bindPopup(popupNode([p.name, 'Recycling company']));
        }))
      };
      var all = [];
      Object.keys(groups).forEach(function (k) { groups[k].addTo(map); pts[k].forEach(function (p) { all.push([p.lat, p.lng]); }); });
      if (all.length) { map.fitBounds(all, { padding: [40, 40], maxZoom: 15 }); } else { map.setView(center, 12); }
      document.querySelectorAll('[data-layer]').forEach(function (cb) {
        cb.addEventListener('change', function () {
          var g = groups[cb.dataset.layer];
          if (g) { cb.checked ? g.addTo(map) : map.removeLayer(g); }
        });
      });
      return map;
    };
    mapBtn.addEventListener('click', function () {
      if (!box.hidden) { box.hidden = true; label.textContent = 'Show map'; return; }
      box.hidden = false;
      label.textContent = 'Hide map';
      withLeaflet(mapBtn.dataset.src, mapBtn.dataset.css, function () {
        if (!built) { built = buildMap(); }
        built.invalidateSize();
      });
    });
  }

  // Click-to-place: fills latitude/longitude inputs from a map click (hub form, neighbourhoods, recyclers)
  var pickers = {};
  document.querySelectorAll('[data-geo-pick]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var latIn = document.querySelector(btn.dataset.lat);
      var lngIn = document.querySelector(btn.dataset.lng);
      var host = document.querySelector(btn.dataset.map);
      if (!latIn || !lngIn || !host) return;
      host.hidden = false;
      withLeaflet(btn.dataset.src, btn.dataset.css, function () {
        var st = pickers[btn.dataset.map];
        if (!st) {
          var center = JSON.parse(host.dataset.center);
          st = pickers[btn.dataset.map] = { map: window.L.map(host.querySelector('.geo-picker-map')).setView(center, 12), marker: null, lat: null, lng: null };
          baseLayer(host).addTo(st.map);
          st.map.on('click', function (e) {
            st.lat.value = e.latlng.lat.toFixed(6);
            st.lng.value = e.latlng.lng.toFixed(6);
            if (st.marker) { st.marker.setLatLng(e.latlng); } else { st.marker = window.L.marker(e.latlng).addTo(st.map); }
          });
        }
        st.lat = latIn;
        st.lng = lngIn;
        st.map.invalidateSize();
        var la = parseFloat(latIn.value), lo = parseFloat(lngIn.value);
        if (isFinite(la) && isFinite(lo)) {
          if (st.marker) { st.marker.setLatLng([la, lo]); } else { st.marker = window.L.marker([la, lo]).addTo(st.map); }
          st.map.setView([la, lo], 15);
        } else if (st.marker) { st.map.removeLayer(st.marker); st.marker = null; }
      });
    });
  });

  // Confirmation prompts and printing, wired by data attributes (the Content-Security-Policy forbids inline onclick/onsubmit).
  //   <form data-confirm="Sure?">  <button data-confirm="Sure?">  <button data-print>  <form data-prevent-submit>
  // Capture phase + stopImmediatePropagation: a cancelled confirm must not trigger the "loading" spinner below.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.hasAttribute && f.hasAttribute('data-prevent-submit')) { e.preventDefault(); e.stopImmediatePropagation(); return; }
    if (f.dataset && f.dataset.confirm && !window.confirm(f.dataset.confirm)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-confirm], [data-print]') : null;
    if (!t) return;
    if (t.hasAttribute('data-print')) {
      if (navigator.userAgent.indexOf('PlastiLinkApp/') !== -1) { window.location.href = 'plastilink-print:page'; } else { window.print(); }
      return;
    }
    if (t.tagName !== 'FORM' && !window.confirm(t.dataset.confirm)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);

  // "Jump to a page" box in the top bar: pick a menu item from the list (or type its name and press Enter)
  var jump = document.querySelector('[data-nav-jump]');
  if (jump) {
    var go = function () {
      var v = jump.value.trim().toLowerCase();
      var list = document.getElementById(jump.getAttribute('list'));
      if (!v || !list) return;
      var o = [].find.call(list.options, function (x) { return x.value.toLowerCase() === v; });
      if (o && o.dataset.href) window.location.href = o.dataset.href;
    };
    jump.addEventListener('change', go);
    jump.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); go(); } });
  }

  // Loading state on forms: prevents double submission
  document.querySelectorAll('form[data-loading]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.insertAdjacentHTML('afterbegin', '<span class="spinner-pl" aria-hidden="true"></span>');
      }
    });
  });
})();

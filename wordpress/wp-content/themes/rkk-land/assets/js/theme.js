(function () {
  "use strict";

  const cfg = window.RkkSite || {};

  // 1. Переключатель темы (светлая / тёмная)
  const themeBtn = document.getElementById("rkk-theme-toggle");
  if (themeBtn) {
    themeBtn.addEventListener("click", () => {
      const isDark = document.documentElement.classList.toggle("dark");
      localStorage.setItem("rkk-theme", isDark ? "dark" : "light");
    });
  }

  // 2. Мобильное меню
  const mobileBtn = document.getElementById("rkk-mobile-toggle");
  const mobileMenu = document.getElementById("rkk-mobile-menu");
  if (mobileBtn && mobileMenu) {
    mobileBtn.addEventListener("click", () => {
      mobileMenu.classList.toggle("hidden");
    });
  }

  // 3. Модальное окно «Подберите мне участок»
  const cbModal = document.getElementById("rkk-callback-modal");
  const cbForm = document.getElementById("rkk-callback-form");
  const cbMsg = document.getElementById("rkk-callback-msg");

  const openModal = () => {
    if (!cbModal) return;
    cbModal.classList.remove("hidden");
    cbModal.classList.add("flex");
  };
  const closeModal = () => {
    if (!cbModal) return;
    cbModal.classList.add("hidden");
    cbModal.classList.remove("flex");
  };

  document.querySelectorAll("[data-open-callback]").forEach((btn) => btn.addEventListener("click", openModal));
  document.querySelectorAll("[data-close-callback]").forEach((btn) => btn.addEventListener("click", closeModal));
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeModal();
  });

  if (cbForm) {
    cbForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const fd = new FormData(cbForm);
      const submitBtn = cbForm.querySelector('button[type="submit"]');
      submitBtn.disabled = true;
      cbMsg.classList.add("hidden");

      try {
        const res = await fetch((cfg.restUrl || "/wp-json/rkk/v1") + "/leads", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            name: fd.get("name"),
            phone: fd.get("phone"),
            comment: fd.get("comment"),
            website: fd.get("website"), // honeypot
            source_url: window.location.href,
          }),
        });
        const data = await res.json();
        cbMsg.textContent = data.message || (res.ok ? "Заявка отправлена!" : "Ошибка отправки");
        cbMsg.className = "rounded-lg p-3 text-sm " + (res.ok ? "bg-green-100 text-green-800" : "bg-red-100 text-red-800");
        if (res.ok) {
          cbForm.reset();
        }
      } catch {
        cbMsg.textContent = "Не удалось отправить заявку. Позвоните нам по телефону.";
        cbMsg.className = "rounded-lg p-3 text-sm bg-red-100 text-red-800";
      } finally {
        submitBtn.disabled = false;
      }
    });
  }

  // 4. Галерея на странице объявления (стрелки, миниатюры, клавиатура)
  const galleryEl = document.getElementById("rkk-gallery");
  if (galleryEl) {
    const images = JSON.parse(galleryEl.dataset.images || "[]");
    let idx = 0;
    const mainImg = document.getElementById("rkk-gallery-main");
    const counter = document.getElementById("rkk-gallery-counter");
    const thumbs = galleryEl.querySelectorAll(".rkk-gallery-thumb");

    function showSlide(n) {
      if (!images.length) return;
      idx = (n + images.length) % images.length;
      mainImg.src = images[idx].url;
      if (counter) counter.textContent = `${idx + 1} / ${images.length}`;
      thumbs.forEach((t, i) => {
        t.classList.toggle("border-primary", i === idx);
        t.classList.toggle("border-transparent", i !== idx);
        t.classList.toggle("opacity-70", i !== idx);
      });
    }

    document.getElementById("rkk-gallery-prev")?.addEventListener("click", () => showSlide(idx - 1));
    document.getElementById("rkk-gallery-next")?.addEventListener("click", () => showSlide(idx + 1));
    thumbs.forEach((t) => t.addEventListener("click", () => showSlide(Number(t.dataset.galleryIdx))));
    document.addEventListener("keydown", (e) => {
      if (e.key === "ArrowLeft") showSlide(idx - 1);
      if (e.key === "ArrowRight") showSlide(idx + 1);
    });
  }

  // 5. Карта полигонов на странице объявления
  const listingMapEl = document.getElementById("rkk-listing-map");
  if (listingMapEl && typeof L !== "undefined") {
    const plots = JSON.parse(listingMapEl.dataset.plots || "[]");
    const osm = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "© OpenStreetMap" });
    const sat = L.tileLayer("https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19, attribution: "© Esri" });

    const map = L.map(listingMapEl, { center: [54.7104, 20.4522], zoom: 12, layers: [osm] });
    listingMapEl._rkkMap = map;
    L.control.layers({ "Карта": osm, "Спутник": sat }).addTo(map);

    const bounds = L.latLngBounds();
    const colors = { active: "#22c55e", reserved: "#f97316", sold: "#ef4444" };

    plots.forEach((p) => {
      const color = colors[p.status] || "#22c55e";
      const sotki = p.area ? (p.area / 100).toFixed(1) + " сот." : "—";
      const price = p.price ? Number(p.price).toLocaleString("ru-RU") + " ₽" : "Цена по запросу";
      const popup = `<strong>${p.cadastral || "Участок"}</strong><br>Площадь: ${sotki}<br>Цена: ${price}`;

      if (p.polygon && p.polygon.length >= 3) {
        const poly = L.polygon(p.polygon, { color, fillColor: color, fillOpacity: 0.35, weight: 2 }).addTo(map);
        poly.bindPopup(popup);
        bounds.extend(poly.getBounds());
      } else if (p.lat && p.lon) {
        const marker = L.marker([p.lat, p.lon]).addTo(map);
        marker.bindPopup(popup);
        bounds.extend([p.lat, p.lon]);
      }
    });

    if (bounds.isValid()) {
      map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
    }
  }

  // 5b. Переключатель вкладок «Интерактивная карта / Схема / Фото» на странице участка
  const mediaTabsBox = document.querySelector("[data-listing-media-tabs]");
  if (mediaTabsBox) {
    const tabBtns = mediaTabsBox.querySelectorAll("[data-media-tab]");
    const panels = mediaTabsBox.querySelectorAll("[data-media-panel]");

    tabBtns.forEach((btn) => {
      btn.addEventListener("click", () => {
        const target = btn.dataset.mediaTab;
        tabBtns.forEach((b) => {
          const active = b.dataset.mediaTab === target;
          b.setAttribute("aria-selected", active ? "true" : "false");
          b.className = active
            ? "rounded-md bg-primary px-3.5 py-1.5 text-xs md:text-sm font-semibold text-primary-foreground transition cursor-pointer"
            : "rounded-md px-3.5 py-1.5 text-xs md:text-sm font-semibold text-muted-foreground hover:text-foreground transition cursor-pointer";
        });
        panels.forEach((p) => {
          p.classList.toggle("hidden", p.dataset.mediaPanel !== target);
        });
        if (target === "map") {
          const mapEl = document.getElementById("rkk-listing-map");
          if (mapEl && mapEl._rkkMap) {
            setTimeout(() => mapEl._rkkMap.invalidateSize(), 50);
          }
        }
      });
    });
  }

  // 6. Полноэкранная публичная карта (/map/)
  const publicMapEl = document.getElementById("rkk-public-map");
  if (publicMapEl && typeof L !== "undefined") {
    const osm = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "© OpenStreetMap" });
    const sat = L.tileLayer("https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}", { maxZoom: 19, attribution: "© Esri" });
    const map = L.map(publicMapEl, { center: [54.7104, 20.4522], zoom: 10, layers: [osm] });
    L.control.layers({ "Карта": osm, "Спутник": sat }).addTo(map);

    // Отключаем синий контур охвата при наведении на кластер (showCoverageOnHover: false)
    const clusterGroup =
      typeof L.markerClusterGroup === "function"
        ? L.markerClusterGroup({
            showCoverageOnHover: false,
            spiderfyOnMaxZoom: true,
            maxClusterRadius: 50,
          })
        : L.layerGroup();
    const polygonGroup = L.layerGroup().addTo(map);
    map.addLayer(clusterGroup);

    const counterEl = document.getElementById("rkk-map-counter");
    const previewEl = document.getElementById("rkk-map-preview");
    const filterForm = document.getElementById("rkk-map-filters");
    const POLYGON_ZOOM = 14;
    let firstLoad = true;
    let polyTimer = null;
    let totalActivePlots = 0;

    function formatShortPrice(price) {
      const n = Number(price || 0);
      if (!n || n <= 0) return "По запросу";
      if (n >= 1000000) {
        const m = (n / 1000000).toFixed(2).replace(/\.?0+$/, "").replace(".", ",");
        return m + " млн ₽";
      }
      if (n >= 1000) {
        return Math.round(n / 1000) + " тыс. ₽";
      }
      return n.toLocaleString("ru-RU") + " ₽";
    }

    document.getElementById("rkk-map-preview-close")?.addEventListener("click", () => {
      previewEl.classList.add("hidden");
    });

    function showPreview(p) {
      document.getElementById("rkk-mp-img").src = p.image || "";
      document.getElementById("rkk-mp-title").textContent = p.title || "Участок";
      const sotki = p.area ? (p.area / 100).toFixed(1).replace(/\.0$/, "") + " сот." : "";
      document.getElementById("rkk-mp-meta").textContent = [p.location, sotki, p.cadastral].filter(Boolean).join(" • ");
      document.getElementById("rkk-mp-price").textContent = p.price ? Number(p.price).toLocaleString("ru-RU") + " ₽" : "Цена по запросу";
      document.getElementById("rkk-mp-link").href = p.listing_url || "#";
      previewEl.classList.remove("hidden");
    }

    function buildFilterParams() {
      const fd = filterForm ? new FormData(filterForm) : new FormData();
      const qs = new URLSearchParams();
      if (fd.get("location_id")) qs.set("location_id", fd.get("location_id"));
      if (fd.get("land_use_id")) qs.set("land_use_id", fd.get("land_use_id"));
      if (fd.get("price_min")) qs.set("price_min", fd.get("price_min"));
      if (fd.get("price_max")) qs.set("price_max", fd.get("price_max"));
      if (fd.get("sotki_min")) qs.set("area_min", String(Number(fd.get("sotki_min")) * 100));
      if (fd.get("sotki_max")) qs.set("area_max", String(Number(fd.get("sotki_max")) * 100));
      return qs;
    }

    async function loadViewportPolygons() {
      const zoom = map.getZoom();
      if (zoom < POLYGON_ZOOM) {
        polygonGroup.clearLayers();
        if (!map.hasLayer(clusterGroup)) {
          map.addLayer(clusterGroup);
        }
        if (totalActivePlots > 0) {
          counterEl.textContent = `Найдено участков на карте: ${totalActivePlots.toLocaleString("ru-RU")} (приблизьте для просмотра границ)`;
        }
        return;
      }

      const b = map.getBounds();
      const qs = buildFilterParams();
      qs.set("north", b.getNorth().toFixed(6));
      qs.set("south", b.getSouth().toFixed(6));
      qs.set("east", b.getEast().toFixed(6));
      qs.set("west", b.getWest().toFixed(6));

      try {
        const res = await fetch((cfg.restUrl || "/wp-json/rkk/v1") + "/plots/polygons?" + qs.toString());
        const data = await res.json();
        const polygons = data.polygons || [];
        polygonGroup.clearLayers();

        if (polygons.length > 0) {
          // Скрываем пины, чтобы показывать чистые цветные границы участков с ценами внутри
          if (map.hasLayer(clusterGroup)) {
            map.removeLayer(clusterGroup);
          }
          const colors = { active: "#22c55e", reserved: "#f97316", sold: "#ef4444" };
          const showPermanentLabels = zoom >= 17;

          polygons.forEach((p) => {
            if (!p.polygon || p.polygon.length < 3) return;
            const color = colors[p.status] || "#22c55e";
            const poly = L.polygon(p.polygon, {
              color,
              fillColor: color,
              fillOpacity: 0.32,
              weight: 2,
            });
            const shortPrice = formatShortPrice(p.price);
            const fullPrice = p.price ? Number(p.price).toLocaleString("ru-RU") + " ₽" : "По запросу";
            const sotki = p.area ? (p.area / 100).toFixed(1).replace(/\.0$/, "") + " сот." : "";
            const labelText = showPermanentLabels ? shortPrice : [fullPrice, sotki].filter(Boolean).join(" • ");

            poly.bindTooltip(labelText, {
              permanent: showPermanentLabels,
              direction: "center",
              className: "rkk-poly-label",
            });
            poly.on("mouseover", () => poly.setStyle({ fillOpacity: 0.58, weight: 3 }));
            poly.on("mouseout", () => poly.setStyle({ fillOpacity: 0.32, weight: 2 }));
            poly.on("click", () => showPreview(p));
            polygonGroup.addLayer(poly);
          });

          counterEl.textContent = `В области показано границ участков: ${polygons.length} (всего найдено: ${totalActivePlots.toLocaleString("ru-RU")})`;
        } else {
          if (!map.hasLayer(clusterGroup)) {
            map.addLayer(clusterGroup);
          }
        }
      } catch {
        // Не ломаем карту при временной ошибке сети
      }
    }

    async function loadMapPoints() {
      const qs = buildFilterParams();

      counterEl.textContent = "Загрузка...";
      const res = await fetch((cfg.restUrl || "/wp-json/rkk/v1") + "/plots/all?" + qs.toString());
      const data = await res.json();
      const plots = data.plots || [];
      totalActivePlots = plots.length;

      clusterGroup.clearLayers();
      const bounds = L.latLngBounds();

      plots.forEach((p) => {
        const label = formatShortPrice(p.price);
        const fullPrice = p.price ? Number(p.price).toLocaleString("ru-RU") + " ₽" : "Цена по запросу";
        const sotki = p.area ? (p.area / 100).toFixed(1).replace(/\.0$/, "") + " сот." : "";
        const icon = L.divIcon({
          className: "rkk-pin-wrap",
          html: `<div class="rkk-pin-badge">${label}</div>`,
          iconSize: [0, 0],
          iconAnchor: [0, 0],
        });
        const m = L.marker([p.lat, p.lon], { icon });
        m.bindTooltip([fullPrice, sotki].filter(Boolean).join(" • "), { direction: "top", offset: [0, -14] });
        m.on("click", () => showPreview(p));
        clusterGroup.addLayer(m);
        bounds.extend([p.lat, p.lon]);
      });

      counterEl.textContent = `Найдено участков на карте: ${plots.length.toLocaleString("ru-RU")} (приблизьте для просмотра границ)`;
      if (firstLoad && bounds.isValid()) {
        map.fitBounds(bounds, { padding: [40, 40], maxZoom: 13 });
        firstLoad = false;
      }
      loadViewportPolygons();
    }

    map.on("moveend zoomend", () => {
      clearTimeout(polyTimer);
      polyTimer = setTimeout(loadViewportPolygons, 220);
    });

    if (filterForm) {
      filterForm.addEventListener("submit", (e) => {
        e.preventDefault();
        loadMapPoints();
      });
      filterForm.addEventListener("reset", () => {
        setTimeout(loadMapPoints, 10);
      });
    }

    loadMapPoints();
  }

  // 7. Интерактивные ипотечные калькуляторы (главная и карточка участка)
  document.querySelectorAll("[data-mortgage-calc]").forEach((box) => {
    const priceEl = box.querySelector("[data-mc-price]");
    const downEl = box.querySelector("[data-mc-down]");
    const yearsEl = box.querySelector("[data-mc-years]");
    const rateEl = box.querySelector("[data-mc-rate]");
    const priceOut = box.querySelector("[data-mc-price-out]");
    const downOut = box.querySelector("[data-mc-down-out]");
    const monthlyOut = box.querySelector("[data-mc-monthly]");

    function recalc() {
      const price = Number(priceEl?.value || 0);
      const downPct = Number(downEl?.value || 20);
      const years = Number(yearsEl?.value || 15);
      const rate = Number(rateEl?.value || 6);

      const downSum = Math.round((price * downPct) / 100);
      const loan = Math.max(0, price - downSum);
      const months = years * 12;
      const r = rate / 100 / 12;

      let monthly = 0;
      if (loan > 0 && months > 0) {
        monthly = r > 0 ? Math.round((loan * r * Math.pow(1 + r, months)) / (Math.pow(1 + r, months) - 1)) : Math.round(loan / months);
      }

      if (priceOut) priceOut.textContent = price.toLocaleString("ru-RU") + " ₽";
      if (downOut) downOut.textContent = downSum.toLocaleString("ru-RU") + " ₽";
      if (monthlyOut) monthlyOut.textContent = monthly.toLocaleString("ru-RU") + " ₽/мес";
    }

    [priceEl, downEl, yearsEl, rateEl].forEach((el) => {
      if (el) {
        el.addEventListener("input", recalc);
        el.addEventListener("change", recalc);
      }
    });
    recalc();
  });
})();

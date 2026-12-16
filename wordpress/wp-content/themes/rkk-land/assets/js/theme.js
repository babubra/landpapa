(function () {
  "use strict";

  const cfg = window.RkkSite || {};

  // Хелпер отправки целей в Яндекс.Метрику (работает автоматически при указании ID счётчика в настройках)
  function reachGoal(goalName) {
    if (cfg.metrikaId && typeof window.ym === "function") {
      try {
        window.ym(cfg.metrikaId, "reachGoal", goalName);
      } catch {
        // не мешаем действиям пользователя
      }
    }
  }

  document.addEventListener("click", (e) => {
    const link = e.target.closest("a");
    if (!link) return;
    const href = (link.getAttribute("href") || "").trim().toLowerCase();
    if (href.startsWith("tel:")) {
      reachGoal("rkk_phone_click");
    } else if (href.includes("t.me/") || href.includes("telegram.me/")) {
      reachGoal("rkk_telegram_click");
    } else if (href.includes("/map/")) {
      reachGoal("rkk_open_map");
    }
  });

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
    reachGoal("rkk_open_callback");
  };
  const closeModal = () => {
    if (!cbModal) return;
    cbModal.classList.add("hidden");
    cbModal.classList.remove("flex");
  };

  document.addEventListener("click", (e) => {
    if (e.target.closest("[data-open-callback]")) {
      openModal();
    } else if (e.target.closest("[data-close-callback]")) {
      closeModal();
    }
  });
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
          reachGoal("rkk_lead_submit");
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

    const map = L.map(listingMapEl, { center: [54.7104, 20.4522], zoom: 12, layers: [osm], attributionControl: false });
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
    const map = L.map(publicMapEl, { center: [54.7104, 20.4522], zoom: 10, layers: [osm], attributionControl: false });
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
      if (fd.get("locations")) qs.set("locations", fd.get("locations"));
      if (fd.get("location_id")) qs.set("location_id", fd.get("location_id"));
      if (fd.get("land_use_id")) qs.set("land_use_id", fd.get("land_use_id"));
      if (fd.get("near_sea")) qs.set("near_sea", "1");
      if (fd.get("price_min")) qs.set("price_min", fd.get("price_min"));
      if (fd.get("price_max")) qs.set("price_max", fd.get("price_max"));
      if (fd.get("sotki_min")) qs.set("area_min", String(Number(fd.get("sotki_min")) * 100));
      if (fd.get("sotki_max")) qs.set("area_max", String(Number(fd.get("sotki_max")) * 100));
      return qs;
    }

    // Формирует URL-параметры в формате каталога/карты (с сотками) для адресной строки и кнопки «Смотреть списком»
    function buildUrlFilterParams() {
      const fd = filterForm ? new FormData(filterForm) : new FormData();
      const qs = new URLSearchParams();
      ["locations", "land_use_id", "near_sea", "price_min", "price_max", "sotki_min", "sotki_max"].forEach((key) => {
        const val = String(fd.get(key) || "").trim();
        if (val !== "") qs.set(key, val);
      });
      return qs;
    }

    const toCatalogLink = document.getElementById("rkk-map-to-catalog");
    function syncMapUrlAndLinks(updateHistory = false) {
      const qs = buildUrlFilterParams();
      const qStr = qs.toString();
      if (toCatalogLink) {
        const base = toCatalogLink.dataset.baseUrl || "/catalog/";
        toCatalogLink.href = qStr ? base + "?" + qStr : base;
      }
      if (updateHistory && window.history?.replaceState) {
        const nextUrl = qStr ? window.location.pathname + "?" + qStr : window.location.pathname;
        window.history.replaceState(null, "", nextUrl);
      }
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

    async function loadMapPoints(fitToResults = false) {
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
      if ((firstLoad || fitToResults) && bounds.isValid()) {
        const hasFilters = buildUrlFilterParams().toString() !== "";
        map.fitBounds(bounds, { padding: [40, 40], maxZoom: fitToResults || hasFilters ? 15 : 13 });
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
        syncMapUrlAndLinks(true);
        loadMapPoints(true);
      });
      filterForm.addEventListener("reset", (e) => {
        e.preventDefault();
        // Очищаем также предзаполненные с сервера значения полей (вместо возврата к defaultValue)
        filterForm.querySelectorAll('input[type="number"], select').forEach((el) => (el.value = ""));
        filterForm.querySelectorAll("[data-location-picker]").forEach((p) => p.dispatchEvent(new CustomEvent("rkk:clear-picker")));
        syncMapUrlAndLinks(true);
        loadMapPoints(true);
      });
    }

    syncMapUrlAndLinks(false);
    loadMapPoints(false);
  }

  // 7. Мультиселект локаций (каскадные чекбоксы район ↔ посёлки + поиск)
  document.querySelectorAll("[data-location-picker]").forEach((picker) => {
    const toggleBtn = picker.querySelector("[data-lp-toggle]");
    const dropdown = picker.querySelector("[data-lp-dropdown]");
    const hiddenInput = picker.querySelector("[data-lp-value]");
    const labelEl = picker.querySelector("[data-lp-label]");
    const searchInput = picker.querySelector("[data-lp-search]");
    const clearBtn = picker.querySelector("[data-lp-clear]");
    const doneBtn = picker.querySelector("[data-lp-done]");
    const checkboxes = [...picker.querySelectorAll("[data-lp-cb]")];
    const groups = [...picker.querySelectorAll("[data-lp-group]")];
    const placeholder = picker.dataset.placeholder || "Вся Калининградская область";

    // Синхронизирует состояние родительского чекбокса (checked / indeterminate) по его дочерним
    function updateGroupParent(group) {
      const parentCb = group.querySelector("[data-lp-parent-cb]");
      const childCbs = [...group.querySelectorAll("[data-lp-child-cb]")];
      if (!parentCb || childCbs.length === 0) return;

      const checkedCount = childCbs.filter((cb) => cb.checked).length;
      if (checkedCount === 0) {
        parentCb.checked = false;
        parentCb.indeterminate = false;
      } else if (checkedCount === childCbs.length) {
        parentCb.checked = true;
        parentCb.indeterminate = false;
      } else {
        parentCb.checked = false;
        parentCb.indeterminate = true;
      }
    }

    // Собирает итоговый список ID и подпись кнопки (целый район идёт одним элементом без дублирования детей)
    function syncState() {
      const effectiveItems = [];
      groups.forEach((group) => {
        const parentCb = group.querySelector("[data-lp-parent-cb]");
        const childCbs = [...group.querySelectorAll("[data-lp-child-cb]")];
        if (!parentCb) return;

        if (parentCb.checked && !parentCb.indeterminate) {
          effectiveItems.push({ id: parentCb.value, name: parentCb.dataset.lpName || "" });
        } else {
          childCbs.forEach((cb) => {
            if (cb.checked) {
              effectiveItems.push({ id: cb.value, name: cb.dataset.lpName || "" });
            }
          });
        }
      });

      hiddenInput.value = effectiveItems.map((it) => it.id).join(",");

      if (effectiveItems.length === 0) {
        labelEl.textContent = placeholder;
        labelEl.classList.add("text-muted-foreground");
        labelEl.classList.remove("font-medium", "text-foreground");
      } else if (effectiveItems.length <= 2) {
        labelEl.textContent = effectiveItems.map((it) => it.name).join(", ");
        labelEl.classList.remove("text-muted-foreground");
        labelEl.classList.add("font-medium", "text-foreground");
      } else {
        labelEl.textContent = `Выбрано локаций: ${effectiveItems.length}`;
        labelEl.classList.remove("text-muted-foreground");
        labelEl.classList.add("font-medium", "text-foreground");
      }
    }

    function openDropdown() {
      document.querySelectorAll("[data-lp-dropdown]").forEach((d) => {
        if (d !== dropdown) d.classList.add("hidden");
      });
      dropdown.classList.remove("hidden");
      if (searchInput) searchInput.focus();
    }

    function closeDropdown() {
      dropdown.classList.add("hidden");
    }

    toggleBtn?.addEventListener("click", (e) => {
      e.stopPropagation();
      if (dropdown.classList.contains("hidden")) openDropdown();
      else closeDropdown();
    });

    // Инициализация состояний при загрузке страницы и подписка на каскадные изменения
    groups.forEach((group) => {
      const parentCb = group.querySelector("[data-lp-parent-cb]");
      const childCbs = [...group.querySelectorAll("[data-lp-child-cb]")];

      if (parentCb) {
        if (parentCb.checked && childCbs.length > 0) {
          childCbs.forEach((cb) => (cb.checked = true));
          parentCb.indeterminate = false;
        } else {
          updateGroupParent(group);
        }

        parentCb.addEventListener("change", () => {
          parentCb.indeterminate = false;
          childCbs.forEach((cb) => (cb.checked = parentCb.checked));
          syncState();
          hiddenInput.dispatchEvent(new Event("change", { bubbles: true }));
        });
      }

      childCbs.forEach((cb) => {
        cb.addEventListener("change", () => {
          updateGroupParent(group);
          syncState();
          hiddenInput.dispatchEvent(new Event("change", { bubbles: true }));
        });
      });
    });
    syncState();

    searchInput?.addEventListener("input", () => {
      const q = searchInput.value.trim().toLowerCase();
      groups.forEach((g) => {
        const gName = g.dataset.groupName || "";
        const items = [...g.querySelectorAll("[data-lp-item]")];
        if (!q || gName.includes(q)) {
          g.classList.remove("hidden");
          items.forEach((it) => it.classList.remove("hidden"));
        } else {
          let anyMatch = false;
          items.forEach((it) => {
            const match = (it.dataset.itemName || "").includes(q);
            it.classList.toggle("hidden", !match);
            if (match) anyMatch = true;
          });
          g.classList.toggle("hidden", !anyMatch);
        }
      });
    });

    function clearAll() {
      checkboxes.forEach((cb) => {
        cb.checked = false;
        cb.indeterminate = false;
      });
      syncState();
      hiddenInput.dispatchEvent(new Event("change", { bubbles: true }));
    }

    clearBtn?.addEventListener("click", () => {
      clearAll();
      if (searchInput) {
        searchInput.value = "";
        searchInput.dispatchEvent(new Event("input"));
      }
    });

    picker.addEventListener("rkk:clear-picker", clearAll);

    doneBtn?.addEventListener("click", () => {
      closeDropdown();
      // На карте /map/ кнопка «Готово» сразу применяет фильтр и подлетает к выбранным посёлкам
      const form = picker.closest("form");
      if (form && form.id === "rkk-map-filters") {
        form.dispatchEvent(new Event("submit", { cancelable: true }));
      }
    });

    document.addEventListener("click", (e) => {
      if (!picker.contains(e.target)) closeDropdown();
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeDropdown();
    });
  });

  // 8. Синхронизация кнопки «На карте» в каталоге при изменении фильтров до нажатия «Найти»
  const catalogForm = document.getElementById("rkk-catalog-filters");
  const catalogToMap = document.getElementById("rkk-catalog-to-map");
  if (catalogForm && catalogToMap) {
    let catalogFormDirty = false;
    catalogForm.addEventListener("input", () => (catalogFormDirty = true));
    catalogForm.addEventListener("change", () => (catalogFormDirty = true));

    catalogToMap.addEventListener("click", () => {
      if (!catalogFormDirty) return;
      const fd = new FormData(catalogForm);
      const qs = new URLSearchParams();
      ["locations", "land_use_id", "near_sea", "price_min", "price_max", "sotki_min", "sotki_max"].forEach((key) => {
        const val = String(fd.get(key) || "").trim();
        if (val !== "") qs.set(key, val);
      });
      const base = catalogToMap.dataset.baseUrl || "/map/";
      const qStr = qs.toString();
      catalogToMap.href = qStr ? base + "?" + qStr : base;
    });
  }
})();

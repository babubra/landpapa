(function ($) {
  "use strict";

  const cfg = window.RkkAdmin || {};
  const headers = {
    "Content-Type": "application/json",
    "X-WP-Nonce": cfg.nonce || "",
  };

  // 1. Галерея через WP Media
  const galleryList = document.getElementById("rkk-gallery-list");
  const galleryInput = document.getElementById("rkk-gallery-ids");
  const addGalleryBtn = document.getElementById("rkk-btn-add-gallery");

  function syncGalleryInput() {
    if (!galleryList || !galleryInput) return;
    const ids = [...galleryList.querySelectorAll(".rkk-gallery-item")].map((el) => el.dataset.id);
    galleryInput.value = ids.join(",");
  }

  if (addGalleryBtn && typeof wp !== "undefined" && wp.media) {
    let frame = null;
    addGalleryBtn.addEventListener("click", () => {
      if (!frame) {
        frame = wp.media({
          title: "Выберите фотографии для галереи объявления",
          button: { text: "Добавить в галерею" },
          multiple: true,
        });
        frame.on("select", () => {
          frame
            .state()
            .get("selection")
            .each((att) => {
              const json = att.toJSON();
              const thumb = json.sizes?.thumbnail?.url || json.url;
              if (galleryList.querySelector(`[data-id="${json.id}"]`)) return;
              const div = document.createElement("div");
              div.className = "rkk-gallery-item";
              div.dataset.id = json.id;
              div.innerHTML = `<img src="${thumb}" alt=""><button type="button" class="rkk-gallery-remove">&times;</button>`;
              galleryList.appendChild(div);
            });
          syncGalleryInput();
        });
      }
      frame.open();
    });

    galleryList.addEventListener("click", (e) => {
      if (e.target.classList.contains("rkk-gallery-remove")) {
        e.target.closest(".rkk-gallery-item").remove();
        syncGalleryInput();
      }
    });
  }

  // 2. DaData поиск и резолв локации
  const dadataInput = document.getElementById("rkk-dadata-search");
  const dadataBox = document.getElementById("rkk-dadata-results");
  if (dadataInput && dadataBox) {
    let debounce = null;
    dadataInput.addEventListener("input", () => {
      clearTimeout(debounce);
      const q = dadataInput.value.trim();
      if (q.length < 2) {
        dadataBox.innerHTML = "";
        return;
      }
      debounce = setTimeout(async () => {
        const res = await fetch(cfg.restUrl + "/geo/suggest?query=" + encodeURIComponent(q), { headers });
        const data = await res.json();
        const items = data.suggestions || [];
        if (!items.length) {
          dadataBox.innerHTML = '<div class="rkk-dadata-list"><div class="rkk-dadata-item">Ничего не найдено (проверьте API ключ DaData)</div></div>';
          return;
        }
        const list = document.createElement("div");
        list.className = "rkk-dadata-list";
        items.forEach((s) => {
          const el = document.createElement("div");
          el.className = "rkk-dadata-item";
          el.textContent = s.value;
          el.addEventListener("click", async () => {
            const d = s.data || {};
            const resolved = await fetch(cfg.restUrl + "/geo/resolve", {
              method: "POST",
              headers,
              body: JSON.stringify({
                name: d.settlement || d.city || s.value,
                settlement_type: d.settlement_type || d.city_type || "",
                settlement_fias_id: d.settlement_fias_id || "",
                district_name: d.area_with_type || d.area || "",
                district_fias_id: d.area_fias_id || "",
                city_name: d.city || "",
                city_fias_id: d.city_fias_id || "",
              }),
            }).then((r) => r.json());

            if (resolved.location_id) {
              document.getElementById("rkk-resolved-location-id").value = resolved.location_id;
              document.getElementById("rkk-current-location").textContent = resolved.full_name || resolved.name;
              dadataInput.value = "";
              dadataBox.innerHTML = "";
            }
          });
          list.appendChild(el);
        });
        dadataBox.innerHTML = "";
        dadataBox.appendChild(list);
      }, 300);
    });
  }

  // 3. Поиск и привязка существующих участков + быстрое добавление из NSPD
  const plotsBox = document.getElementById("rkk-listing-plots-box");
  if (plotsBox) {
    const listingId = Number(plotsBox.dataset.listingId);
    const addBtn = document.getElementById("rkk-btn-quick-add-plot");
    const msgEl = document.getElementById("rkk-quick-plot-msg");
    const tbody = document.getElementById("rkk-listing-plots-tbody");
    const existSearch = document.getElementById("rkk-existing-plot-search");
    const existResults = document.getElementById("rkk-existing-plot-results");

    if (existSearch && existResults) {
      let epTimer = null;
      existSearch.addEventListener("input", () => {
        clearTimeout(epTimer);
        const q = existSearch.value.trim();
        if (q.length < 2) {
          existResults.innerHTML = "";
          return;
        }
        epTimer = setTimeout(async () => {
          try {
            const res = await fetch(cfg.restUrl + "/plots?per_page=15&search=" + encodeURIComponent(q), { headers }).then((r) => r.json());
            const items = res.items || [];
            if (!items.length) {
              existResults.innerHTML = '<div class="rkk-dadata-list"><div class="rkk-dadata-item">Участки не найдены</div></div>';
              return;
            }
            const list = document.createElement("div");
            list.className = "rkk-dadata-list";
            items.forEach((p) => {
              const row = document.createElement("div");
              row.className = "rkk-dadata-item";
              const sotki = p.area ? (p.area / 100).toFixed(1) + " сот." : "—";
              const price = p.price_public ? Number(p.price_public).toLocaleString("ru-RU") + " ₽" : "—";
              const cur = p.listing_id ? ` [сейчас в #${p.listing_id}]` : " [свободен]";
              row.innerHTML = `<strong>${p.cadastral_number || "#" + p.id}</strong> — ${sotki}, ${price}${cur}<br><small style="color:#64748b">${p.address || ""}</small>`;
              row.addEventListener("click", async () => {
                await fetch(cfg.restUrl + "/plots/bulk-assign", {
                  method: "POST",
                  headers,
                  body: JSON.stringify({ plot_ids: [p.id], listing_id: listingId }),
                });
                existSearch.value = "";
                existResults.innerHTML = "";
                msgEl.textContent = `✅ Участок ${p.cadastral_number || "#" + p.id} привязан к объявлению. Обновляю...`;
                setTimeout(() => window.location.reload(), 500);
              });
              list.appendChild(row);
            });
            existResults.innerHTML = "";
            existResults.appendChild(list);
          } catch {
            // Игнорируем
          }
        }, 250);
      });
    }

    addBtn.addEventListener("click", async () => {
      const cad = document.getElementById("rkk-quick-cadastral").value.trim();
      const price = document.getElementById("rkk-quick-price").value;
      if (!cad) return alert("Введите кадастровый номер");

      addBtn.disabled = true;
      msgEl.textContent = "Загрузка из NSPD и привязка участка...";

      try {
        const res = await fetch(cfg.restUrl + "/plots/import-item", {
          method: "POST",
          headers,
          body: JSON.stringify({
            cadastral_number: cad,
            price_public: price ? Number(price) : null,
            listing_id: listingId,
            fetch_nspd: true,
          }),
        }).then((r) => r.json());

        msgEl.textContent = `✅ ${res.message} (NSPD: ${res.nspd_status || "—"}). Перезагрузите страницу для обновления сводки.`;
        document.getElementById("rkk-quick-cadastral").value = "";
        document.getElementById("rkk-quick-price").value = "";
        setTimeout(() => window.location.reload(), 900);
      } catch (err) {
        msgEl.textContent = "❌ Ошибка: " + err.message;
      } finally {
        addBtn.disabled = false;
      }
    });

    tbody.addEventListener("click", async (e) => {
      if (e.target.classList.contains("rkk-btn-unlink-plot")) {
        const plotId = Number(e.target.dataset.id);
        await fetch(cfg.restUrl + "/plots/bulk-assign", {
          method: "POST",
          headers,
          body: JSON.stringify({ plot_ids: [plotId], listing_id: null }),
        });
        e.target.closest("tr").remove();
      }
    });
  }
})(jQuery);

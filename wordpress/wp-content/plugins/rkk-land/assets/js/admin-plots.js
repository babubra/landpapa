(function () {
  "use strict";

  const cfg = window.RkkAdmin || {};
  const headers = {
    "Content-Type": "application/json",
    "X-WP-Nonce": cfg.nonce || "",
  };

  async function api(path, options = {}) {
    const res = await fetch(cfg.restUrl + path, {
      ...options,
      headers: { ...headers, ...(options.headers || {}) },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.message || "Ошибка запроса (" + res.status + ")");
    }
    return data;
  }

  function esc(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function formatSotki(area) {
    if (!area) return "—";
    const s = (Number(area) / 100).toFixed(2).replace(/\.?0+$/, "");
    return s + " сот.";
  }

  function formatPrice(val) {
    if (!val) return "—";
    return Number(val).toLocaleString("ru-RU") + " ₽";
  }

  // ===== 1. СТРАНИЦА УЧАСТКОВ =====
  const tbody = document.getElementById("rkk-plots-tbody");
  if (tbody) {
    let currentPage = 1;
    let selectedIds = new Set();
    let importItems = [];

    const statusLabels = {
      active: '<span class="rkk-badge rkk-badge-active">В продаже</span>',
      reserved: '<span class="rkk-badge rkk-badge-reserved">Бронь</span>',
      sold: '<span class="rkk-badge rkk-badge-sold">Продан</span>',
    };

    async function loadPlots(page = 1) {
      currentPage = page;
      tbody.innerHTML = '<tr><td colspan="10">Загрузка...</td></tr>';
      const qs = new URLSearchParams({
        page: String(page),
        per_page: "20",
        search: document.getElementById("rkk-filter-search").value.trim(),
        status: document.getElementById("rkk-filter-status").value,
        land_use_id: document.getElementById("rkk-filter-land-use").value,
        has_geometry: document.getElementById("rkk-filter-geometry").value,
        listing_id: document.getElementById("rkk-filter-listing").value,
      });

      try {
        const data = await api("/plots?" + qs.toString());
        renderPlots(data);
      } catch (e) {
        tbody.innerHTML = '<tr><td colspan="10" style="color:#dc2626">' + esc(e.message) + "</td></tr>";
      }
    }

    function renderPlots(data) {
      selectedIds.clear();
      updateBulkBar();
      document.getElementById("rkk-select-all").checked = false;

      if (!data.items || data.items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="10">Участки не найдены. Нажмите «+ Добавить участок» или загрузите JSON.</td></tr>';
        document.getElementById("rkk-plots-pagination").innerHTML = "";
        return;
      }

      tbody.innerHTML = data.items
        .map(
          (p) => `
        <tr>
          <td><input type="checkbox" class="rkk-row-cb" value="${p.id}"></td>
          <td><strong>${esc(p.cadastral_number || "#" + p.id)}</strong></td>
          <td>${esc(p.address || "—")}${p.comment ? '<br><small style="color:#64748b">' + esc(p.comment) + "</small>" : ""}</td>
          <td>${formatSotki(p.area)}</td>
          <td>${formatPrice(p.price_public)}${p.price_per_sotka ? "<br><small>" + formatPrice(p.price_per_sotka) + "/сот</small>" : ""}</td>
          <td>${esc(p.land_use_name || "—")}</td>
          <td>${statusLabels[p.status] || esc(p.status)}</td>
          <td>${p.has_geometry ? "✅ Да" : "—"}</td>
          <td>${p.listing_id ? '<a href="post.php?post=' + p.listing_id + '&action=edit">#' + p.listing_id + " " + esc(p.listing_title || "") + "</a>" : '<span style="color:#94a3b8">Не привязан</span>'}</td>
          <td>
            <button type="button" class="button button-small rkk-edit-plot" data-id="${p.id}">Изм.</button>
            <button type="button" class="button button-small button-link-delete rkk-del-plot" data-id="${p.id}">Удал.</button>
          </td>
        </tr>`
        )
        .join("");

      const pag = document.getElementById("rkk-plots-pagination");
      pag.innerHTML = `
        <span>Всего участков: <strong>${data.total}</strong> (стр. ${data.page} из ${data.pages})</span>
        <div>
          <button type="button" class="button" ${data.page <= 1 ? "disabled" : ""} id="rkk-prev-page">← Назад</button>
          <button type="button" class="button" ${data.page >= data.pages ? "disabled" : ""} id="rkk-next-page">Вперёд →</button>
        </div>
      `;
      const prevBtn = document.getElementById("rkk-prev-page");
      const nextBtn = document.getElementById("rkk-next-page");
      if (prevBtn) prevBtn.addEventListener("click", () => loadPlots(currentPage - 1));
      if (nextBtn) nextBtn.addEventListener("click", () => loadPlots(currentPage + 1));
    }

    function updateBulkBar() {
      const bar = document.getElementById("rkk-bulk-bar");
      document.getElementById("rkk-selected-count").textContent = String(selectedIds.size);
      bar.style.display = selectedIds.size > 0 ? "flex" : "none";
    }

    tbody.addEventListener("change", (e) => {
      if (e.target.classList.contains("rkk-row-cb")) {
        const id = Number(e.target.value);
        if (e.target.checked) selectedIds.add(id);
        else selectedIds.delete(id);
        updateBulkBar();
      }
    });

    document.getElementById("rkk-select-all").addEventListener("change", (e) => {
      document.querySelectorAll(".rkk-row-cb").forEach((cb) => {
        cb.checked = e.target.checked;
        const id = Number(cb.value);
        if (cb.checked) selectedIds.add(id);
        else selectedIds.delete(id);
      });
      updateBulkBar();
    });

    document.getElementById("rkk-btn-apply-filters").addEventListener("click", () => loadPlots(1));
    document.getElementById("rkk-filter-search").addEventListener("keydown", (e) => {
      if (e.key === "Enter") loadPlots(1);
    });

    // Массовые действия
    const bulkListingSearch = document.getElementById("rkk-bulk-listing-search");
    const bulkListingSelect = document.getElementById("rkk-bulk-listing-select");
    if (bulkListingSearch && bulkListingSelect) {
      let blTimer = null;
      bulkListingSearch.addEventListener("input", () => {
        clearTimeout(blTimer);
        const q = bulkListingSearch.value.trim();
        blTimer = setTimeout(async () => {
          try {
            const res = await api("/listings/search?q=" + encodeURIComponent(q));
            const items = res.items || [];
            bulkListingSelect.innerHTML =
              '<option value="">— Привязать к объявлению —</option><option value="0">Отвязать от объявления</option>';
            items.forEach((l) => {
              const opt = document.createElement("option");
              opt.value = String(l.id);
              opt.textContent = `#${l.id} — ${l.title}`;
              bulkListingSelect.appendChild(opt);
            });
            if (items.length === 1) {
              bulkListingSelect.value = String(items[0].id);
            }
          } catch {
            // Игнорируем временную ошибку
          }
        }, 250);
      });
    }

    document.getElementById("rkk-btn-bulk-create-listing")?.addEventListener("click", async () => {
      if (selectedIds.size === 0) return;
      const customTitle = prompt(
        `Создать новое объявление для выбранных участков (${selectedIds.size} шт.).\nОставьте поле пустым для автогенерации SEO-заголовка:`,
        ""
      );
      if (customTitle === null) return;
      try {
        const res = await api("/plots/create-listing", {
          method: "POST",
          body: JSON.stringify({
            plot_ids: [...selectedIds],
            title: customTitle.trim(),
            status: "draft",
          }),
        });
        if (confirm(`Создано объявление #${res.listing_id} («${res.title}», участков: ${res.plots_cnt}).\nОткрыть его для заполнения описания и публикации?`)) {
          window.location.href = res.edit_url;
        } else {
          loadPlots(currentPage);
        }
      } catch (err) {
        alert("Ошибка создания объявления: " + err.message);
      }
    });

    document.getElementById("rkk-btn-bulk-assign").addEventListener("click", async () => {
      const val = document.getElementById("rkk-bulk-listing-select").value;
      if (val === "") return alert("Выберите объявление");
      await api("/plots/bulk-assign", {
        method: "POST",
        body: JSON.stringify({ plot_ids: [...selectedIds], listing_id: val === "0" ? null : Number(val) }),
      });
      loadPlots(currentPage);
    });

    document.getElementById("rkk-btn-bulk-status").addEventListener("click", async () => {
      const st = document.getElementById("rkk-bulk-status-select").value;
      if (!st) return alert("Выберите статус");
      await api("/plots/bulk-update", {
        method: "POST",
        body: JSON.stringify({ plot_ids: [...selectedIds], fields: { status: st } }),
      });
      loadPlots(currentPage);
    });

    document.getElementById("rkk-btn-bulk-delete").addEventListener("click", async () => {
      if (!confirm("Удалить выбранные участки (" + selectedIds.size + ")?")) return;
      await api("/plots/bulk-delete", {
        method: "POST",
        body: JSON.stringify({ plot_ids: [...selectedIds] }),
      });
      loadPlots(currentPage);
    });

    // Модалка участка
    const plotModal = document.getElementById("rkk-plot-modal");
    const listingSelect = document.getElementById("plot-listing-id");
    const listingSearch = document.getElementById("plot-listing-search");

    function ensureListingOption(id, title) {
      if (!id || !listingSelect) return;
      const val = String(id);
      let opt = listingSelect.querySelector(`option[value="${val}"]`);
      if (!opt) {
        opt = document.createElement("option");
        opt.value = val;
        opt.textContent = `#${val} — ${title || "Объявление #" + val}`;
        listingSelect.insertBefore(opt, listingSelect.options[1] || null);
      }
      listingSelect.value = val;
    }

    if (listingSearch && listingSelect) {
      let lsTimer = null;
      listingSearch.addEventListener("input", () => {
        clearTimeout(lsTimer);
        const q = listingSearch.value.trim();
        lsTimer = setTimeout(async () => {
          try {
            const currentVal = listingSelect.value;
            const currentText = listingSelect.selectedOptions[0]?.textContent || "";
            const res = await api("/listings/search?q=" + encodeURIComponent(q));
            const items = res.items || [];
            listingSelect.innerHTML = '<option value="">— Без объявления —</option>';
            items.forEach((l) => {
              const opt = document.createElement("option");
              opt.value = String(l.id);
              opt.textContent = `#${l.id} — ${l.title}`;
              listingSelect.appendChild(opt);
            });
            if (currentVal) {
              ensureListingOption(currentVal, currentText.replace(/^#\d+\s*—\s*/, ""));
            }
          } catch {
            // Игнорируем временную ошибку поиска
          }
        }, 250);
      });
    }

    const openPlotModal = (plot = null) => {
      document.getElementById("rkk-plot-modal-title").textContent = plot ? "Редактирование участка #" + plot.id : "Новый участок";
      document.getElementById("plot-id").value = plot ? plot.id : "";
      document.getElementById("plot-cadastral").value = plot?.cadastral_number || "";
      document.getElementById("plot-status").value = plot?.status || "active";
      document.getElementById("plot-area").value = plot?.area ?? "";
      document.getElementById("plot-price-public").value = plot?.price_public ?? "";
      document.getElementById("plot-price-private").value = plot?.price_private ?? "";
      document.getElementById("plot-land-use").value = plot?.land_use_term_id ?? "";
      document.getElementById("plot-land-cat").value = plot?.land_category_term_id ?? "";
      if (listingSearch) listingSearch.value = "";
      if (plot?.listing_id) {
        ensureListingOption(plot.listing_id, plot.listing_title);
      } else {
        listingSelect.value = "";
      }
      document.getElementById("plot-address").value = plot?.address || "";
      document.getElementById("plot-comment").value = plot?.comment || "";
      document.getElementById("plot-polygon").value = plot?.polygon_coords ? JSON.stringify(plot.polygon_coords) : "";
      document.getElementById("rkk-nspd-feedback").textContent = "";
      plotModal.style.display = "flex";
    };

    document.getElementById("rkk-btn-add-plot").addEventListener("click", () => openPlotModal(null));

    tbody.addEventListener("click", async (e) => {
      if (e.target.classList.contains("rkk-edit-plot")) {
        const plot = await api("/plots/" + e.target.dataset.id);
        openPlotModal(plot);
      } else if (e.target.classList.contains("rkk-del-plot")) {
        if (!confirm("Удалить участок #" + e.target.dataset.id + "?")) return;
        await api("/plots/" + e.target.dataset.id, { method: "DELETE" });
        loadPlots(currentPage);
      }
    });

    document.getElementById("rkk-btn-nspd-fetch").addEventListener("click", async () => {
      const cad = document.getElementById("plot-cadastral").value.trim();
      const fb = document.getElementById("rkk-nspd-feedback");
      if (!cad) return alert("Введите кадастровый номер");
      fb.textContent = "Запрос к NSPD (nspd.gov.ru)...";
      try {
        const res = await api("/plots/nspd-lookup", {
          method: "POST",
          body: JSON.stringify({ cadastral_number: cad, bypass_circuit: true }),
        });
        if (res.found && res.data) {
          if (res.data.area_sq_m) document.getElementById("plot-area").value = res.data.area_sq_m;
          if (res.data.address) document.getElementById("plot-address").value = res.data.address;
          if (res.data.polygon_coords) {
            document.getElementById("plot-polygon").value = JSON.stringify(res.data.polygon_coords);
          }
          fb.textContent = "✅ Данные загружены из NSPD (точек полигона: " + (res.data.polygon_coords?.length || 0) + ")";
        } else {
          fb.textContent = "⚠️ " + (res.error || "Участок не найден в NSPD");
        }
      } catch (err) {
        fb.textContent = "❌ " + err.message;
      }
    });

    document.getElementById("rkk-plot-form").addEventListener("submit", async (e) => {
      e.preventDefault();
      const id = document.getElementById("plot-id").value;
      const polyRaw = document.getElementById("plot-polygon").value.trim();
      const payload = {
        cadastral_number: document.getElementById("plot-cadastral").value.trim(),
        status: document.getElementById("plot-status").value,
        area: document.getElementById("plot-area").value || null,
        price_public: document.getElementById("plot-price-public").value || null,
        price_private: document.getElementById("plot-price-private").value || null,
        land_use_term_id: document.getElementById("plot-land-use").value || null,
        land_category_term_id: document.getElementById("plot-land-cat").value || null,
        listing_id: document.getElementById("plot-listing-id").value || null,
        address: document.getElementById("plot-address").value.trim(),
        comment: document.getElementById("plot-comment").value.trim(),
      };
      if (polyRaw) {
        try {
          payload.polygon_coords = JSON.parse(polyRaw);
        } catch {
          return alert("Некорректный JSON полигона");
        }
      } else {
        payload.polygon_coords = null;
      }

      try {
        if (id) {
          await api("/plots/" + id, { method: "PUT", body: JSON.stringify(payload) });
        } else {
          await api("/plots", { method: "POST", body: JSON.stringify(payload) });
        }
        plotModal.style.display = "none";
        loadPlots(currentPage);
      } catch (err) {
        alert(err.message);
      }
    });

    // Массовый импорт JSON (батчевый с прогрессом)
    const importModal = document.getElementById("rkk-import-modal");
    document.getElementById("rkk-btn-open-import").addEventListener("click", () => {
      importItems = [];
      document.getElementById("rkk-import-file").value = "";
      document.getElementById("rkk-import-preview").style.display = "none";
      document.getElementById("rkk-import-progress-wrap").style.display = "none";
      document.getElementById("rkk-import-logs").innerHTML = "";
      document.getElementById("rkk-btn-start-import").disabled = true;
      importModal.style.display = "flex";
    });

    document.getElementById("rkk-import-file").addEventListener("change", async (e) => {
      const file = e.target.files?.[0];
      if (!file) return;
      try {
        const parsed = JSON.parse(await file.text());
        if (!Array.isArray(parsed)) throw new Error("JSON должен содержать массив участков");
        importItems = parsed;
        document.getElementById("rkk-import-count").textContent = String(parsed.length);
        document.getElementById("rkk-import-preview").style.display = "block";
        document.getElementById("rkk-btn-start-import").disabled = parsed.length === 0;
      } catch (err) {
        alert("Ошибка чтения JSON: " + err.message);
      }
    });

    document.getElementById("rkk-btn-start-import").addEventListener("click", async () => {
      const btn = document.getElementById("rkk-btn-start-import");
      const fetchNspd = document.getElementById("rkk-import-fetch-nspd").checked;
      const fill = document.getElementById("rkk-import-progress-fill");
      const statusText = document.getElementById("rkk-import-status-text");
      const logs = document.getElementById("rkk-import-logs");

      btn.disabled = true;
      document.getElementById("rkk-import-progress-wrap").style.display = "block";
      logs.innerHTML = "";

      let created = 0, updated = 0, errors = 0;
      for (let i = 0; i < importItems.length; i++) {
        const item = { ...importItems[i], fetch_nspd: fetchNspd };
        statusText.textContent = `Обработка ${i + 1} / ${importItems.length}: ${item.cadastral_number || "—"}`;
        try {
          const res = await api("/plots/import-item", { method: "POST", body: JSON.stringify(item) });
          if (res.status === "created") created++;
          else if (res.status === "updated") updated++;
          else errors++;
          const badge = res.nspd_status === "success" ? " [NSPD ✓]" : res.nspd_status ? ` [NSPD: ${res.nspd_status}]` : "";
          logs.innerHTML += `<div>${res.status === "error" ? "❌" : "✅"} <strong>${esc(res.cadastral_number)}</strong>: ${esc(res.message)}${badge}</div>`;
        } catch (err) {
          errors++;
          logs.innerHTML += `<div style="color:#dc2626">❌ ${esc(item.cadastral_number)}: ${esc(err.message)}</div>`;
        }
        logs.scrollTop = logs.scrollHeight;
        fill.style.width = Math.round(((i + 1) / importItems.length) * 100) + "%";
      }

      statusText.textContent = `Готово! Создано: ${created}, обновлено: ${updated}, ошибок: ${errors}`;
      loadPlots(1);
    });

    document.querySelectorAll(".rkk-modal-close, .rkk-modal-backdrop").forEach((el) => {
      el.addEventListener("click", () => {
        plotModal.style.display = "none";
        importModal.style.display = "none";
      });
    });

    loadPlots(1);
  }

  // ===== 2. СТРАНИЦА ВЛАДЕЛЬЦЕВ =====
  const ownersTbody = document.getElementById("rkk-owners-tbody");
  if (ownersTbody) {
    async function loadOwners() {
      const data = await api("/owners");
      if (!data.items || data.items.length === 0) {
        ownersTbody.innerHTML = '<tr><td colspan="5">Владельцев пока нет.</td></tr>';
        return;
      }
      ownersTbody.innerHTML = data.items
        .map(
          (o) => `
        <tr>
          <td><strong>${esc(o.name)}</strong></td>
          <td>${esc(o.phone || "—")}</td>
          <td>${esc(o.email || "—")}</td>
          <td>${esc(o.notes || "—")}</td>
          <td>
            <button type="button" class="button button-small button-link-delete rkk-del-owner" data-id="${o.id}">Удалить</button>
          </td>
        </tr>`
        )
        .join("");
    }

    document.getElementById("rkk-btn-add-owner").addEventListener("click", async () => {
      const name = prompt("ФИО владельца:");
      if (!name) return;
      const phone = prompt("Телефон (опционально):") || "";
      const email = prompt("Email (опционально):") || "";
      const notes = prompt("Заметки (опционально):") || "";
      await api("/owners", { method: "POST", body: JSON.stringify({ name, phone, email, notes }) });
      loadOwners();
    });

    ownersTbody.addEventListener("click", async (e) => {
      if (e.target.classList.contains("rkk-del-owner")) {
        if (!confirm("Удалить владельца?")) return;
        await api("/owners/" + e.target.dataset.id, { method: "DELETE" });
        loadOwners();
      }
    });

    loadOwners();
  }

  // ===== 3. СТРАНИЦА НАСТРОЕК (ТЕСТ ПРОКСИ И TELEGRAM) =====
  const checkProxyBtn = document.getElementById("rkk-btn-check-proxy");
  if (checkProxyBtn) {
    checkProxyBtn.addEventListener("click", async () => {
      const out = document.getElementById("rkk-proxy-result");
      const proxy = document.getElementById("rkk-nspd-proxy-input").value.trim();
      out.textContent = "Проверка...";
      try {
        const r = await api("/settings/check-proxy", { method: "POST", body: JSON.stringify({ proxy }) });
        out.textContent = r.success
          ? `✅ OK (IP: ${r.ip || "—"}, ${r.elapsed_ms} мс)`
          : `❌ Ошибка: ${r.error}`;
      } catch (err) {
        out.textContent = "❌ " + err.message;
      }
    });
  }

  const checkTgBtn = document.getElementById("rkk-btn-check-telegram");
  if (checkTgBtn) {
    checkTgBtn.addEventListener("click", async () => {
      const out = document.getElementById("rkk-tg-result");
      out.textContent = "Отправка...";
      try {
        const r = await api("/settings/check-telegram", { method: "POST" });
        out.textContent = r.success
          ? `✅ Отправлено (${r.elapsed_ms} мс, прокси: ${r.proxy || "нет"})`
          : `❌ Ошибка: ${r.error}`;
      } catch (err) {
        out.textContent = "❌ " + err.message;
      }
    });
  }

  const checkEmailBtn = document.getElementById("rkk-btn-check-email");
  if (checkEmailBtn) {
    checkEmailBtn.addEventListener("click", async () => {
      const out = document.getElementById("rkk-email-result");
      out.textContent = "Отправка тестового письма...";
      try {
        const r = await api("/settings/check-email", { method: "POST" });
        const toList = Array.isArray(r.recipients) && r.recipients.length ? r.recipients.join(", ") : "—";
        out.textContent = r.success
          ? `✅ Отправлено на ${toList} (${r.elapsed_ms} мс)`
          : `❌ Ошибка: ${r.error}`;
      } catch (err) {
        out.textContent = "❌ " + err.message;
      }
    });
  }
})();

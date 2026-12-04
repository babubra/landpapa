(function () {
  "use strict";

  const mapEl = document.getElementById("rkk-admin-map");
  if (!mapEl || typeof L === "undefined") return;

  const cfg = window.RkkAdmin || {};
  const statsEl = document.getElementById("rkk-admin-map-stats");

  const osm = L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: "© OpenStreetMap",
  });
  const sat = L.tileLayer(
    "https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
    { maxZoom: 19, attribution: "© Esri" }
  );

  const map = L.map(mapEl, {
    center: [54.7104, 20.4522], // Калининград
    zoom: 10,
    layers: [osm],
    attributionControl: false,
  });

  L.control.layers({ "Карта": osm, "Спутник": sat }).addTo(map);

  const layerGroup = L.layerGroup().addTo(map);
  const statusColors = {
    active: "#22c55e",
    reserved: "#f97316",
    sold: "#ef4444",
  };

  let timer = null;

  async function refreshViewport() {
    const b = map.getBounds();
    const zoom = map.getZoom();
    const qs = new URLSearchParams({
      north: b.getNorth().toFixed(6),
      south: b.getSouth().toFixed(6),
      east: b.getEast().toFixed(6),
      west: b.getWest().toFixed(6),
      zoom: String(zoom),
    });

    try {
      const res = await fetch(cfg.restUrl + "/plots/map?" + qs.toString(), {
        headers: { "X-WP-Nonce": cfg.nonce || "" },
      });
      const data = await res.json();
      layerGroup.clearLayers();

      if (data.mode === "clusters") {
        statsEl.textContent = `В области: ${data.total} уч. (кластеры, zoom ${zoom})`;
        (data.clusters || []).forEach((c) => {
          const icon = L.divIcon({
            className: "rkk-cluster-icon",
            html: String(c.count),
            iconSize: [36, 36],
          });
          const marker = L.marker([c.lat, c.lon], { icon });
          marker.on("click", () => map.setView([c.lat, c.lon], Math.min(15, zoom + 3)));
          marker.bindTooltip(`Всего: ${c.count} (в продаже: ${c.active})`);
          layerGroup.addLayer(marker);
        });
      } else {
        statsEl.textContent = `В области: ${data.total} полигонов (zoom ${zoom})`;
        (data.items || []).forEach((p) => {
          if (!p.polygon_coords || p.polygon_coords.length < 3) return;
          const color = statusColors[p.status] || "#22c55e";
          const poly = L.polygon(p.polygon_coords, {
            color,
            fillColor: color,
            fillOpacity: 0.35,
            weight: 2,
          });
          const sotki = p.area ? (p.area / 100).toFixed(1) + " сот." : "—";
          const price = p.price_public ? Number(p.price_public).toLocaleString("ru-RU") + " ₽" : "—";
          const listingLink = p.listing_id
            ? `<br><a href="post.php?post=${p.listing_id}&action=edit">Объявление #${p.listing_id}</a>`
            : "<br><em>Без объявления</em>";
          poly.bindPopup(`<strong>${p.cadastral_number || "#" + p.id}</strong><br>Площадь: ${sotki}<br>Цена: ${price}${listingLink}`);
          layerGroup.addLayer(poly);
        });
      }
    } catch (err) {
      statsEl.textContent = "Ошибка загрузки карты";
    }
  }

  map.on("moveend zoomend", () => {
    clearTimeout(timer);
    timer = setTimeout(refreshViewport, 250);
  });

  refreshViewport();
})();

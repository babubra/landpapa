import fs from "node:fs";
import path from "node:path";

const themeRoot = process.cwd();
const pluginVendor = path.resolve(themeRoot, "../../plugins/rkk-land/assets/vendor");
const themeVendor = path.resolve(themeRoot, "assets/vendor");

function copyDir(src, dst) {
  fs.mkdirSync(dst, { recursive: true });
  for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
    const s = path.join(src, entry.name);
    const d = path.join(dst, entry.name);
    if (entry.isDirectory()) {
      copyDir(s, d);
    } else {
      fs.copyFileSync(s, d);
    }
  }
}

// 1. Leaflet (в тему и в плагин для админской карты)
const leafletDist = path.join(themeRoot, "node_modules/leaflet/dist");
copyDir(leafletDist, path.join(themeVendor, "leaflet"));
copyDir(leafletDist, path.join(pluginVendor, "leaflet"));

// 2. Leaflet MarkerCluster (в тему)
const mcDist = path.join(themeRoot, "node_modules/leaflet.markercluster/dist");
copyDir(mcDist, path.join(themeVendor, "markercluster"));

// 3. Шрифты Montserrat и Manrope (только нужные веса и latin/cyrillic woff2)
const fontsDir = path.join(themeVendor, "fonts");
fs.mkdirSync(fontsDir, { recursive: true });

const fontSpecs = [
  { pkg: "@fontsource/manrope", family: "Manrope", weights: [400, 500, 600, 700] },
  { pkg: "@fontsource/montserrat", family: "Montserrat", weights: [600, 700, 800] },
];

const cssChunks = [];
for (const spec of fontSpecs) {
  const srcFilesDir = path.join(themeRoot, "node_modules", spec.pkg, "files");
  for (const w of spec.weights) {
    for (const subset of ["cyrillic", "latin"]) {
      const baseName = `${spec.pkg.split("/")[1]}-${subset}-${w}-normal.woff2`;
      const srcFile = path.join(srcFilesDir, baseName);
      if (fs.existsSync(srcFile)) {
        fs.copyFileSync(srcFile, path.join(fontsDir, baseName));
        const range =
          subset === "cyrillic"
            ? "U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116"
            : "U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD";
        cssChunks.push(
          `@font-face{font-family:"${spec.family}";font-style:normal;font-display:swap;font-weight:${w};src:url("./${baseName}") format("woff2");unicode-range:${range};}`
        );
      }
    }
  }
}

fs.writeFileSync(path.join(fontsDir, "fonts.css"), cssChunks.join("\n") + "\n", "utf8");
console.log("Synced Leaflet, MarkerCluster and local fonts:", cssChunks.length, "font-face rules");

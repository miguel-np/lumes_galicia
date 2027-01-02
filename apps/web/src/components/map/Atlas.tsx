import { useEffect } from "react";
import L from "leaflet";
import { ImageOverlay, useMap } from "react-leaflet";
import { municipalities } from "@/lib/fire-data";

// Local overview in Web Mercator. Only use the small-scale labels at regional zooms.
const cities: [string, number, number, number][] = [
  ["A Coruña", 43.36, -8.41, 1],
  ["Lugo", 43.01, -7.56, 1],
  ["Ourense", 42.34, -7.86, 1],
  ["Pontevedra", 42.43, -8.65, 1],
  ["Vigo", 42.23, -8.72, 1],
  ["Santiago de Compostela", 42.88, -8.54, 1],
  ["Ferrol", 43.49, -8.23, 1],
  ["Fisterra", 42.91, -9.26, 2],
  ["Carballo", 43.21, -8.69, 2],
  ["Ribeira", 42.55, -8.99, 2],
  ["Vilagarcía de Arousa", 42.6, -8.77, 3],
  ["Noia", 42.79, -8.88, 3],
  ["Muros", 42.78, -9.06, 3],
  ["Betanzos", 43.28, -8.21, 3],
  ["Ordes", 43.07, -8.41, 3],
  ["Lalín", 42.66, -8.11, 2],
  ["Melide", 42.91, -8.01, 3],
  ["Vilalba", 43.3, -7.68, 2],
  ["Viveiro", 43.66, -7.59, 2],
  ["Ribadeo", 43.54, -7.04, 2],
  ["Ortigueira", 43.68, -7.85, 3],
  ["Sarria", 42.78, -7.41, 2],
  ["Monforte de Lemos", 42.52, -7.51, 2],
  ["O Barco", 42.42, -6.98, 2],
  ["Tui", 42.05, -8.64, 2],
  ["Verín", 41.94, -7.44, 2],
  ["Xinzo de Limia", 42.07, -7.73, 3],
  ["O Carballiño", 42.43, -8.08, 3],
  ["A Fonsagrada", 43.12, -7.07, 3],
  ["Cee", 42.95, -9.19, 3],
  ["Braga", 41.55, -8.43, 1],
  ["Viana do Castelo", 41.69, -8.83, 2],
  ["Chaves", 41.74, -7.47, 2],
  ["Ponferrada", 42.55, -6.6, 1],
  ["Astorga", 42.46, -6.05, 2],
  ["Cangas del Narcea", 43.18, -6.55, 2],
  ["Luarca", 43.54, -6.53, 2],
  ["León", 42.6, -5.57, 1],
  ["PORTUGAL", 41.75, -8.06, 0],
  ["ASTURIAS", 43.35, -6.33, 0],
  ["GALICIA", 42.98, -7.96, 0],
  ["CASTELA E LEÓN", 42.18, -6.22, 0],
  ["Océano Atlántico", 42.87, -9.82, -1],
  ["Mar Cantábrico", 43.9, -7.28, -1],
];
export function Atlas({
  zoom,
  failed,
  reserved,
}: {
  zoom: number;
  failed?: () => void;
  reserved?: L.Point[];
}) {
  const map = useMap();
  useEffect(() => {
    const layer = L.layerGroup().addTo(map);
    const limit = zoom < 7.5 ? 1 : zoom < 8.25 ? 2 : 3;
    const labels = [...cities];
    if (zoom >= 9.5)
      municipalities.forEach((t) => {
        if (!cities.some((c) => c[0] === t.name))
          labels.push([t.name, t.latitude, t.longitude, 4]);
      });
    const boxes: L.Bounds[] =
      reserved?.map((p) => L.bounds(p.subtract([18, 18]), p.add([18, 18]))) ?? [];
    for (const [text, lat, lng, rank] of labels) {
      if (rank > limit && rank !== 4) continue;
      if (zoom > 9 && rank < 1) continue;
      const node = document.createElement("span");
      node.textContent = text;
      const size =
        rank === 1
          ? zoom < 7.5
            ? 12
            : 16
          : rank === 0
            ? 13
            : rank < 0
              ? 15
              : rank === 2
                ? 13
                : 12;
      const width = text.length * size * (rank === 0 ? 0.95 : 0.59);
      const p = map.project([lat, lng], zoom);
      const positions =
        rank === 1
          ? [
              [0, 0],
              [0, -25],
              [0, 25],
              [-width / 2 - 14, 0],
              [width / 2 + 14, 0],
            ]
          : [[0, 0]];
      const offset = positions.find(([x, y]) => {
        const center = p.add([x, y]);
        const box = L.bounds(
          center.subtract([width / 2 + 4, 10]),
          center.add([width / 2 + 4, 10])
        );
        if (boxes.some((b) => b.intersects(box))) return false;
        boxes.push(box);
        return true;
      });
      if (!offset) continue;
      node.style.cssText = `font-family:var(--font-inter),sans-serif;font-size:${size}px;white-space:nowrap;position:absolute;left:${offset[0]}px;top:${offset[1]}px;transform:translate(-50%,-50%);color:${rank < 0 ? "#377ea4" : rank === 0 ? "#617872" : "#364943"};letter-spacing:${rank === 0 ? "3px" : rank < 0 ? "1.5px" : "normal"};font-style:${rank < 0 ? "italic" : "normal"};font-weight:${rank === 1 ? 720 : rank === 0 ? 600 : 510};text-shadow:0 1px 2px white,0 -1px 2px white,1px 0 2px white,-1px 0 2px white`;
      L.marker([lat, lng], {
        interactive: false,
        keyboard: false,
        pane: "overlayPane",
        icon: L.divIcon({ html: node, iconSize: [0, 0], className: "" }),
      }).addTo(layer);
    }
    return () => {
      layer.remove();
    };
  }, [map, zoom, reserved]);
  return (
    <ImageOverlay
      url="/galicia.webp"
      bounds={[
        [40, -12],
        [45, -4],
      ]}
      pane="tilePane"
      zIndex={-1}
      eventHandlers={failed ? { error: failed } : undefined}
      attribution='<a href="/cartografia.txt" target="_blank">IGN · IET · Natural Earth</a>'
    />
  );
}

import L from "leaflet";
import { areaColor, type LocationItem } from "@/lib/fire-data";
import { severityColors } from "@/lib/domain-presentation";

export function groupPoints(items: LocationItem[], zoom: number) {
  const groups: { item: LocationItem; point: L.Point; count: number }[] = [];
  for (const item of items) {
    const point = L.CRS.EPSG3857.latLngToPoint(
      L.latLng(item.latitude, item.longitude),
      zoom
    );
    const nearby = groups.find(
      (g) => point.distanceTo(g.point) < 49 && g.item.kind === item.kind
    );
    if (nearby) nearby.count++;
    else groups.push({ point, item, count: 1 });
  }
  return groups;
}

export function markerIcon(item: LocationItem, count: number, selected = false) {
  const color =
    count > 1 && item.kind === "history"
      ? "#ce5223"
      : item.kind === "history"
        ? areaColor(item.area)
        : item.kind === "report"
          ? severityColors[item.severity]
          : item.kind === "bulletin"
            ? "#ad1535"
            : item.kind === "satellite"
              ? "#8743ae"
              : "#126950";
  const symbol =
    item.kind === "satellite"
      ? '<circle cx="12" cy="12" r="8" fill="none" stroke="white" stroke-width="2"/><circle cx="12" cy="12" r="4"/>'
      : item.kind === "place"
        ? '<circle cx="12" cy="12" r="5"/>'
        : '<path d="M12 1C13 7 4 9 4 15a8 8 0 1 0 16 0c0-3-1-6-4-8 .3 2-.3 3-1.3 4C16 6 14 3 12 1Z"/><path fill="' +
          color +
          '" d="M12 12c.5 3-3.5 4-3 7a3 3 0 0 0 6 0c0-3-2-5-3-7Z"/>';
  const size = count > 1 ? 34 : 31;
  if (selected && item.kind === "history")
    return L.divIcon({
      iconAnchor: [15, 38],
      iconSize: [30, 38],
      className: "",
      html: `<svg width="30" height="38" viewBox="0 0 30 38" style="filter:drop-shadow(0 2px 3px #0004)"><path fill="${color}" stroke="#fff" stroke-width="2" d="M15 37C10 30 1 24 1 15a14 14 0 1 1 28 0c0 9-9 15-14 22Z"/><g transform="translate(3 3)" fill="white">${symbol}</g></svg>`,
    });
  return L.divIcon({
    iconSize: [size, size],
    className: "",
    html: `<div style="width:100%;height:100%;background:${color};border:2px solid white;color:white;display:grid;place-items:center;border-radius:100%;font:700 15px var(--font-inter),sans-serif;box-shadow:0 2px 6px #40210052,0 0 0 ${count > 1 ? 4 : 3}px ${color}38">${count > 1 ? count : '<svg width="21" height="21" viewBox="0 0 24 24" fill="white">' + symbol + "</svg>"}</div>`,
  });
}

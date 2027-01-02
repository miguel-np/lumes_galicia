import { z } from "zod";
import records from "./effis.json";
import towns from "./towns.json";
import type { FireReport } from "./adapters";

export const regions: Record<string, string> = {
  "12": "Galicia",
  "15": "A Coruña",
  "27": "Lugo",
  "32": "Ourense",
  "36": "Pontevedra",
};
export const municipalities = towns.map((town) => ({
  ...town,
  region: town.id.slice(0, 2),
  kind: "place" as const,
}));
const byId = new Map(municipalities.map((t) => [t.id, t]));
export const archive = records.map((record) => {
  const town = byId.get(record.town)!;
  return { ...record, kind: "history" as const, name: town.name, region: town.region };
});

export type Point = { latitude: number; longitude: number };
export function reportItem(report: FireReport) {
  return {
    ...report,
    kind: "report" as const,
    name: report.municipality || "Concello sen identificar",
    region: Object.keys(regions).find((k) => regions[k] === report.province) ?? "12",
  };
}
const instant = z.iso.datetime({ offset: true });
const detection = z.object({
  detection_id: z.string().min(1),
  latitude: z.number().min(41).max(44),
  longitude: z.number().min(-9.5).max(-6.5),
  satellite: z.string(),
  confidence: z.enum(["l", "n", "h"]),
  observed_at: instant,
  frp: z.number().nonnegative(),
});
export const snapshot = z
  .object({
    status: z.enum(["available", "empty"]),
    provider: z.literal("NASA FIRMS"),
    source: z.literal("VIIRS_NOAA20_NRT"),
    fetched_at: instant,
    count: z.number().int().nonnegative(),
    fires: z.array(detection),
  })
  .refine((v) => v.fires.length === v.count && (v.status === "empty") === (v.count === 0))
  .transform((v) => ({
    ...v,
    fires: v.fires.map((d) => ({
      ...d,
      id: d.detection_id,
      kind: "satellite" as const,
      name: "Detección térmica",
      region: "12",
    })),
  }));

export type LocationItem =
  | import("./bulletins").Bulletin
  | (typeof archive)[number]
  | (typeof municipalities)[number]
  | ReturnType<typeof reportItem>
  | z.infer<typeof snapshot>["fires"][number];

export function normalize(text: string) {
  return text
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim();
}
export function formatDate(date: string) {
  if (date.length === 10) {
    const [year, month, day] = date.split("-");
    const months = [
      "xan",
      "feb",
      "mar",
      "abr",
      "mai",
      "xuñ",
      "xul",
      "ago",
      "set",
      "out",
      "nov",
      "dec",
    ];
    return Number(day) + " " + months[Number(month) - 1] + " " + year;
  }
  return new Date(date).toLocaleString(["gl-ES", "es-ES"], {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "Europe/Madrid",
  });
}
export function hectares(area: number) {
  return (
    area
      .toString()
      .replace(".", ",")
      .replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " ha"
  );
}
export function areaColor(area: number) {
  return area >= 1000 ? "#c83230" : area >= 100 ? "#eb5722" : "#f2921b";
}

export const series = z.object({
  status: z.enum(["partial", "available"]),
  region_code: z.string(),
  attribution: z.string().min(1),
  years: z.array(
    z.object({
      year: z.number().int(),
      status: z.string(),
      table: z.union([z.literal(238), z.literal(3726)]),
      source_url: z.string().startsWith("https://www.ige.gal/"),
      retrieved_at: instant.nullable(),
      data: z
        .object({ datos: z.array(z.array(z.union([z.string(), z.number()]))) })
        .nullable(),
    })
  ),
});

// Compare representative points, not distance to a fire front or a boundary.
export function distanceKm(a: Point, b: Point) {
  const rad = Math.PI / 180;
  const h =
    Math.sin(((a.latitude - b.latitude) * rad) / 2) ** 2 +
    Math.cos(a.latitude * rad) *
      Math.cos(b.latitude * rad) *
      Math.sin(((a.longitude - b.longitude) * rad) / 2) ** 2;
  return 12742 * Math.asin(Math.sqrt(h));
}

export const xuntaNotices = z.object({
  status: z.literal("available"),
  coverage: z.literal("limited_recent_news"),
  retrieved_at: instant,
  candidates: z
    .array(
      z.object({
        notice_id: z.string().regex(/^\d{6}$/),
        source_url: z
          .string()
          .regex(
            /^https:\/\/www\.xunta\.gal\/gl\/notas-de-prensa\/-\/nova\/\d{6}\/[a-z0-9-]+$/
          ),
        published_at: instant,
      })
    )
    .max(100),
});

export const thermalHistory = z
  .object({
    status: z.literal("available"),
    provider: z.literal("NASA FIRMS"),
    metric: z.literal("satellite_thermal_detections"),
    window_end: instant,
    window_hours: z.literal(72),
    radius_m: z.literal(15000),
    truncated: z.boolean(),
    observations: z.array(detection).max(100),
  })
  .transform((history) => ({
    ...history,
    observations: history.observations.map((observation) => ({
      ...observation,
      id: observation.detection_id,
      name: "Detección térmica",
      kind: "satellite" as const,
      region: "12",
    })),
  }));

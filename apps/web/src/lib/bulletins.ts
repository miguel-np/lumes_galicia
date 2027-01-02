import { z } from "zod";

// A same-origin, editorially reviewed feed. Only the publisher can establish
// the link between a bulletin, a location and a fire behaviour forecast.
const time = z.iso.datetime({ offset: true });
const source = z.url().refine((value) => {
  const url = new URL(value);
  return (
    url.protocol === "https:" &&
    !url.username &&
    !url.password &&
    !url.port &&
    ["mediorural.xunta.gal", "www.xunta.gal", "www.miteco.gob.es"].includes(url.hostname)
  );
});
const point = {
  latitude: z.number().min(41).max(44),
  longitude: z.number().min(-9.5).max(-6.5),
};
// Single exterior WGS84 GeoJSON ring per frame. Missing geometry is allowed.
const outlinePosition = z.tuple([point.longitude, point.latitude]);
const perimeter = z
  .array(outlinePosition)
  .min(4)
  .max(2000)
  .refine((ring) => {
    const [lon, lat] = ring[0];
    const last = ring[ring.length - 1];
    if (last[0] !== lon || last[1] !== lat) return false;

    // Reject rings with zero signed area.
    let area = 0;
    for (let i = 1; i < ring.length; i++) {
      const [x0, y0] = ring[i - 1];
      const [x1, y1] = ring[i];
      area += (x0 - lon) * (y1 - lat) - (x1 - lon) * (y0 - lat);
    }
    return Math.abs(area) > 1e-10;
  });
const frame = z.object({
  ...point,
  time,
  speedKmh: z.number().nonnegative(),
  bearing: z.number().min(0).lt(360),
  perimeter: perimeter.optional(),
});
const projection = z.object({
  model: z.string().trim().min(1),
  source,
  issuedAt: time,
  validUntil: time,
  uncertainty: z.string().trim().min(1),
  frames: z.array(frame).min(2).max(48),
});
const update = z.object({
  time,
  source,
  summary: z.string().trim().min(1),
  state: z.enum(["activo", "estabilizado", "controlado", "extinguido"]),
});
const bulletin = z.object({
  ...point,
  id: z.string().min(1),
  name: z.string().trim().min(1),
  region: z.enum(["15", "27", "32", "36"]),
  precision: z.string().trim().min(1),
  updates: z.array(update).min(1),
  forecast: z.unknown().optional(),
});
export type Projection = z.infer<typeof projection>;
export type Frame = z.infer<typeof frame>;
function ordered(rows: { time: string }[]) {
  return rows.every((r, i) => !i || Date.parse(r.time) > Date.parse(rows[i - 1].time));
}
function validForecast(raw: unknown, latest: z.infer<typeof update>, now: number) {
  const result = projection.safeParse(raw);
  if (!result.success || latest.state !== "activo") return null;
  const forecast = result.data;
  const start = Date.parse(forecast.issuedAt),
    end = Date.parse(forecast.validUntil);
  if (
    start < Date.parse(latest.time) ||
    start > now ||
    end <= now ||
    end - start > 86400000 ||
    !ordered(forecast.frames)
  )
    return null;
  const frames = forecast.frames.filter(
    (f) => Date.parse(f.time) >= now && Date.parse(f.time) <= end
  );
  return frames.length > 1 ? { ...forecast, frames } : null;
}
export function readBulletins(raw: unknown, now = Date.now()) {
  const { asOf, incidents } = z
    .object({ asOf: time, incidents: z.array(bulletin).max(500) })
    .parse(raw);
  const age = now - Date.parse(asOf);
  if (
    age < 0 ||
    age > 1800000 ||
    new Set(incidents.map((i) => i.id)).size !== incidents.length
  )
    throw new Error("Invalid bulletin snapshot");
  return {
    asOf,
    incidents: incidents.map((i) => {
      const latest = i.updates[i.updates.length - 1];
      if (!ordered(i.updates) || Date.parse(latest.time) > Date.parse(asOf))
        throw new Error("Invalid bulletin chronology");
      return {
        ...i,
        kind: "bulletin" as const,
        id: "official-" + i.id,
        latest,
        forecast: validForecast(i.forecast, latest, now),
      };
    }),
  };
}
export type Bulletin = ReturnType<typeof readBulletins>["incidents"][number];

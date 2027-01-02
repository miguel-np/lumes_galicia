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
  model: z.string().trim().min(1).max(200),
  source,
  issuedAt: time,
  validUntil: time,
  uncertainty: z.string().trim().min(1).max(2000),
  frames: z.array(frame).min(2).max(48),
});
const update = z.object({
  time,
  source,
  summary: z.string().trim().min(1).max(2000),
  state: z.enum(["activo", "estabilizado", "controlado", "extinguido"]),
});
const bulletin = z.object({
  ...point,
  id: z.string().min(1).max(120),
  name: z.string().trim().min(1).max(200),
  region: z.enum(["15", "27", "32", "36"]),
  precision: z.string().trim().min(1).max(300),
  updates: z.array(update).min(1).max(1000),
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
export function parseBulletinSnapshot(raw: unknown, now = Date.now()) {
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
  for (const incident of incidents) {
    const latest = incident.updates[incident.updates.length - 1];
    if (!ordered(incident.updates) || Date.parse(latest.time) > Date.parse(asOf)) {
      throw new Error("Invalid bulletin chronology");
    }
  }
  return { asOf, incidents };
}

export function readBulletins(raw: unknown, now = Date.now()) {
  const { asOf, incidents } = parseBulletinSnapshot(raw, now);
  return {
    asOf,
    incidents: incidents.map((i) => {
      const latest = i.updates[i.updates.length - 1];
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

type Part = z.infer<typeof update>;

function reviewForecast(model: Projection, latest: Part, reviewedAt: number) {
  const issued = Date.parse(model.issuedAt);
  const end = Date.parse(model.validUntil);
  if (
    latest.state !== "activo" ||
    issued < Date.parse(latest.time) ||
    issued > reviewedAt ||
    end <= issued ||
    end - issued > 86400000 ||
    !ordered(model.frames) ||
    model.frames.some((frame) => {
      const time = Date.parse(frame.time);
      return time < issued || time > end;
    })
  ) {
    throw new Error("Forecast chronology or incident state is inconsistent");
  }
  return model;
}

export function parseReviewedBulletins(raw: unknown, now: number) {
  const { asOf, incidents } = parseBulletinSnapshot(raw, now);
  return {
    asOf,
    incidents: incidents.map(({ forecast, ...incident }) => {
      if (forecast === undefined || forecast === null) return incident;
      const latest = incident.updates[incident.updates.length - 1];
      return {
        ...incident,
        forecast: reviewForecast(projection.parse(forecast), latest, Date.parse(asOf)),
      };
    }),
  };
}

export function applyForecastArtifact(raw: unknown, published: unknown, now: number) {
  const artifact = z
    .object({
      incidentId: bulletin.shape.id,
      partTime: time,
      partSource: source,
      forecast: projection,
    })
    .parse(raw);
  const snapshot = parseBulletinSnapshot(published, now);
  const incident = snapshot.incidents.find((i) => i.id === artifact.incidentId);
  const latest = incident?.updates.at(-1);
  if (
    !incident ||
    !latest ||
    Date.parse(latest.time) !== Date.parse(artifact.partTime) ||
    latest.source !== artifact.partSource
  ) {
    throw new Error("The referenced incident and part are no longer current");
  }

  const model = reviewForecast(artifact.forecast, latest, now);
  const usable = validForecast(model, latest, now);
  if (!usable) throw new Error("Forecast has fewer than two current frames");
  const previous = projection.safeParse(incident.forecast);
  if (
    previous.success &&
    Date.parse(previous.data.issuedAt) >= Date.parse(model.issuedAt)
  ) {
    if (JSON.stringify(previous.data) === JSON.stringify(model)) return null;
    throw new Error(
      "Forecast is older than or conflicts with the model already published"
    );
  }
  incident.forecast = model;
  return snapshot;
}

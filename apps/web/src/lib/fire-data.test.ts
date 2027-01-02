import { describe, it, expect } from "vitest";
import { archive, distanceKm, municipalities, snapshot, normalize } from "./fire-data";
import { parseForecast, windTo, windLabel } from "./forecast";
import { readBulletins } from "./bulletins";

const current = {
  time: 1800000900,
  wind_speed_10m: 5,
  wind_direction_10m: 270,
  relative_humidity_2m: 55,
  temperature_2m: 17,
};
const units = { wind_speed_10m: "km/h", temperature_2m: "°C" };
const forecast = {
  current,
  current_units: units,
  hourly_units: units,
  hourly: Object.fromEntries(
    Object.entries(current).map(([field, value]) => [
      field,
      Array.from({ length: 14 }, (_, i) =>
        field === "time" ? 1800000000 + 3600 * i : value
      ),
    ])
  ),
};
describe("Weather", () => {
  it("animates the next twelve hours in the direction the wind travels", () => {
    const rows = parseForecast(forecast, current.time * 1000);
    expect(rows).toHaveLength(13);
    expect(rows[1].time).toBe(1800003600);
    expect(windTo(rows[0])).toBe(90);
    expect(windLabel({ ...rows[0], wind_speed_10m: 0 })).toBe("Calma");
  });
  it("rejects stale forecasts, missing hours and inconsistent units", () => {
    expect(() => parseForecast(forecast, 0)).toThrow();
    for (const bad of [
      { hourly_units: { ...units, wind_speed_10m: "m/s" } },
      { hourly: { ...forecast.hourly, time: [] } },
    ]) {
      expect(() => parseForecast({ ...forecast, ...bad }, current.time * 1000)).toThrow();
    }
  });
});

describe("Map sources", () => {
  it("distinguishes a valid empty thermal snapshot from a failed feed", () => {
    const empty = {
      status: "empty",
      source: "VIIRS_NOAA20_NRT",
      provider: "NASA FIRMS",
      count: 0,
      fires: [],
      fetched_at: "2025-01-01T10:00:00Z",
    };
    expect(snapshot.parse(empty).count).toBe(0);
    expect(snapshot.safeParse({ ...empty, status: "stale" }).success).toBe(false);
    expect(snapshot.safeParse({ ...empty, count: 1 }).success).toBe(false);
  });
  it("indexes distinct records by a known municipality", () => {
    expect(municipalities).toHaveLength(313);
    expect(normalize("A Coruña")).toBe("a coruna");
    expect(new Set(archive.map((a) => a.id)).size).toBe(archive.length);
    expect(archive.every((a) => a.perimeter.length && a.name && a.area >= 20)).toBe(true);
    expect(
      distanceKm({ latitude: 42, longitude: -8 }, { latitude: 43, longitude: -8 })
    ).toBeCloseTo(111.195, 2);
  });
});
const source = "https://mediorural.xunta.gal/test";
const asOf = "2025-01-01T09:00:00Z";
const point = { latitude: 42.5, longitude: -8 };
const frame = { ...point, bearing: 260, speedKmh: 1.2 };
const model = {
  model: "Test",
  issuedAt: asOf,
  source,
  validUntil: "2025-01-01T12:00:00Z",
  uncertainty: "Test",
  frames: [
    { ...frame, time: "2025-01-01T10:00:00Z" },
    { ...frame, time: "2025-01-01T11:00:00Z" },
  ],
};
const update = { time: asOf, summary: "Test", state: "activo", source };
const bulletin = {
  ...point,
  id: "test",
  name: "Test",
  region: "15",
  precision: "Test",
  updates: [update],
  forecast: model,
};
const read = (incident: unknown, now = Date.parse(asOf)) =>
  readBulletins({ asOf, incidents: [incident] }, now).incidents[0];
describe("Published forecasts", () => {
  it("uses only reported frames for an active bulletin", () => {
    expect(read(bulletin).forecast?.frames).toEqual(model.frames);
    expect(
      read({ ...bulletin, updates: [{ ...update, state: "extinguido" }] }).forecast
    ).toBeNull();
    expect(
      read({ ...bulletin, forecast: { ...model, source: "https://example.com" } })
        .forecast
    ).toBeNull();
    expect(
      read({
        ...bulletin,
        forecast: { ...model, frames: model.frames.slice().reverse() },
      }).forecast
    ).toBeNull();
  });
  it("renders a published forecast perimeter only when its coordinate ring is valid", () => {
    const perimeter = [
      [-8.01, 42.51],
      [-8, 42.51],
      [-8, 42.52],
      [-8.01, 42.51],
    ];
    const withOutline = {
      ...bulletin,
      forecast: {
        ...model,
        frames: model.frames.map((frame) => ({ ...frame, perimeter })),
      },
    };
    expect(read(withOutline).forecast?.frames[0].perimeter).toEqual(perimeter);
    perimeter[3] = [-8.02, 42.52];
    expect(read(withOutline).forecast).toBeNull();
  });
  it("rejects stale or unattributed reports", () => {
    expect(() => read(bulletin, Date.parse(asOf) + 1800001)).toThrow();
    expect(() =>
      read({
        ...bulletin,
        updates: [{ ...update, source: "https://www.xunta.gal.example.com" }],
      })
    ).toThrow();
  });
});

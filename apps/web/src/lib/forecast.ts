import { z } from "zod";
const speed = z.number().nonnegative();
const angle = z.number().min(0).max(360);
const humidity = z.number().min(0).max(100);
const time = z.number().int().positive();
const forecast = z.object({
  current: z.object({
    time,
    temperature_2m: z.number(),
    relative_humidity_2m: humidity,
    wind_speed_10m: speed,
    wind_direction_10m: angle,
  }),
  hourly: z.object({
    time: z.array(time),
    temperature_2m: z.array(z.number()),
    relative_humidity_2m: z.array(humidity),
    wind_speed_10m: z.array(speed),
    wind_direction_10m: z.array(angle),
  }),
  current_units: z.object({
    wind_speed_10m: z.literal("km/h"),
    temperature_2m: z.literal("°C"),
  }),
  hourly_units: z.object({
    wind_speed_10m: z.literal("km/h"),
    temperature_2m: z.literal("°C"),
  }),
});

export function parseForecast(raw: unknown, now = Date.now()) {
  const { current, hourly } = forecast.parse(raw);
  if (
    Math.abs(now - current.time * 1000) > 3600000 ||
    Object.values(hourly).some((items) => items.length !== hourly.time.length)
  )
    throw new Error("Invalid forecast");
  const future = hourly.time
    .map((time, i) => ({
      time,
      temperature_2m: hourly.temperature_2m[i],
      relative_humidity_2m: hourly.relative_humidity_2m[i],
      wind_speed_10m: hourly.wind_speed_10m[i],
      wind_direction_10m: hourly.wind_direction_10m[i],
    }))
    .filter((h) => h.time > current.time)
    .slice(0, 12);
  if (
    future.length !== 12 ||
    future.some(
      (h, i) => h.time !== Math.floor(current.time / 3600) * 3600 + (i + 1) * 3600
    )
  )
    throw new Error("Incomplete forecast");
  return [current, ...future];
}
export type Weather = ReturnType<typeof parseForecast>[number];
export function windTo(w: Weather) {
  return (w.wind_direction_10m + 180) % 360;
}
export function windLabel(w: Weather) {
  if (!w.wind_speed_10m) return "Calma";
  const direction = ["N", "NE", "L", "SE", "S", "SO", "O", "NO"][
    Math.round(windTo(w) / 45) % 8
  ];
  return w.wind_speed_10m.toLocaleString("gl-ES") + " km/h cara ao " + direction;
}

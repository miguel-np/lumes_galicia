import { test, expect } from "@playwright/test";

test.beforeEach(async ({ page }) => {
  await page.route(/\/api\/(firms|reports|official)\b/, (route) => route.abort());
  await page.route(/tile\.openstreetmap\.org/, (route) => route.abort());
});
test("keeps historical perimeters usable without external maps or backend", async ({
  page,
}) => {
  await page.goto("/");
  await expect(
    page.getByRole("heading", { name: "Histórico de incendios" })
  ).toBeVisible();
  await expect(page.locator(".leaflet-image-layer")).toBeVisible();
  await page.getByLabel("Ano", { exact: true }).selectOption("2024");
  await expect(page.getByText("24 rexistros", { exact: true })).toBeVisible();
  await page.getByLabel("Ano", { exact: true }).selectOption("2025");
  await page
    .getByRole("button", { name: /^Melón.*36 ha/ })
    .first()
    .click();
  await expect(
    page.locator(".leaflet-overlay-pane path.leaflet-interactive")
  ).toHaveCount(1);
  await expect(page.getByRole("link", { name: "Street View" })).toHaveAttribute(
    "href",
    /viewpoint=42\.2599,-8\.23773/
  );
  await page.getByRole("button", { name: "Zona", exact: true }).click();
  await expect(page.getByText("Outros rexistros no concello")).toBeVisible();
  await expect(page.getByText("IGE · Provincia de Ourense")).toBeVisible();
});
test("shows local coverage and steps through modelled wind on mobile", async ({
  page,
  context,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await context.grantPermissions(["geolocation"]);
  await context.setGeolocation({ latitude: 42.2589, longitude: -8.2391 });
  const now = Math.floor(Date.now() / 3600000) * 3600;
  const units = { wind_speed_10m: "km/h", temperature_2m: "°C" };
  const current = {
    time: now,
    wind_speed_10m: 5,
    wind_direction_10m: 270,
    relative_humidity_2m: 55,
    temperature_2m: 17,
  };
  const hourly = Object.fromEntries(
    Object.entries(current).map(([field, value]) => [
      field,
      Array.from({ length: 14 }, (_, i) =>
        field === "time" ? now + 3600 * i : field === "wind_speed_10m" ? value + i : value
      ),
    ])
  );
  await page.route("https://api.open-meteo.com/**", (route) => {
    expect(new URL(route.request().url()).searchParams.get("latitude")).toBe("42.26");
    return route.fulfill({
      json: { current, current_units: units, hourly_units: units, hourly },
    });
  });
  await page.goto("/");
  await page.getByRole("button", { name: "A miña zona", exact: true }).click();
  await expect(page.getByText("Nun radio de 15 km")).toBeVisible();
  await page.getByRole("button", { name: "Tempo", exact: true }).click();
  await expect(page.getByText("Vento · 5 km/h cara ao L")).toBeVisible();
  await page.getByRole("button", { name: "Animar vento" }).click();
  await expect(page.getByText("Vento · 6 km/h cara ao L")).toBeVisible();
  await page.getByRole("button", { name: "Pausar vento" }).click();
  await expect(page.getByRole("button", { name: "Avance", exact: true })).toHaveCount(0);
  await expect(page.locator(".leaflet-marker-pane svg").first()).toBeInViewport();
});
test("searches without accents and distinguishes unavailable data", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("textbox", { name: "Buscar concello" }).fill("a coruna");
  await page
    .getByRole("search")
    .getByRole("button", { name: /A Coruña/ })
    .click();
  await expect(page.getByRole("heading", { name: "A Coruña" })).toBeVisible();
  await expect(page.getByText("Sen datos actuais de satélite.")).toBeVisible();
});

test("keeps thermal observations distinct from official fires", async ({ page }) => {
  const fetched_at = new Date().toISOString();
  await page.route(/\/api\/firms\/hotspots/, (route) =>
    route.fulfill({
      json: {
        status: "available",
        provider: "NASA FIRMS",
        source: "VIIRS_NOAA20_NRT",
        fetched_at,
        count: 1,
        fires: [
          {
            detection_id: "observation",
            latitude: 42.26,
            longitude: -8.24,
            observed_at: fetched_at,
            satellite: "NOAA-20",
            confidence: "n",
            frp: 10,
          },
        ],
      },
    })
  );
  await page.goto("/");
  await page.getByRole("button", { name: /Detección térmica.*10 MW/ }).click();
  await expect(page.getByText(/Non confirma un incendio/)).toBeVisible();
  await expect(page.getByRole("button", { name: "Avance", exact: true })).toHaveCount(0);
  await page.getByRole("button", { name: "Zona", exact: true }).click();
  await expect(page.getByRole("button", { name: /18 out 2025.*36 ha/ })).toBeVisible();
});

test("links to Xunta notices and maps archived thermal observations separately", async ({
  page,
}) => {
  const now = new Date();
  const prior = new Date(now.getTime() - 172800000).toISOString();
  await page.route(/\/api\/official\/xunta\/notices/, (route) =>
    route.fulfill({
      json: {
        status: "available",
        coverage: "limited_recent_news",
        retrieved_at: now.toISOString(),
        candidates: [
          {
            notice_id: "012345",
            published_at: prior,
            source_url:
              "https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/nota-ficticia",
          },
        ],
      },
    })
  );
  await page.route(/\/api\/firms\/history\?/, (route) =>
    route.fulfill({
      json: {
        status: "available",
        metric: "satellite_thermal_detections",
        provider: "NASA FIRMS",
        window_end: now.toISOString(),
        window_hours: 72,
        radius_m: 15000,
        truncated: false,
        observations: [
          {
            detection_id: "archived-test",
            latitude: 43.32,
            longitude: -8.43,
            observed_at: prior,
            satellite: "NOAA-20",
            confidence: "n",
            frp: 7,
          },
        ],
      },
    })
  );
  await page.goto("/map");
  await page.getByText("Comunicados de Medio Rural", { exact: true }).click();
  await expect(page.getByRole("link", { name: /Nota 012345/ })).toBeVisible();
  await expect(page.locator(".leaflet-marker-pane .leaflet-marker-icon")).toHaveCount(0);
  await page.getByRole("textbox", { name: "Buscar concello" }).fill("a coruna");
  await page
    .getByRole("search")
    .getByRole("button", { name: /A Coruña/ })
    .click();
  await page.getByRole("button", { name: "Zona", exact: true }).click();
  await expect(
    page.getByRole("heading", { name: "Observacións térmicas próximas" })
  ).toBeVisible();
  await expect(page.getByText(/km · 7 MW/)).toBeVisible();
  await page.locator(".leaflet-overlay-pane path[fill='#7546a2']").click();
  await expect(page.getByText("Observación arquivada · NASA FIRMS")).toBeVisible();
});

import { test, expect } from "@playwright/test";

test.describe("Home Page", () => {
  test("loads the landing page with map", async ({ page }) => {
    const aggregateRequests: string[] = [];
    const severityRequests: string[] = [];
    page.on("request", (request) => {
      const url = new URL(request.url());
      if (url.pathname === "/api/reports/statistics") aggregateRequests.push(request.url());
      if (url.pathname === "/api/reports" && url.searchParams.has("severity")) severityRequests.push(request.url());
    });
    await page.goto("/");
    await expect(page.getByText("LumeGalicia")).toBeVisible();
    await expect(
      page.getByRole("link", { name: "Reportar incendio" }),
    ).toBeVisible();
    await expect(page.getByText("Avisos publicados · 24 h")).toBeVisible();
    await expect(page.getByText("Non é un reconto de incendios activos.")).toBeVisible();
    await expect(page.getByText(/^Total: \d+$/)).toBeVisible();
    expect(aggregateRequests).toHaveLength(1);
    expect(severityRequests).toHaveLength(0);
  });

  test("shows mobile menu toggle on small viewport", async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 667 });
    await page.goto("/");
    await expect(page.getByLabel("Menú")).toBeVisible();
  });

  test("navigates to map page", async ({ page }) => {
    await page.goto("/");
    await page.getByRole("link", { name: "Mapa" }).click();
    await expect(page).toHaveURL("/map");
  });

  test("redirects to login when accessing perfil unauthenticated", async ({
    page,
  }) => {
    await page.goto("/perfil");
    await expect(page).toHaveURL(/\/auth\/login/);
  });
});

test.describe("Public safety", () => {
  for (const width of [280, 320, 375, 768, 1440]) {
    test(`shows official safety channels before interacting at ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      const riskRequests: string[] = [];
      page.on("request", (request) => {
        if (new URL(request.url()).pathname === "/api/municipalities/risks") riskRequests.push(request.url());
      });
      await page.goto("/");
      const safety = page.getByRole("region", { name: "Información de seguridade" });
      await expect(safety.getByRole("link", { name: "085" })).toHaveAttribute("href", "tel:085");
      await expect(safety.getByRole("link", { name: "112" })).toHaveAttribute("href", "tel:112");
      await expect(safety.getByRole("link", { name: "085" })).toBeInViewport();
      await expect(safety.getByRole("link", { name: "112" })).toBeInViewport();
      await expect(safety).toHaveCSS("background-color", "rgb(19, 24, 36)");
      await expect(safety.getByRole("link", { name: "085" })).toHaveCSS("color", "rgb(253, 230, 138)");
      const map = page.locator(".leaflet-container");
      await expect(map).toBeVisible();
      const bounds = await map.boundingBox();
      expect(bounds?.width).toBeGreaterThanOrEqual(200);
      expect(bounds?.height).toBeGreaterThanOrEqual(200);
      await expect(safety.getByText("O mapa non indica que unha zona sexa segura.", { exact: false })).toBeVisible();
      await expect(safety.getByRole("link", { name: "IRDI oficial" })).toHaveAttribute("href", "https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi");
      await expect(page.getByRole("button", { name: "Amosar risco municipal" })).toHaveCount(0);
      await page.goto("/map?report=true");
      await expect(page.getByRole("heading", { name: "Reportar incendio forestal" })).toBeVisible();
      const disclaimer = page.getByRole("region", { name: "Antes de enviar un aviso" });
      await expect(disclaimer.getByRole("link", { name: "085" })).toBeVisible();
      await expect(disclaimer.getByRole("link", { name: "112" })).toBeVisible();
      await expect(disclaimer.getByRole("link", { name: "085" })).toBeInViewport();
      await expect(disclaimer.getByRole("link", { name: "112" })).toBeInViewport();
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
      await expect(disclaimer.getByText("Enviar un aviso aquí non contacta cos servizos de emerxencias.", { exact: false })).toBeVisible();
      expect(riskRequests).toHaveLength(0);
    });
  }
});

test("explains detail provenance instead of presenting it as official", async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 800 });
  await page.goto("/map");
  await expect(page.locator(".leaflet-container")).toBeVisible();
  await page.getByRole("button", { name: "Amosar lista de avisos" }).click();
  await page.getByRole("button", { name: /Columna de humo visible/ }).click();
  await expect(page.getByRole("heading", { name: "Detalles do aviso" })).toBeVisible();
  const detail = page.getByRole("region", { name: "Información de seguridade" }).last();
  await expect(detail.getByText("Non é unha confirmación oficial", { exact: false })).toBeVisible();
  await expect(detail.getByRole("link", { name: "085" })).toBeVisible();
  await expect(detail.getByRole("link", { name: "112" })).toBeVisible();
  await expect(detail.getByRole("link", { name: "085" })).toBeInViewport();
  await expect(detail.getByRole("link", { name: "112" })).toBeInViewport();
  await expect(page.getByText("Publicado na plataforma", { exact: true })).toBeVisible();
});

test("explicitly shows unavailable data without withdrawing the safety warning", async ({ page }) => {
  await page.route(/\/api\/reports(\?|$)/, (route) => route.abort());
  await page.goto("/");
  await expect(page.getByText("Datos dos avisos non dispoñibles.")).toBeVisible();
  await expect(page.getByText("O mapa non indica que unha zona sexa segura.", { exact: false })).toBeVisible();
});

test("filters by the canonical severity and never conflates an extra extreme category", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/map");
  const filter = page.getByLabel("Severidade do aviso");
  await expect(filter.locator("option")).toHaveCount(5);
  await expect(filter.locator("option", { hasText: "Extremo" })).toHaveCount(0);
  const filtered = page.waitForResponse(response => {
    const url = new URL(response.url());
    return url.pathname === "/api/reports" && url.searchParams.get("contract") === "2" && url.searchParams.get("severity") === "medium" && response.ok();
  });
  await filter.selectOption("medium");
  const result = await (await filtered).json();
  expect(result.items.length).toBeGreaterThan(0);
  expect(result.items.every((item: { severity: string; status: string }) => item.severity === "medium" && item.status === "validated")).toBe(true);
  await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toBeVisible();
  await expect(page.getByRole("button", { name: /Monte Pedroso/ })).toHaveCount(0);
});

test("prevents reversed date queries, hides stale results, and recovers when corrected", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const invalidRequests: string[] = [];
  page.on("request", request => {
    const url = new URL(request.url());
    const from = url.searchParams.get("startDate");
    const to = url.searchParams.get("endDate");
    if (url.pathname === "/api/reports" && from && to && from > to) invalidRequests.push(request.url());
  });
  await page.goto("/map");
  await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toBeVisible();
  const dates = page.locator('input[type="date"]');
  await dates.nth(0).fill("2026-03-29");
  await dates.nth(1).fill("2026-03-28");
  await expect(page.getByRole("alert").filter({ hasText: "A data de fin non pode ser anterior á de inicio." })).toBeVisible();
  const map = page.getByRole("region", { name: "Mapa de avisos" });
  await expect(map.getByText("Corrixe as datas para ver os avisos.")).toBeVisible();
  await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toHaveCount(0);
  await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toHaveCount(0);
  expect(invalidRequests).toHaveLength(0);
  await expect(page.getByLabel("Data inicio")).toBeVisible();
  await expect(page.getByLabel("Data fin")).toBeVisible();
  await dates.nth(0).fill("");
  await dates.nth(1).fill("");
  await expect(page.getByRole("alert").filter({ hasText: "A data de fin non pode ser anterior á de inicio." })).toHaveCount(0);
  await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toBeVisible();
});

test("shows the map coverage and makes the data failure readable on mobile", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 568 });
  let fail = false;
  await page.route(/\/api\/reports\?/, async (route) => {
    if (fail) {
      await route.abort();
      return;
    }
    const response = await route.fetch();
    const data = await response.json();
    await route.fulfill({ response, json: { ...data, total: 101, totalPages: 2 } });
  });

  await page.goto("/");
  const map = page.getByRole("region", { name: "Mapa de avisos" });
  await expect(map.getByRole("status").filter({ hasText: /Avisos cargados: \d+ de 101 publicados/ })).toBeVisible();
  await map.getByRole("button", { name: "Satélite" }).click();
  await expect(map.getByRole("button", { name: "Satélite" })).toHaveAttribute("aria-pressed", "true");
  await expect(page.getByRole("link", { name: "Reportar incendio" })).toBeVisible();

  fail = true;
  await page.reload();
  await expect(map.getByText("Datos dos avisos non dispoñibles.")).toBeVisible();
});

test("map does not claim zero reports while the first external request is pending", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  let release!: () => void;
  const gate = new Promise<void>((resolve) => { release = resolve; });
  await page.route(/\/api\/reports\?/, async (route) => {
    await gate;
    await route.continue();
  });
  try {
    await page.goto("/map");
    const map = page.getByRole("region", { name: "Mapa de avisos" });
    await expect(map.getByText("Cargando avisos…")).toBeVisible();
    await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toHaveCount(0);
    release();
    await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toBeVisible();
  } finally {
    release();
  }
});

test("map clears prior filter results before it counts the new request", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/map");
  await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toBeVisible();
  let release!: () => void;
  const gate = new Promise<void>((resolve) => { release = resolve; });
  await page.route(/\/api\/reports\?/, async (route) => {
    if (new URL(route.request().url()).searchParams.get("severity") === "low") await gate;
    await route.continue();
  });
  const map = page.getByRole("region", { name: "Mapa de avisos" });
  try {
    await page.getByLabel("Severidade do aviso").selectOption("low");
    await expect(map.getByText("Cargando avisos…")).toBeVisible();
    await expect(page.getByRole("button", { name: /Columna de humo visible/ })).toHaveCount(0);
    await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toHaveCount(0);
    release();
    await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toBeVisible();
  } finally {
    release();
  }
});

test("hides unlocated markers when the entire basemap is unavailable", async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 800 });
  await page.route(/tile\.openstreetmap\.org/, (route) => route.abort());
  await page.goto("/");
  const map = page.getByRole("region", { name: "Mapa de avisos" });
  await expect(map.getByText("Cartografía non dispoñible. Proba outra capa ou consulta a lista de avisos.")).toBeVisible();
  await expect(map.locator(".leaflet-marker-icon")).toHaveCount(0);
  await expect(map.getByText(/Avisos cargados: \d+ de \d+ publicados/)).toBeVisible();
  await page.route(/server\.arcgisonline\.com\/ArcGIS\/rest\/services\/World_Imagery\/MapServer\/tile\//, (route) =>
    route.fulfill({
      contentType: "image/png",
      body: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aoy8AAAAASUVORK5CYII=", "base64"),
    }),
  );
  await map.getByRole("button", { name: "Satélite" }).click();
  await expect(map.getByText("Cartografía non dispoñible.", { exact: false })).toHaveCount(0);
  await expect(map.locator(".leaflet-marker-icon")).not.toHaveCount(0);
});

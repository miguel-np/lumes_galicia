import { test, expect } from "@playwright/test";

test("requires explicit coordinates, preserves them on failure and persists the confirmed location", async ({ page, request }) => {
  const apiBase = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";
  const login = await request.post(`${apiBase}/api/auth/login`, { data: { email: "moderador@test.com", password: "password" } });
  expect(login.ok()).toBeTruthy();
  const { token } = await login.json();
  const auth = { Authorization: `Bearer ${token}` };
  const existing = await request.get(`${apiBase}/api/moderator/queue`, { headers: auth });
  const oldIds = new Set((await existing.json()).items.map((item: { id: string }) => item.id));
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto("/map?report=true");
  await expect(page.getByText("Nome (opcional)", { exact: true })).toHaveCount(0);
  await expect(page.locator('input[type="tel"]')).toHaveCount(0);
  const latitude = page.getByLabel("Latitude", { exact: true });
  const longitude = page.getByLabel("Lonxitude", { exact: true });
  const confirm = page.getByRole("checkbox", { name: "Confirmo que esta é a localización do foco." });
  const submit = page.getByRole("button", { name: "Enviar reporte" });
  await expect(latitude).toHaveValue("");
  await expect(longitude).toHaveValue("");
  await expect(confirm).toBeDisabled();
  await expect(submit).toBeDisabled();

  // Selecting a point is explicit; no device geolocation is requested.
  await page.locator('[aria-label="Mapa para seleccionar a localización"] .leaflet-container').click({ position: { x: 120, y: 120 } });
  await expect(latitude).not.toHaveValue("");
  await expect(longitude).not.toHaveValue("");
  await expect(confirm).not.toBeChecked();

  await latitude.fill("89");
  await longitude.fill("-8.34712");
  await expect(confirm).toBeDisabled();
  await expect(submit).toBeDisabled();
  await latitude.fill("43.51234");
  await confirm.check();
  await longitude.fill("-8.34713");
  await expect(confirm).not.toBeChecked();
  await expect(submit).toBeDisabled();
  await confirm.check();

  const photo = await page.evaluate(() => {
    const canvas = document.createElement("canvas");
    canvas.width = 640;
    canvas.height = 480;
    const context = canvas.getContext("2d");
    if (!context) throw new Error("Synthetic image unavailable");
    context.fillStyle = "#214365";
    context.fillRect(0, 0, canvas.width, canvas.height);
    return canvas.toDataURL("image/jpeg").split(",")[1];
  });
  const description = "Aviso sintético E2E de localización, non é un incendio real";
  await page.getByLabel("Gravidade estimada").selectOption("high");
  await page.getByLabel("Foto do incendio", { exact: false }).setInputFiles({ name: "synthetic.jpg", mimeType: "image/jpeg", buffer: Buffer.from(photo, "base64") });
  await page.getByLabel("Descrición", { exact: false }).fill(description);
  await page.route(`${apiBase}/api/reports`, (route) => route.abort());
  await submit.click();
  await expect(page.getByText("Non se puido confirmar o envío do aviso", { exact: false })).toBeVisible();
  await expect(latitude).toHaveValue("43.51234");
  await expect(longitude).toHaveValue("-8.34713");
  await expect(confirm).toBeChecked();
  await expect(page.getByLabel("Descrición", { exact: false })).toHaveValue(description);
  await page.unroute(`${apiBase}/api/reports`);
  const resultPromise = page.waitForResponse((response) => response.url() === `${apiBase}/api/reports` && response.request().method() === "POST");
  await submit.click();
  const result = await resultPromise;
  expect(result.status()).toBe(201);
  const payload = result.request().postDataJSON();
  expect(payload).toMatchObject({ latitude: 43.51234, longitude: -8.34713, description, severity: "high" });
  for (const field of ["phone_hash", "reporterPhone", "reporterName", "reporterEmail"]) {
    expect(payload).not.toHaveProperty(field);
  }
  const { id } = await result.json();
  await expect(page.getByRole("heading", { name: "Reportar incendio forestal" })).toHaveCount(0);

  const queue = await request.get(`${apiBase}/api/moderator/queue`, { headers: auth });
  expect(queue.ok()).toBeTruthy();
  const newItems = (await queue.json()).items.filter((item: { id: string }) => !oldIds.has(item.id));
  expect(newItems).toHaveLength(1);
  const claim = await request.post(`${apiBase}/api/moderator/queue/${newItems[0].id}/claim`, { headers: auth });
  expect(claim.ok()).toBeTruthy();
  const assigned = await request.get(`${apiBase}/api/moderator/queue/${newItems[0].id}`, { headers: auth });
  expect(assigned.ok()).toBeTruthy();
  expect(await assigned.json()).toMatchObject({ report_id: id, report: { latitude: 43.51234, longitude: -8.34713, description } });
});

for (const width of [320, 1440]) {
  test(`allows keyboard coordinate entry without fictitious defaults at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    let requests = 0;
    page.on("request", (request) => {
      if (request.method() === "POST" && new URL(request.url()).pathname === "/api/reports") requests++;
    });
    await page.goto("/map?report=true");
    await expect(page.getByText("Nome (opcional)", { exact: true })).toHaveCount(0);
    await expect(page.locator('input[type="tel"]')).toHaveCount(0);
    const latitude = page.getByLabel("Latitude", { exact: true });
    const longitude = page.getByLabel("Lonxitude", { exact: true });
    const confirm = page.getByRole("checkbox", { name: "Confirmo que esta é a localización do foco." });
    const submit = page.getByRole("button", { name: "Enviar reporte" });
    await expect(latitude).toHaveValue("");
    await expect(longitude).toHaveValue("");
    await expect(submit).toBeDisabled();
    await latitude.fill("42.88");
    await longitude.fill("-8.54");
    await confirm.focus();
    await page.keyboard.press("Space");
    await expect(confirm).toBeChecked();
    await expect(confirm).toBeInViewport();
    await expect(submit).toBeEnabled();
    await expect(submit).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    await latitude.fill("");
    await expect(confirm).not.toBeChecked();
    await expect(submit).toBeDisabled();
    expect(requests).toBe(0);
  });
}

test("contains keyboard focus and sends a report without a photo", async ({ page }) => {
  await page.goto("/map");
  const trigger = page.getByRole("button", { name: "Reportar incendio" });
  await trigger.click();
  const dialog = page.getByRole("dialog", { name: "Reportar incendio forestal" });
  await expect(dialog.getByRole("heading")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(dialog.getByRole("button", { name: "Pechar", exact: true })).toBeFocused();
  await page.keyboard.press("Escape");
  await expect(dialog).toHaveCount(0);
  await expect(trigger).toBeFocused();

  await trigger.click();
  await dialog.getByLabel("Latitude", { exact: true }).fill("43.51234");
  await dialog.getByLabel("Lonxitude", { exact: true }).fill("-8.34712");
  await dialog.getByRole("checkbox", { name: "Confirmo que esta é a localización do foco." }).check();
  await expect(dialog.getByLabel("Gravidade estimada")).toHaveValue("");
  await dialog.getByLabel("Gravidade estimada").selectOption("medium");
  await dialog.getByLabel("Descrición", { exact: false }).fill("Aviso sintético sen foto");
  const apiBase = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";
  const request = page.waitForRequest((request) => request.url() === `${apiBase}/api/reports` && request.method() === "POST");
  await page.route(`${apiBase}/api/reports`, (route) => route.request().method() === "POST"
    ? route.fulfill({ status: 201, json: { id: "synthetic", status: "pending" }, headers: { "Access-Control-Allow-Origin": "*" } })
    : route.continue());
  await dialog.getByRole("button", { name: "Enviar reporte" }).click();
  const payload = (await request).postDataJSON();
  expect(payload).toMatchObject({ severity: "medium", description: "Aviso sintético sen foto" });
  expect(payload).not.toHaveProperty("photo_base64");
  await expect(dialog).toHaveCount(0);
});

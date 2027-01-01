import { test, expect } from "@playwright/test";

test.describe("Moderation (requires auth)", () => {
  test("redirects unauthenticated users to login", async ({ page }) => {
    await page.goto("/moderacion");
    await expect(page).toHaveURL(/\/auth\/login/);
  });

  test("shows access denied for non-moderator users", async ({ page }) => {
    await page.goto("/auth/login");
    await page.getByLabel("Correo electrónico").fill("usuario@test.com");
    await page.getByLabel("Contrasinal").fill("password");
    await page.getByRole("button", { name: "Acceder" }).click();
    await page.waitForURL("/");

    await page.goto("/moderacion");
    await expect(page).toHaveURL("/");
  });
});

test("claims a submitted synthetic report, reads private photo and confirms the selected decision", async ({ page, request }) => {
  const apiBase = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000";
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
  const description = "Aviso sintético de prueba E2E (non é un incendio real)";
  const submitted = await request.post(`${apiBase}/api/reports`, { data: {
    latitude: 42.88, longitude: -8.54, phone_hash: `browser-test-${Date.now()}`, severity: "critical", description, photo_base64: photo,
  } });
  expect(submitted.status()).toBe(201);
  const { id } = await submitted.json();
  expect((await request.get(`${apiBase}/api/reports/${id}/status`)).status()).toBe(404);
  await page.goto("/auth/login?callbackUrl=%2Fmoderacion");
  await page.getByLabel("Correo electrónico").fill("moderador@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL(/\/moderacion/);
  await expect(page.getByText(description)).toHaveCount(0);
  const card = page.getByRole("article").filter({ hasText: "Crítico" });
  await expect(card).toHaveCount(1);
  await card.getByRole("button", { name: "Asumir revisión" }).click();
  await expect(page.getByText(description)).toBeVisible();
  await expect(page.getByAltText("Fotografía privada achegada co aviso")).toHaveCount(0);
  await page.getByRole("button", { name: "Ver fotografía privada" }).click();
  const image = page.getByAltText("Fotografía privada achegada co aviso");
  await expect(image).toBeVisible();
  await expect.poll(() => image.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(640);
  for (const width of [320, 375, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  }
  await page.getByRole("button", { name: "Ocultar fotografía" }).click();
  await expect(image).toHaveCount(0);
  await page.getByRole("button", { name: "Rexeitar reporte" }).click();
  await expect(page.getByRole("button", { name: "Confirmar rexeitamento" })).toBeDisabled();
  await page.getByLabel("Motivo da revisión").fill("Prueba sintética de moderación");
  await page.getByRole("button", { name: "Confirmar rexeitamento" }).click();
  await expect(page.getByRole("heading", { name: "Cola de revisión" })).toBeVisible();
  await expect(page.getByText(description)).toHaveCount(0);
  const status = await request.get(`${apiBase}/api/reports/${id}/status`);
  expect(status.status()).toBe(404);
  expect(await status.json()).toEqual({ error: "Report not found" });
  // Internal moderation records remain available to authorized reviewers.
  const session = await page.evaluate(async () => (await fetch("/api/auth/session")).json());
  const internal = await request.get(`${apiBase}/api/moderator/queue?status=rejected`, {
    headers: { Authorization: `Bearer ${session.user.accessToken}` },
  });
  expect(internal.ok()).toBeTruthy();
  expect((await internal.json()).items.some((item: { report_id: string; status: string }) => item.report_id === id && item.status === "rejected")).toBe(true);
});

test("administrator can enter the moderation supervision view", async ({ page }) => {
  await page.goto("/auth/login?callbackUrl=%2Fmoderacion");
  await page.getByLabel("Correo electrónico").fill("admin@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL(/\/moderacion/);
  await page.getByRole("button", { name: "Supervisión" }).click();
  await expect(page.getByRole("heading", { name: "Cola de supervisión" })).toBeVisible();
});

test("similar synthetic images are accepted and only suggest review evidence", async ({ page, request }) => {
  const apiBase = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000";
  const photo = await page.evaluate(() => {
    const canvas = document.createElement("canvas");
    canvas.width = 640;
    canvas.height = 480;
    const context = canvas.getContext("2d");
    if (!context) throw new Error("Synthetic image unavailable");
    context.fillStyle = "#214365";
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = "#eeeedd";
    context.fillRect(0, 0, 320, 480);
    return canvas.toDataURL("image/jpeg").split(",")[1];
  });
  const first = await request.post(`${apiBase}/api/reports`, { data: {
    latitude: 42.88, longitude: -8.54, phone_hash: "synthetic-first", severity: "low",
    description: "Primeira imaxe sintética, non é un lume real", photo_base64: photo,
  } });
  expect(first.status()).toBe(201);
  const secondDescription = "Segunda imaxe sintética, non é un lume real";
  const second = await request.post(`${apiBase}/api/reports`, { data: {
    latitude: 42.881, longitude: -8.54, phone_hash: "synthetic-second", severity: "high",
    description: secondDescription, photo_base64: photo,
  } });
  expect(second.status()).toBe(201);
  const { id } = await second.json();
  await page.goto("/auth/login?callbackUrl=%2Fmoderacion");
  await page.getByLabel("Correo electrónico").fill("moderador@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL(/\/moderacion/);
  const card = page.getByRole("article").filter({ hasText: "Alto" });
  await expect(card).toHaveCount(1);
  await expect(page.getByText("Posible coincidencia de imaxes")).toHaveCount(0);
  await card.getByRole("button", { name: "Asumir revisión" }).click();
  await expect(page.getByText(secondDescription)).toBeVisible();
  await expect(page.getByText("Posible coincidencia de imaxes")).toBeVisible();
  await expect(page.getByText(/Non confirma que sexa un duplicado/)).toBeVisible();
  await expect(page.getByRole("button", { name: "Aprobar reporte" })).toBeEnabled();
  await page.getByRole("button", { name: "Aprobar reporte" }).click();
  await page.getByRole("button", { name: "Confirmar aprobación" }).click();
  await expect(page.getByRole("heading", { name: "Cola de revisión" })).toBeVisible();
  const status = await request.get(`${apiBase}/api/reports/${id}/status`);
  expect(status.ok()).toBeTruthy();
  const reportedStatus = await status.json();
  expect(reportedStatus).not.toHaveProperty("similarity_assessment");
  expect(reportedStatus).not.toHaveProperty("scores");
  expect(reportedStatus).not.toHaveProperty("ai_labels");
  expect(reportedStatus.status).toBe("validated");
});

test("moderator publishes a reviewed summary without disclosing original text or exact coordinates", async ({ page, request }) => {
  const apiBase = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000";
  const privateText = "Aviso sintético privado E2E, teléfono ficticio 600000000";
  const publicText = "Fume observado nunha zona de proba";
  const submitted = await request.post(`${apiBase}/api/reports`, { data: {
    latitude: 42.8778, longitude: -8.5472, phone_hash: `privacy-test-${Date.now()}`, severity: "medium", description: privateText,
  } });
  expect(submitted.status()).toBe(201);
  const { id } = await submitted.json();
  await page.goto("/auth/login?callbackUrl=%2Fmoderacion");
  await page.getByLabel("Correo electrónico").fill("moderador@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL(/\/moderacion/);
  const card = page.getByRole("article").filter({ hasText: "Moderado" });
  await expect(card).toHaveCount(1);
  await card.getByRole("button", { name: "Asumir revisión" }).click();
  await expect(page.getByText(privateText)).toBeVisible();
  for (const width of [320, 375, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  }
  await page.getByRole("button", { name: "Aprobar reporte" }).click();
  const summary = page.getByLabel("Descrición pública (opcional)");
  await expect(summary).toHaveValue("");
  await summary.fill(publicText);
  await expect(page.getByRole("button", { name: "Confirmar aprobación" })).toBeDisabled();
  await page.getByRole("checkbox", { name: "Confirmei que o texto público non contén datos persoais." }).check();
  await page.getByRole("button", { name: "Confirmar aprobación" }).click();
  await expect(page.getByRole("heading", { name: "Cola de revisión" })).toBeVisible();
  await page.getByRole("button", { name: "Avisos aprobados", exact: true }).click();
  await expect(page.getByRole("heading", { name: "Avisos aprobados propios" })).toBeVisible();
  const approvedCard = page.getByRole("article").filter({ hasText: "Moderado" });
  await expect(approvedCard).toHaveCount(1);
  await approvedCard.getByRole("button", { name: "Abrir revisión" }).click();
  const check = page.getByRole("region", { name: "Comprobación local posterior" });
  await expect(check.getByText(/Programada para/)).toBeVisible();
  await expect(check.getByText(/Non confirma nin descarta un incendio/)).toBeVisible();

  const list = await request.get(`${apiBase}/api/reports?contract=2&limit=100`);
  expect(list.ok()).toBeTruthy();
  const item = (await list.json()).items.find((report: { id: string }) => report.id === id);
  expect(item).toMatchObject({ description: publicText, latitude: 42.88, longitude: -8.55, locationApproximate: true, locationGridDegrees: 0.01 });
  expect(JSON.stringify(item)).not.toContain(privateText);
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto("/map");
  await page.getByRole("button", { name: "Amosar lista de avisos" }).click();
  await page.getByRole("button", { name: new RegExp(publicText) }).click();
  await expect(page.getByRole("heading", { name: "Detalles do aviso" })).toBeVisible();
  await expect(page.getByText("Aproximada (arredor de 1 km)", { exact: true })).toBeVisible();
  await expect(page.getByText(privateText)).toHaveCount(0);
  await expect(page.getByText("42.8778")).toHaveCount(0);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

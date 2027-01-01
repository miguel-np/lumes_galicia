import { test, expect } from "@playwright/test";

test.describe("Authentication", () => {
  test("shows login page", async ({ page }) => {
    await page.goto("/auth/login");
    await expect(
      page.getByRole("heading", { name: "Iniciar sesión" }),
    ).toBeVisible();
    await expect(page.getByLabel("Correo electrónico")).toBeVisible();
    await expect(page.getByLabel("Contrasinal", { exact: true })).toBeVisible();
  });

  test("shows validation errors on empty submit", async ({ page }) => {
    await page.goto("/auth/login");
    await page.getByRole("button", { name: "Acceder" }).click();
    await expect(
      page.getByText("O correo electrónico é obrigatorio"),
    ).toBeVisible();
  });

  test("navigates to register page from login", async ({ page }) => {
    await page.goto("/auth/login");
    await page.getByRole("link", { name: "Rexístrate" }).click();
    await expect(page).toHaveURL("/auth/register");
    await expect(
      page.getByRole("heading", { name: "Crear conta" }),
    ).toBeVisible();
  });

  test("shows register validation errors", async ({ page }) => {
    await page.goto("/auth/register");
    await page.getByRole("button", { name: "Crear conta" }).click();
    await expect(page.getByText("O email é obrigatorio")).toBeVisible();
  });

  test("validates password confirmation mismatch", async ({ page }) => {
    await page.goto("/auth/register");
    await page.getByLabel("Correo electrónico").fill("test@example.com");
    await page.getByLabel("Contrasinal", { exact: true }).fill("password123456");
    await page.getByLabel("Confirmar contrasinal").fill("different");
    await page.getByRole("button", { name: "Crear conta" }).click();
    await expect(
      page.getByText("Os contrasinais non coinciden"),
    ).toBeVisible();
  });
});

test("signed-in account reaches its own profile through a verified session", async ({ page }) => {
  await page.goto("/auth/login?callbackUrl=%2Fperfil");
  await page.getByLabel("Correo electrónico").fill("usuario@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  const statsResponse = page.waitForResponse((response) => /\/api\/users\/.+\/stats$/.test(response.url()));
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL(/\/perfil/);
  const stats = await statsResponse;
  expect(stats.status()).toBe(200);
  await expect(page.getByText("A reputación automática non está activa.")).toBeVisible();
  expect(await page.evaluate(() => localStorage.getItem("access_token"))).toBeNull();
  const session = await page.evaluate(async () => (await fetch("/api/auth/session", { cache: "no-store" })).json());
  expect(session.user.id).toMatch(/^[a-f0-9-]{36}$/i);
  expect(session.user.accessToken).toBeTruthy();
  expect(JSON.stringify(session)).not.toContain("refreshToken");
  await page.getByRole("button", { name: "Pechar sesión" }).click();
  await expect(page).toHaveURL("/");
  const closed = await page.evaluate(async () => (await fetch("/api/auth/session", { cache: "no-store" })).json());
  expect(closed?.user?.accessToken).toBeUndefined();
  await page.goto("/perfil");
  await expect(page).toHaveURL(/\/auth\/login/);
});

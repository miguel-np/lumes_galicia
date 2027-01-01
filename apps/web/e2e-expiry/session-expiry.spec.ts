import { test, expect } from "@playwright/test";

test("actual short-lived backend JWT expires and requires fresh login safely", async ({ page }) => {
  test.setTimeout(60_000);
  await page.goto("/auth/login?callbackUrl=%2Fperfil");
  await page.getByLabel("Correo electrónico").fill("usuario@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL("/perfil");
  await expect(page.getByText("A reputación automática non está activa.")).toBeVisible();
  const expires = await page.evaluate(async () => {
    const session = await (await fetch("/api/auth/session", { cache: "no-store" })).json();
    if (!session.user?.accessToken) throw new Error("Missing fresh access token");
    return Date.parse(session.expires);
  });
  expect(expires - Date.now()).toBeLessThan(16_000);
  expect(expires - Date.now()).toBeGreaterThan(0);
  await expect.poll(() => Date.now(), { timeout: 20_000 }).toBeGreaterThanOrEqual(expires + 350);
  // Request the protected page before asking the session callback to refresh.
  await page.goto("/perfil");
  await expect(page).toHaveURL(/\/auth\/login/);
  const closed = await page.evaluate(async () => (await fetch("/api/auth/session", { cache: "no-store" })).json());
  expect(closed?.user?.accessToken).toBeUndefined();
  expect(closed?.reauthRequired).toBe(true);
  await page.getByLabel("Correo electrónico").fill("usuario@test.com");
  await page.getByLabel("Contrasinal", { exact: true }).fill("password");
  await page.getByRole("button", { name: "Acceder" }).click();
  await expect(page).toHaveURL("/perfil");
  await expect(page.getByText("A reputación automática non está activa.")).toBeVisible();
  await page.getByRole("button", { name: "Pechar sesión" }).click();
  await expect(page).toHaveURL("/");
  await page.goto("/perfil");
  await expect(page).toHaveURL(/\/auth\/login/);
});

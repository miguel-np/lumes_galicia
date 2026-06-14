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

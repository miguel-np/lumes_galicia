import { test, expect } from "@playwright/test";

test.describe("Home Page", () => {
  test("loads the landing page with map", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByText("LumeGalicia")).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Reportar incendio" }),
    ).toBeVisible();
    await expect(page.getByText("Incendios activos")).toBeVisible();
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

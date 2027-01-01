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

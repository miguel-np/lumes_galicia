import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import ProfilePage from "./page";
import { api } from "@/lib/api";

vi.mock("next-auth/react", () => ({
  useSession: () => ({ status: "authenticated", data: { user: { id: "synthetic", email: "reader@example.invalid", roles: ["ROLE_USER"] } } }),
  signOut: vi.fn(),
}));
vi.mock("@/lib/session-state", () => ({
  readSessionState: () => ({ kind: "active", userId: "synthetic", roles: ["ROLE_USER"] }),
}));

afterEach(() => vi.restoreAllMocks());

describe("profile reputation policy", () => {
  it("does not display historical counters or score when reporter attribution is disabled", async () => {
    vi.spyOn(api, "getUserStats").mockResolvedValue({
      totalReports: 5, validatedReports: 4, rejectedReports: 1, reputationScore: 0.9, reputationActive: false,
    });
    render(<ProfilePage />);
    expect(await screen.findByText("A reputación automática non está activa.")).toBeVisible();
    expect(screen.queryByText("Puntuación")).not.toBeInTheDocument();
    expect(screen.queryByText("Total de reportes")).not.toBeInTheDocument();
  });
});

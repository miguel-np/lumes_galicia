import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import ModerationReview from "./ModerationReview";
import { moderationApi, type ModerationDetail } from "@/lib/moderation-api";

const detail: ModerationDetail = {
  id: "0189c5d5-6f33-7c1d-8ace-120000000001", report_id: "0189c5d5-6f33-7c1d-8ace-120000000002",
  status: "in_review", priority: 3, created_at: "2027-01-01T00:00:00Z", can_review: true, override: false,
  report: { severity: "high", has_photo: true, description: "Synthetic report", latitude: 42, longitude: -8,
    exif_timestamp: null, ai_score: null, technical_score: null },
};

afterEach(() => vi.restoreAllMocks());

describe("assigned moderation detail", () => {
  it("requires explicit approval confirmation for the selected item", async () => {
    const review = vi.fn().mockResolvedValue(undefined);
    render(<ModerationReview detail={detail} token="synthetic" onClose={vi.fn()} onReview={review} />);
    await userEvent.click(screen.getByRole("button", { name: "Aprobar reporte" }));
    expect(review).not.toHaveBeenCalled();
    await userEvent.click(screen.getByRole("button", { name: "Confirmar aprobación" }));
    expect(review).toHaveBeenCalledWith(detail.id, "approve", "", false);
  });

  it("requires a reason before submitting an administrator override", async () => {
    const review = vi.fn().mockResolvedValue(undefined);
    render(<ModerationReview detail={{ ...detail, override: true }} token="synthetic" onClose={vi.fn()} onReview={review} />);
    await userEvent.click(screen.getByRole("button", { name: "Aprobar reporte" }));
    const confirm = screen.getByRole("button", { name: "Confirmar aprobación" });
    expect(confirm).toBeDisabled();
    await userEvent.type(screen.getByLabelText("Motivo da revisión"), "Supervisión explícita");
    await userEvent.click(confirm);
    expect(review).toHaveBeenCalledWith(detail.id, "approve", "Supervisión explícita", true);
  });

  it("never copies original description and requires re-confirmation after editing public text", async () => {
    const review = vi.fn().mockResolvedValue(undefined);
    render(<ModerationReview detail={detail} token="synthetic" onClose={vi.fn()} onReview={review} />);
    await userEvent.click(screen.getByRole("button", { name: "Aprobar reporte" }));
    const summary = screen.getByLabelText("Descrición pública (opcional)");
    expect(summary).toHaveValue("");
    await userEvent.type(summary, "Resumo revisado");
    const confirm = screen.getByRole("button", { name: "Confirmar aprobación" });
    expect(confirm).toBeDisabled();
    const reviewed = screen.getByRole("checkbox", { name: "Confirmei que o texto público non contén datos persoais." });
    await userEvent.click(reviewed);
    expect(confirm).toBeEnabled();
    await userEvent.type(summary, " actualizado");
    expect(reviewed).not.toBeChecked();
    expect(confirm).toBeDisabled();
    await userEvent.click(reviewed);
    await userEvent.click(confirm);
    expect(review).toHaveBeenCalledWith(detail.id, "approve", "", false, "Resumo revisado actualizado");
  });

  it("only fetches private media on demand and presents an actionable error", async () => {
    const photo = vi.spyOn(moderationApi, "photo").mockRejectedValue(new Error("Foto non dispoñible"));
    render(<ModerationReview detail={detail} token="synthetic" onClose={vi.fn()} onReview={vi.fn()} />);
    expect(photo).not.toHaveBeenCalled();
    await userEvent.click(screen.getByRole("button", { name: "Ver fotografía privada" }));
    await waitFor(() => expect(screen.getByRole("alert")).toHaveTextContent("Foto non dispoñible"));
    expect(photo).toHaveBeenCalledWith("synthetic", detail.id, false, expect.any(AbortSignal));
    expect(screen.queryByRole("img")).not.toBeInTheDocument();
  });
});

it("presents a possible match as evidence, not an automatic rejection", async () => {
  const withEvidence: ModerationDetail = {
    ...detail,
    similarity_assessment: { status: "possible_match" as const, nearest_distance: 1, window_hours: 72, radius_meters: 1000, max_distance: 8 },
  };
  render(<ModerationReview detail={withEvidence} token="synthetic" onClose={vi.fn()} onReview={vi.fn()} />);
  expect(screen.getByText("Posible coincidencia de imaxes")).toBeVisible();
  expect(screen.getByText(/Non confirma que sexa un duplicado/)).toBeVisible();
  expect(screen.getByRole("button", { name: "Aprobar reporte" })).toBeEnabled();
  expect(screen.getByRole("button", { name: "Rexeitar reporte" })).toBeEnabled();
});

it("shows only local evidence counts for completed approved review and never infers safety", () => {
  const checkedDetail = {
    ...detail,
    status: "approved" as const,
    can_review: false,
    post_publication_check: {
      status: "completed" as const,
      due_at: "2027-01-04T00:00:00Z",
      checked_at: "2027-01-04T00:01:00Z",
      nearby_published_count: 2,
      stored_firms_matches: 100,
      firms_matches_capped: true,
      coverage: "historical_stored_only" as const,
    },
  };
  render(<ModerationReview detail={checkedDetail} token="synthetic" onClose={vi.fn()} onReview={vi.fn()} />);
  expect(screen.getByRole("region", { name: "Comprobación local posterior" })).toBeVisible();
  expect(screen.getByText("Avisos publicados próximos: 2")).toBeVisible();
  expect(screen.getByText("Deteccións FIRMS almacenadas: 100 ou máis")).toBeVisible();
  expect(screen.getByText(/Non confirma nin descarta un incendio/)).toBeVisible();
  expect(screen.queryByRole("button", { name: "Aprobar reporte" })).not.toBeInTheDocument();
});

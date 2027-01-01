import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import ModerationCard from "./ModerationCard";
import type { ModerationSummary } from "@/lib/moderation-api";

const item: ModerationSummary = {
  id: "0189c5d5-6f33-7c1d-8ace-120000000001", status: "pending", priority: 3, severity: "high",
  created_at: "2027-01-01T00:00:00Z", can_claim: true, can_view: false, can_review: false, can_override: false,
};

describe("moderation queue summary", () => {
  it("offers an explicit claim without displaying a photo or review actions", async () => {
    const claim = vi.fn();
    const open = vi.fn();
    render(<ModerationCard item={item} onClaim={claim} onOpen={open} />);
    expect(screen.queryByRole("img")).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /aprobar|rexeitar/i })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole("button", { name: "Asumir revisión" }));
    expect(claim).toHaveBeenCalledWith(item.id);
    expect(open).not.toHaveBeenCalled();
  });

  it("opens assigned details for the exact item without automatic review", async () => {
    const open = vi.fn();
    render(<ModerationCard item={{ ...item, can_claim: false, can_view: true, can_review: true, status: "in_review" }} onClaim={vi.fn()} onOpen={open} />);
    await userEvent.click(screen.getByRole("button", { name: "Abrir revisión" }));
    expect(open).toHaveBeenCalledWith(item.id, false);
  });
});

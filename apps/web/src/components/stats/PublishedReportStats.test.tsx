import { render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import PublishedReportStats from "./PublishedReportStats";

const data = {
  metric: "published_reports", window_hours: 24, window_start: "2026-12-31T12:00:00Z", window_end: "2027-01-01T12:00:00Z",
  total: 3, by_severity: { low: 0, medium: 1, high: 1, critical: 1 },
};

afterEach(() => vi.unstubAllGlobals());

describe("published report statistics", () => {
  it("loads one aggregate, never double-counts critical, and labels publication rather than active fires", async () => {
    const fetcher = vi.fn().mockResolvedValue(new Response(JSON.stringify(data), { status: 200 }));
    vi.stubGlobal("fetch", fetcher);
    render(<PublishedReportStats />);
    await screen.findByText("Crítico: 1");
    expect(screen.getByText("Baixo: 0")).toBeVisible();
    expect(screen.getByText("Avisos publicados · 24 h")).toBeVisible();
    expect(screen.queryByRole("heading", { name: "Incendios activos" })).not.toBeInTheDocument();
    expect(screen.getByText("Non é un reconto de incendios activos.")).toBeVisible();
    expect(screen.queryByText(/Extremo:/)).not.toBeInTheDocument();
    expect(fetcher).toHaveBeenCalledOnce();
    expect(fetcher.mock.calls[0][0]).toContain("/reports/statistics");
  });

  it("shows unavailability instead of zero on a server failure", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(new Response("", { status: 503 })));
    render(<PublishedReportStats />);
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("Datos non dispoñibles"));
    expect(screen.queryByText("Baixo: 0")).not.toBeInTheDocument();
  });
  it("rejects an inconsistent aggregate instead of displaying invented totals", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(new Response(JSON.stringify({ ...data, total: 99 }), { status: 200 })));
    render(<PublishedReportStats />);
    await waitFor(() => expect(screen.getByRole("status")).toHaveTextContent("Datos non dispoñibles"));
    expect(screen.queryByText("Total: 99")).not.toBeInTheDocument();
  });

});

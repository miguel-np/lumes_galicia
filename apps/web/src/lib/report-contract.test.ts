import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "./api";

const report = {
  id: "0189c5d5-6f33-7c1d-8ace-120000000001",
  latitude: 42.88, longitude: -8.54, locationApproximate: true, locationGridDegrees: 0.01,
  severity: "critical", status: "validated",
  description: "Synthetic fixture",
  photoUrl: null, thumbnailUrl: null, reporterName: null,
  createdAt: "2026-12-31T12:00:00Z", updatedAt: "2026-12-31T12:00:00Z",
  municipality: "", province: "", addressDescription: null,
};
const page = (item: object) => ({ items: [item], total: 1, totalPages: 1, page: 1, limit: 20 });

afterEach(() => vi.unstubAllGlobals());

describe("canonical public report contract", () => {
  it.each(["low", "medium", "high", "critical"] as const)("preserves the %s domain and sends a canonical filter", async (severity) => {
    const fetchMock = vi.fn(async (_url: string) => Response.json(page({ ...report, severity })));
    vi.stubGlobal("fetch", fetchMock);
    const result = await api.getFireIncidents({ severity, status: "validated" });
    const url = new URL(String(fetchMock.mock.calls[0]?.[0]));
    expect(url.searchParams.get("contract")).toBe("2");
    expect(url.searchParams.get("severity")).toBe(severity);
    expect(url.searchParams.get("status")).toBe("validated");
    expect(result.items[0]?.severity).toBe(severity);
  });

  it.each([
    { severity: "extremo" }, { severity: "unknown" }, { status: "pending" }, { status: "rejected" }, { status: "verificado" },
    { latitude: 42.8778 }, { longitude: -8.5472 }, { locationApproximate: false }, { locationGridDegrees: undefined },
  ])("rejects unknown or nonpublic values instead of displaying invented labels: %o", async (override) => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json(page({ ...report, ...override }))));
    await expect(api.getFireIncidents()).rejects.toMatchObject({ status: 502 });
  });
});

describe("public direct report status", () => {
  const validatedStatus = {
    id: report.id, status: "validated", severity: "critical",
    municipality: "", province: "", location_source: null,
    created_at: report.createdAt, updated_at: report.updatedAt,
  };
  it("only parses the public representation", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json({ ...validatedStatus, scores: { ai: 0.9 }, ai_labels: ["private"] })));
    expect(await api.getReportStatus(report.id)).toEqual(validatedStatus);
  });
  it.each(["pending", "rejected"])("does not interpret the private %s state", async (status) => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json({ ...validatedStatus, status })));
    await expect(api.getReportStatus(report.id)).rejects.toMatchObject({ status: 502 });
  });
  it("treats a missing or private report as the same 404", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json({ error: "Report not found" }, { status: 404 })));
    await expect(api.getReportStatus(report.id)).rejects.toMatchObject({ status: 404 });
  });
});

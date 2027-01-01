import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "./api";

const report = {
  id: "0189c5d5-6f33-7c1d-8ace-120000000001",
  latitude: 42.88, longitude: -8.54, locationApproximate: true, locationGridDegrees: 0.01,
  severity: "critico", status: "verificado",
  description: "Synthetic fixture",
  photoUrl: null, thumbnailUrl: null, reporterName: null,
  createdAt: "2026-12-31T12:00:00Z", updatedAt: "2026-12-31T12:00:00Z",
};

const page = (item: object) => ({ items: [item], total: 1, totalPages: 1, page: 1, limit: 20 });

afterEach(() => vi.unstubAllGlobals());

describe("approximate legacy public reports", () => {
  const publicFixture = { ...report, municipality: "", province: "", addressDescription: null };
  it("accepts explicitly approximate published coordinates", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json(page(publicFixture))));
    expect((await api.getFireIncidents()).items[0]?.latitude).toBe(42.88);
  });
  it.each([
    { latitude: 42.8778 }, { longitude: -8.5472 }, { locationApproximate: false }, { locationGridDegrees: undefined }, { status: "pendiente" },
  ])("rejects precise or nonpublic report data: %o", async (override) => {
    vi.stubGlobal("fetch", vi.fn(async () => Response.json(page({ ...publicFixture, ...override }))));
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

import { afterEach, describe, expect, it, vi } from "vitest";
import { moderationApi } from "./moderation-api";

const id = "0189c5d5-6f33-7c1d-8ace-120000000001";
const token = "synthetic-session-token";

const summary = {
  id, status: "pending", priority: 3, severity: "high", created_at: "2027-01-01T00:00:00Z",
  can_claim: true, can_view: false, can_review: false, can_override: false,
};

function json(value: unknown, status = 200) {
  return new Response(JSON.stringify(value), { status, headers: { "content-type": "application/json" } });
}

afterEach(() => vi.unstubAllGlobals());

describe("private moderation API", () => {
  it("uses the session token and accepts a minimal unclaimed summary", async () => {
    localStorage.setItem("access_token", "stale-token");
    const fetcher = vi.fn().mockResolvedValue(json({ items: [summary], counts: { pending: 1 }, total: 1 }));
    vi.stubGlobal("fetch", fetcher);
    const result = await moderationApi.queue(token, "active");
    expect(result.items[0]).toEqual(summary);
    expect(fetcher).toHaveBeenCalledOnce();
    expect(fetcher.mock.calls[0][0]).toContain("/api/moderator/queue?status=active");
    expect(fetcher.mock.calls[0][1]).toMatchObject({ headers: { Authorization: `Bearer ${token}` }, cache: "no-store", redirect: "error" });
    localStorage.removeItem("access_token");
  });

  it("does not repeat a review after an ambiguous network failure", async () => {
    const fetcher = vi.fn().mockRejectedValue(new Error("network down"));
    vi.stubGlobal("fetch", fetcher);
    await expect(moderationApi.review(token, id, "approve", "review note", false)).rejects.toThrow();
    expect(fetcher).toHaveBeenCalledOnce();
  });

  it("claims an exact queue item and reports conflicts without a second mutation", async () => {
    const fetcher = vi.fn().mockResolvedValue(json({ error: "already claimed" }, 409));
    vi.stubGlobal("fetch", fetcher);
    await expect(moderationApi.claim(token, id)).rejects.toMatchObject({ status: 409 });
    expect(fetcher).toHaveBeenCalledOnce();
    expect(fetcher.mock.calls[0][0]).toContain(`/api/moderator/queue/${id}/claim`);
  });

  it("rejects unsafe photo formats even if the server responds successfully", async () => {
    const fetcher = vi.fn().mockResolvedValue(new Response("<svg/>", { headers: { "content-type": "image/svg+xml" } }));
    vi.stubGlobal("fetch", fetcher);
    await expect(moderationApi.photo(token, id, false)).rejects.toThrow();
    expect(fetcher).toHaveBeenCalledOnce();
    expect(fetcher.mock.calls[0][0]).toContain(`/api/moderator/queue/${id}/photo`);
  });

  it("requires explicit override selection and passes no photo URL from a response", async () => {
    const photo = new Blob(["synthetic"], { type: "image/jpeg" });
    const fetcher = vi.fn().mockResolvedValue(new Response(photo, { headers: { "content-type": "image/jpeg" } }));
    vi.stubGlobal("fetch", fetcher);
    expect((await moderationApi.photo(token, id, true)).type).toBe("image/jpeg");
    expect(fetcher.mock.calls[0][0]).toContain(`/api/moderator/queue/${id}/photo?override=1`);
  });
});

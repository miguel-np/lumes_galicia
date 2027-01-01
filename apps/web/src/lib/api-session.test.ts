import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "./api";

const uuid = "0189c5d5-6f33-7c1d-8ace-120000000001";
const encoded = (data: object) => btoa(JSON.stringify(data)).replace(/=/g, "").replace(/\+/g, "-").replace(/\//g, "_");
const token = `${encoded({ alg: "RS256" })}.${encoded({ sub: uuid, exp: Math.floor(Date.now() / 1000) + 3600, roles: ["ROLE_USER"] })}.synthetic-signature`;

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

describe("API authenticated requests", () => {
  it("uses the current nested session token instead of a stale persisted token", async () => {
    localStorage.setItem("access_token", "obsolete-token");
    const requests: { url: string; auth: string | null }[] = [];
    vi.stubGlobal("fetch", vi.fn(async (url: string, options?: RequestInit) => {
      requests.push({ url, auth: new Headers(options?.headers).get("Authorization") });
      if (url === "/api/auth/session") {
        return Response.json({ user: { id: uuid, accessToken: token, roles: ["ROLE_USER"] } });
      }
      return Response.json({ totalReports: 0, validatedReports: 0, rejectedReports: 0, reputationScore: 0 });
    }));
    await api.getUserStats(uuid);
    expect(requests.some((entry) => entry.url === "/api/auth/session")).toBe(true);
    expect(requests.find((entry) => entry.url.includes("/api/users/"))?.auth).toBe(`Bearer ${token}`);
    expect(localStorage.getItem("access_token")).toBeNull();
  });

  it("does not automatically replay a mutation with an uncertain network result", async () => {
    let count = 0;
    vi.stubGlobal("fetch", vi.fn(async (url: string) => {
      if (url === "/api/auth/session") return Response.json({});
      count++;
      throw new Error("synthetic connection failure");
    }));
    await expect(api.register({ email: "example@example.invalid", password: "synthetic-password" })).rejects.toThrow();
    expect(count).toBe(1);
  });

  it("does not silently use anonymous authorization for a protected expired session", async () => {
    let count = 0;
    vi.stubGlobal("fetch", vi.fn(async (url: string) => {
      if (url === "/api/auth/session") return Response.json({ user: { id: uuid }, reauthRequired: true });
      count++;
      return Response.json({});
    }));
    await expect(api.getUserStats(uuid)).rejects.toMatchObject({ status: 401 });
    expect(count).toBe(0);
  });
});

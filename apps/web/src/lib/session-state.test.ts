import { describe, expect, it } from "vitest";
import { readAccessClaims, readSessionState, safeReturnPath, validAccessClaims } from "./session-state";

const id = "0189c5d5-6f33-7c1d-8ace-120000000001";
const encoded = (data: object) => btoa(JSON.stringify(data)).replace(/=/g, "").replace(/\+/g, "-").replace(/\//g, "_");
function access(exp: number, sub: string = id, roles: string[] = ["ROLE_USER"]) {
  return `${encoded({ alg: "RS256" })}.${encoded({ sub, exp, roles })}.synthetic-signature`;
}

describe("access-token session lifetime", () => {
  it("accepts only a token with a matching stable UUID before its expiration", () => {
    const token = access(101);
    expect(validAccessClaims(token, id, 100_999)?.userId).toBe(id);
    expect(validAccessClaims(token, id, 101_000)).toBeNull();
    expect(validAccessClaims(token, "different-subject", 100_000)).toBeNull();
    expect(readAccessClaims(access(101, "undefined"))).toBeNull();
  });
  it("separates anonymous, logged-out, and expired sessions", () => {
    const session = { user: { id, accessToken: access(101) } };
    expect(readSessionState(null, 100_000).kind).toBe("anonymous");
    expect(readSessionState({}, 100_000).kind).toBe("anonymous");
    expect(readSessionState(session, 100_000).kind).toBe("active");
    expect(readSessionState(session, 101_000).kind).toBe("expired");
    expect(readSessionState({ user: { id }, reauthRequired: true }, 100_000).kind).toBe("expired");
  });
});

describe("safe login return", () => {
  const origin = "https://local.example.invalid";
  it.each([
    ["javascript:alert(1)", "/"], ["//foreign.example.invalid/", "/"],
    ["https://foreign.example.invalid/path", "/"], ["https://local.example.invalid//foreign.example.invalid", "/"],
    ["/\\foreign.example.invalid/path", "/"], ["ftp://local.example.invalid/", "/"],
    ["/perfil?x=1#data", "/perfil?x=1#data"], ["https://local.example.invalid/moderacion", "/moderacion"],
  ])("restricts %s to a same-origin path", (input, expected) => {
    expect(safeReturnPath(input, origin)).toBe(expected);
  });
});

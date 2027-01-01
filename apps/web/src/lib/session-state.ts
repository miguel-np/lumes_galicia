const UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i;

export interface AccessClaims {
  userId: string;
  expiresAt: number;
  roles: string[];
}

// This checks the signed token's shape and expiration for presentation.
// Symfony, not the browser, verifies the signature and actual permissions.
export function readAccessClaims(value: unknown): AccessClaims | null {
  if (typeof value !== "string") return null;
  try {
    const parts = value.split(".");
    if (parts.length !== 3 || !parts[1]) return null;
    const base64 = parts[1].replace(/-/g, "+").replace(/_/g, "/");
    const padded = base64.padEnd(Math.ceil(base64.length / 4) * 4, "=");
    const bytes = Uint8Array.from(atob(padded), (char) => char.charCodeAt(0));
    const claims = JSON.parse(new TextDecoder().decode(bytes)) as Record<string, unknown>;
    if (typeof claims.sub !== "string" || !UUID.test(claims.sub)
      || typeof claims.exp !== "number" || !Number.isSafeInteger(claims.exp) || claims.exp <= 0
      || !Array.isArray(claims.roles) || !claims.roles.every((role) => typeof role === "string")) {
      return null;
    }
    const expiresAt = claims.exp * 1000;
    if (!Number.isSafeInteger(expiresAt)) return null;
    return { userId: claims.sub, expiresAt, roles: claims.roles };
  } catch {
    return null;
  }
}

export function validAccessClaims(accessToken: unknown, subject: unknown, now = Date.now()): AccessClaims | null {
  const claims = readAccessClaims(accessToken);
  return claims && claims.userId === subject && now < claims.expiresAt ? claims : null;
}

export type SessionState =
  | { kind: "anonymous" }
  | { kind: "expired" }
  | ({ kind: "active"; accessToken: string } & AccessClaims);

export function readSessionState(value: unknown, now = Date.now()): SessionState {
  if (!value || typeof value !== "object") return { kind: "anonymous" };
  const session = value as Record<string, unknown>;
  if (session.reauthRequired === true) return { kind: "expired" };
  if (!session.user || typeof session.user !== "object") return { kind: "anonymous" };
  const user = session.user as Record<string, unknown>;
  const claims = validAccessClaims(user.accessToken, user.id, now);
  if (!claims || typeof user.accessToken !== "string") return { kind: "expired" };
  return { kind: "active", accessToken: user.accessToken, ...claims };
}

export function safeReturnPath(value: string | null, origin: string): string {
  if (!value) return "/";
  try {
    const expectedOrigin = new URL(origin).origin;
    const target = new URL(value, expectedOrigin);
    if (target.origin !== expectedOrigin || !["http:", "https:"].includes(target.protocol)
      || target.username || target.password || !target.pathname.startsWith("/") || target.pathname.startsWith("//")) {
      return "/";
    }
    return `${target.pathname}${target.search}${target.hash}`;
  } catch {
    return "/";
  }
}

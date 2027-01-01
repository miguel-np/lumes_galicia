import { getServerSession } from "next-auth";
import { redirect } from "next/navigation";
import { authOptions } from "@/lib/auth-options";
import { readSessionState } from "@/lib/session-state";

export async function getCurrentSession() {
  return getServerSession(authOptions);
}

export async function getAccessToken(): Promise<string | undefined> {
  const session = await getCurrentSession();
  return (session?.user as Record<string, unknown>)?.accessToken as
    | string
    | undefined;
}

export async function requireAuth() {
  const session = await getCurrentSession();

  if (!session || readSessionState(session).kind !== "active") {
    redirect("/auth/login");
  }

  return session;
}

export async function requireModerator() {
  const session = await requireAuth();
  const roles = (session.user as Record<string, unknown>)?.roles as
    | string[]
    | undefined;

  if (!roles || !roles.includes("ROLE_MODERATOR")) {
    redirect("/");
  }

  return session;
}

export function getTokenPayload(token: string): Record<string, unknown> | null {
  try {
    const base64Url = token.split(".")[1];
    if (!base64Url) return null;
    const base64 = base64Url.replace(/-/g, "+").replace(/_/g, "/");
    const jsonPayload = decodeURIComponent(
      atob(base64)
        .split("")
        .map((c) => "%" + ("00" + c.charCodeAt(0).toString(16)).slice(-2))
        .join("")
    );
    return JSON.parse(jsonPayload);
  } catch {
    return null;
  }
}

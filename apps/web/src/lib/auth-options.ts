import type { NextAuthOptions, User } from "next-auth";
import CredentialsProvider from "next-auth/providers/credentials";
import { readAccessClaims, validAccessClaims } from "./session-state";

const API_URL = process.env.API_INTERNAL_URL || process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";

export const authOptions: NextAuthOptions = {
  providers: [
    CredentialsProvider({
      id: "credentials",
      name: "Lume Galicia",
      credentials: {
        email: { label: "Email", type: "email", placeholder: "correo@exemplo.gal" },
        password: { label: "Contrasinal", type: "password" },
      },
      async authorize(credentials) {
        if (!credentials?.email || !credentials?.password) return null;
        try {
          const response = await fetch(`${API_URL}/api/auth/login`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ email: credentials.email, password: credentials.password }),
            cache: "no-store",
            redirect: "error",
            signal: AbortSignal.timeout(10000),
          });
          if (!response.ok) return null;

          const data = (await response.json()) as { token?: unknown; refresh_token?: unknown };
          const claims = readAccessClaims(data.token);
          if (!claims || typeof data.token !== "string" || Date.now() >= claims.expiresAt) return null;
          // The web strategy requires reauthentication. Revoke the backend's
          // unused refresh credential immediately, never storing it in the
          // session or sending it to the browser.
          if (typeof data.refresh_token !== "string" || !data.refresh_token) return null;
          const revoked = await fetch(`${API_URL}/api/auth/revoke`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ refresh_token: data.refresh_token }),
            cache: "no-store",
            redirect: "error",
            signal: AbortSignal.timeout(10000),
          });
          if (revoked.status !== 204) return null;
          const user: User & Record<string, unknown> = {
            id: claims.userId,
            email: credentials.email,
            name: credentials.email,
            accessToken: data.token,
            roles: claims.roles,
          };
          return user;
        } catch {
          return null;
        }
      },
    }),
  ],
  session: { strategy: "jwt", maxAge: 24 * 60 * 60 },
  callbacks: {
    async jwt({ token, user }) {
      // Remove any legacy unused refresh token from existing encrypted cookies.
      delete token.refreshToken;
      if (user) {
        const supplied = user as unknown as Record<string, unknown>;
        token.accessToken = supplied.accessToken;
        token.sub = user.id;
      }
      const claims = validAccessClaims(token.accessToken, token.sub);
      if (!claims) {
        delete token.accessToken;
        delete token.email;
        delete token.name;
        token.roles = [];
        token.reauthRequired = true;
      } else {
        token.roles = claims.roles;
        token.reauthRequired = false;
      }
      return token;
    },
    async session({ session, token }) {
      const claims = validAccessClaims(token.accessToken, token.sub);
      Object.assign(session, { reauthRequired: !claims });
      if (session.user) {
        const user = session.user as Record<string, unknown>;
        if (claims) {
          user.id = claims.userId;
          user.accessToken = token.accessToken;
          user.roles = claims.roles;
          const sessionExpiry = Date.parse(session.expires);
          session.expires = new Date(Number.isFinite(sessionExpiry) ? Math.min(sessionExpiry, claims.expiresAt) : claims.expiresAt).toISOString();
        } else {
          delete user.id;
          delete user.accessToken;
          delete user.email;
          delete user.name;
          user.roles = [];
        }
      }
      return session;
    },
  },
  pages: { signIn: "/auth/login", error: "/auth/login" },
  secret: process.env.NEXTAUTH_SECRET,
};

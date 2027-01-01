import { withAuth } from "next-auth/middleware";
import { NextResponse } from "next/server";
import type { NextRequestWithAuth } from "next-auth/middleware";
import { validAccessClaims } from "@/lib/session-state";

export default withAuth(
  function proxy(req: NextRequestWithAuth) {
    const { pathname } = req.nextUrl;
    const token = req.nextauth.token;

    if (pathname.startsWith("/moderacion")) {
      const roles = (token?.roles as string[]) || [];
      if (!roles.includes("ROLE_MODERATOR") && !roles.includes("ROLE_ADMIN")) {
        return NextResponse.redirect(new URL("/", req.url));
      }
    }

    return NextResponse.next();
  },
  {
    callbacks: {
      authorized: ({ token, req }) => {
        const { pathname } = req.nextUrl;

        if (
          pathname.startsWith("/moderacion") ||
          pathname.startsWith("/perfil") ||
          pathname.startsWith("/api/admin")
        ) {
          return validAccessClaims(token?.accessToken, token?.sub) !== null;
        }

        return true;
      },
    },
    pages: {
      signIn: "/auth/login",
    },
  }
);

export const config = {
  matcher: ["/moderacion/:path*", "/perfil/:path*", "/api/admin/:path*"],
};

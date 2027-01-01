"use client";

import { useState } from "react";
import { useSession, signOut } from "next-auth/react";
import Link from "next/link";
import dynamic from "next/dynamic";
import Button from "@/components/ui/Button";
import { readSessionState } from "@/lib/session-state";
import PublishedReportStats from "@/components/stats/PublishedReportStats";
import SafetyNotice from "@/components/safety/SafetyNotice";

const FireMap = dynamic(
  () => import("@/components/map/FireMap"),
  {
    ssr: false,
    loading: () => (
      <div className="flex h-full w-full items-center justify-center bg-gray-900">
        <div className="text-gray-500">Cargando mapa...</div>
      </div>
    ),
  }
);

export default function HomePage() {
  const { data: currentSession } = useSession();
  const session = readSessionState(currentSession).kind === "active" ? currentSession : null;
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  return (
    <div className="flex min-h-dvh flex-col lg:h-dvh">
      <nav className="relative z-50 border-b border-gray-800 bg-gray-950/90 backdrop-blur-md">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-2.5 sm:px-6">
          <Link href="/" className="flex items-center gap-2.5">
            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-forest-600">
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-5 w-5 text-white"
                viewBox="0 0 24 24"
                fill="currentColor"
              >
                <path d="M17.66 11.2C17.43 10.9 17.15 10.64 16.89 10.38C16.22 9.78 15.46 9.35 14.82 8.72C13.33 7.26 13 4.85 13.95 3C13 3.23 12.17 3.75 11.46 4.32C8.87 6.4 7.85 10.07 9.07 13.22C9.11 13.32 9.15 13.42 9.15 13.55C9.15 13.77 9 13.97 8.8 14.05C8.57 14.15 8.33 14.09 8.14 13.93C8.08 13.88 8.04 13.83 8 13.76C6.87 12.33 6.69 10.28 7.45 8.64C5.78 10 4.87 12.3 5 14.47C5.06 14.97 5.12 15.47 5.29 15.97C5.43 16.57 5.7 17.17 6 17.7C7.08 19.43 8.95 20.55 10.89 20.5C12.5 20.45 14.05 19.4 14.78 17.95C15.24 17.05 15.38 16.04 15.5 15.05C15.62 14.06 15.72 13.06 16.08 12.13C16.5 11.04 17.24 10.41 17.66 11.2Z" />
              </svg>
            </div>
            <h1 className="text-lg font-bold text-white">
              Lume<span className="text-forest-400">Galicia</span>
            </h1>
          </Link>

          <div className="hidden items-center gap-3 sm:flex">
            <Link
              href="/map"
              className="rounded-lg px-3 py-1.5 text-sm text-gray-300 transition-colors hover:bg-gray-800 hover:text-white"
            >
              Mapa
            </Link>

            {session ? (
              <>
                {(session.user as Record<string, unknown>)?.roles &&
                  (
                    (session.user as Record<string, unknown>).roles as string[]
                  ).includes("ROLE_MODERATOR") && (
                    <Link
                      href="/moderacion"
                      className="rounded-lg px-3 py-1.5 text-sm text-gray-300 transition-colors hover:bg-gray-800 hover:text-white"
                    >
                      Moderación
                    </Link>
                  )}
                <Link
                  href="/perfil"
                  className="rounded-lg px-3 py-1.5 text-sm text-gray-300 transition-colors hover:bg-gray-800 hover:text-white"
                >
                  Perfil
                </Link>
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => signOut({ callbackUrl: "/" })}
                >
                  Sair
                </Button>
              </>
            ) : (
              <Link href="/auth/login" className="rounded-lg bg-forest-600 px-3 py-2 text-sm font-medium text-white hover:bg-forest-700 focus-ring">
                Iniciar sesión
              </Link>
            )}
          </div>

          <button
            className="grid size-11 place-items-center rounded-lg text-gray-300 focus-ring sm:hidden"
            onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
            aria-label="Menú"
            aria-expanded={mobileMenuOpen}
          >
            <svg
              xmlns="http://www.w3.org/2000/svg"
              className="h-6 w-6"
              fill="none"
              viewBox="0 0 24 24"
              stroke="currentColor"
            >
              {mobileMenuOpen ? (
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M6 18L18 6M6 6l12 12"
                />
              ) : (
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M4 6h16M4 12h16M4 18h16"
                />
              )}
            </svg>
          </button>
        </div>

        {mobileMenuOpen && (
          <div className="border-t border-gray-800 px-4 py-3 sm:hidden animate-slide-up">
            <div className="flex flex-col gap-2">
              <Link
                href="/map"
                className="rounded-lg px-3 py-2 text-sm text-gray-300 hover:bg-gray-800"
                onClick={() => setMobileMenuOpen(false)}
              >
                Mapa
              </Link>
              {session ? (
                <>
                  {(session.user as Record<string, unknown>)?.roles &&
                    (
                      (session.user as Record<string, unknown>)
                        .roles as string[]
                    ).includes("ROLE_MODERATOR") && (
                      <Link
                        href="/moderacion"
                        className="rounded-lg px-3 py-2 text-sm text-gray-300 hover:bg-gray-800"
                        onClick={() => setMobileMenuOpen(false)}
                      >
                        Moderación
                      </Link>
                    )}
                  <Link
                    href="/perfil"
                    className="rounded-lg px-3 py-2 text-sm text-gray-300 hover:bg-gray-800"
                    onClick={() => setMobileMenuOpen(false)}
                  >
                    Perfil
                  </Link>
                  <button
                    onClick={() => signOut({ callbackUrl: "/" })}
                    className="rounded-lg px-3 py-2 text-left text-sm text-gray-300 hover:bg-gray-800"
                  >
                    Sair
                  </button>
                </>
              ) : (
                <Link
                  href="/auth/login"
                  className="rounded-lg px-3 py-2 text-sm text-gray-300 hover:bg-gray-800"
                  onClick={() => setMobileMenuOpen(false)}
                >
                  Iniciar sesión
                </Link>
              )}
            </div>
          </div>
        )}
      </nav>

      <SafetyNotice />

      <main className="grid flex-1 gap-3 p-3 lg:min-h-0 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <aside className="flex flex-col gap-3 lg:col-start-2 lg:row-start-1">
          <Link href="/map?report=true" className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-danger-700 px-4 py-2 font-semibold text-white hover:bg-danger-800 focus-ring">
              <svg
                aria-hidden="true"
                xmlns="http://www.w3.org/2000/svg"
                className="size-5"
                viewBox="0 0 24 24"
                fill="currentColor"
              >
                <path d="M17.66 11.2C17.43 10.9 17.15 10.64 16.89 10.38C16.22 9.78 15.46 9.35 14.82 8.72C13.33 7.26 13 4.85 13.95 3C13 3.23 12.17 3.75 11.46 4.32C8.87 6.4 7.85 10.07 9.07 13.22C9.11 13.32 9.15 13.42 9.15 13.55C9.15 13.77 9 13.97 8.8 14.05C8.57 14.15 8.33 14.09 8.14 13.93C8.08 13.88 8.04 13.83 8 13.76C6.87 12.33 6.69 10.28 7.45 8.64C5.78 10 4.87 12.3 5 14.47C5.06 14.97 5.12 15.47 5.29 15.97C5.43 16.57 5.7 17.17 6 17.7C7.08 19.43 8.95 20.55 10.89 20.5C12.5 20.45 14.05 19.4 14.78 17.95C15.24 17.05 15.38 16.04 15.5 15.05C15.62 14.06 15.72 13.06 16.08 12.13C16.5 11.04 17.24 10.41 17.66 11.2Z" />
              </svg>
            Reportar incendio
          </Link>
          <PublishedReportStats />
        </aside>
        <div className="min-h-[28rem] lg:col-start-1 lg:row-start-1 lg:min-h-0">
          <FireMap />
        </div>
      </main>
    </div>
  );
}

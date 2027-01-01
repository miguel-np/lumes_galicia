"use client";

import { useState, useEffect } from "react";
import { useSession, signOut } from "next-auth/react";
import Link from "next/link";
import dynamic from "next/dynamic";
import Button from "@/components/ui/Button";
import { api } from "@/lib/api";
import { readSessionState } from "@/lib/session-state";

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
  const [severityCounts, setSeverityCounts] = useState<Record<string, number>>({});
  const severityLegend = [
    { label: "Baixo", color: "bg-green-500", key: "bajo" },
    { label: "Moderado", color: "bg-yellow-500", key: "moderado" },
    { label: "Alto", color: "bg-orange-500", key: "alto" },
    { label: "Extremo", color: "bg-red-500", key: "extremo" },
    { label: "Crítico", color: "bg-red-700", key: "critico" },
  ];

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const severities = ["bajo", "moderado", "alto", "extremo", "critico"];
        const counts: Record<string, number> = {};
        await Promise.all(
          severities.map(async (sev) => {
            const res = await api.getFireIncidents({ severity: sev, limit: 1 });
            if (!cancelled) counts[sev] = res.total;
          })
        );
        if (!cancelled) setSeverityCounts(counts);
      } catch {
        // Keep empty counts on error
      }
    })();
    return () => { cancelled = true; };
  }, []);

  return (
    <div className="relative flex h-screen flex-col overflow-hidden">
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
            <span className="text-lg font-bold text-white">
              Lume<span className="text-forest-400">Galicia</span>
            </span>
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
              <Link href="/auth/login">
                <Button variant="primary" size="sm">
                  Iniciar sesión
                </Button>
              </Link>
            )}
          </div>

          <button
            className="rounded-lg p-1.5 text-gray-400 sm:hidden"
            onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
            aria-label="Menú"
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

      <main className="relative flex-1">
        <FireMap />

        <div className="pointer-events-none absolute inset-x-0 bottom-0 h-32 bg-gradient-to-t from-gray-950/80 to-transparent" />

        <div className="absolute bottom-6 right-6 z-[1000]">
          <Link href="/map?report=true">
            <Button
              variant="danger"
              size="lg"
              className="shadow-glow transition-transform hover:scale-105"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="mr-1.5 h-5 w-5"
                viewBox="0 0 24 24"
                fill="currentColor"
              >
                <path d="M17.66 11.2C17.43 10.9 17.15 10.64 16.89 10.38C16.22 9.78 15.46 9.35 14.82 8.72C13.33 7.26 13 4.85 13.95 3C13 3.23 12.17 3.75 11.46 4.32C8.87 6.4 7.85 10.07 9.07 13.22C9.11 13.32 9.15 13.42 9.15 13.55C9.15 13.77 9 13.97 8.8 14.05C8.57 14.15 8.33 14.09 8.14 13.93C8.08 13.88 8.04 13.83 8 13.76C6.87 12.33 6.69 10.28 7.45 8.64C5.78 10 4.87 12.3 5 14.47C5.06 14.97 5.12 15.47 5.29 15.97C5.43 16.57 5.7 17.17 6 17.7C7.08 19.43 8.95 20.55 10.89 20.5C12.5 20.45 14.05 19.4 14.78 17.95C15.24 17.05 15.38 16.04 15.5 15.05C15.62 14.06 15.72 13.06 16.08 12.13C16.5 11.04 17.24 10.41 17.66 11.2Z" />
              </svg>
              Reportar incendio
            </Button>
          </Link>
        </div>

        <div className="absolute left-6 top-4 z-[1000] glass-panel p-3">
          <h2 className="mb-2 text-sm font-semibold text-gray-200">
            Incendios activos
          </h2>
          <div className="flex flex-wrap gap-1.5">
            {severityLegend.map(({ label, color, key }) => (
              <div
                key={label}
                className="flex items-center gap-1.5 rounded-full bg-gray-800/50 px-2.5 py-1 text-xs text-gray-300"
              >
                <span className={`h-2 w-2 rounded-full ${color}`} />
                {label}: {severityCounts[key] ?? "—"}
              </div>
            ))}
          </div>
        </div>
      </main>
    </div>
  );
}

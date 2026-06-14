"use client";

import { useEffect, useState } from "react";
import { useSession, signOut } from "next-auth/react";
import { useRouter } from "next/navigation";
import Link from "next/link";
import Button from "@/components/ui/Button";
import LoadingSpinner from "@/components/ui/LoadingSpinner";

interface UserStats {
  totalReports: number;
  validatedReports: number;
  rejectedReports: number;
  reputationScore: number;
}

export default function ProfilePage() {
  const { data: session, status } = useSession();
  const router = useRouter();
  const [stats, setStats] = useState<UserStats | null>(null);
  const [statsLoading, setStatsLoading] = useState(false);

  useEffect(() => {
    if (status !== "authenticated" || !session?.user) return;

    const fetchStats = async () => {
      setStatsLoading(true);
      try {
        const user = session.user as Record<string, unknown>;
        const accessToken = user.accessToken as string | undefined;
        const headers: Record<string, string> = {
          "Content-Type": "application/json",
        };
        if (accessToken) {
          headers["Authorization"] = `Bearer ${accessToken}`;
        }
        const apiUrl = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8080";
        const res = await fetch(`${apiUrl}/api/profile/stats`, { headers });
        if (res.ok) {
          const data = (await res.json()) as UserStats;
          setStats(data);
        }
      } catch {
        // Stats not available; show only session data
      } finally {
        setStatsLoading(false);
      }
    };

    fetchStats();
  }, [status, session]);

  if (status === "loading") {
    return (
      <div className="flex min-h-screen items-center justify-center">
        <LoadingSpinner size="lg" />
      </div>
    );
  }

  if (status === "unauthenticated" || !session?.user) {
    router.push("/auth/login");
    return null;
  }

  const user = session.user as {
    id?: string;
    email?: string;
    name?: string;
    roles?: string[];
  };

  const roleLabels: Record<string, string> = {
    ROLE_ADMIN: "Administrador",
    ROLE_MODERATOR: "Moderador",
    ROLE_USER: "Cidadán",
  };

  const roleNames = (user.roles ?? ["ROLE_USER"])
    .map((r: string) => roleLabels[r] ?? r)
    .join(", ");

  return (
    <div className="mx-auto max-w-2xl px-4 py-12">
      <div className="mb-8">
        <Link
          href="/"
          className="text-sm text-forest-400 hover:text-forest-300 transition-colors"
        >
          &larr; Voltar ao mapa
        </Link>
      </div>

      <div className="rounded-xl border border-gray-800 bg-gray-900/80 p-6 backdrop-blur-sm">
        <h1 className="text-2xl font-semibold text-gray-100">Perfil</h1>

        <div className="mt-6 space-y-4">
          <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-4">
            <p className="text-sm text-gray-400">Email</p>
            <p className="mt-1 font-medium text-gray-100">{user.email ?? "—"}</p>
          </div>

          {user.name && (
            <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-4">
              <p className="text-sm text-gray-400">Nome</p>
              <p className="mt-1 font-medium text-gray-100">{user.name}</p>
            </div>
          )}

          <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-4">
            <p className="text-sm text-gray-400">Rol</p>
            <p className="mt-1 font-medium text-gray-100">{roleNames}</p>
          </div>

          <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-4">
            <p className="text-sm text-gray-400">ID de usuario</p>
            <p className="mt-1 font-mono text-sm text-gray-300">{user.id ?? "—"}</p>
          </div>
        </div>

        <div className="mt-8 border-t border-gray-800 pt-6">
          <h2 className="text-lg font-medium text-gray-100">Reputación</h2>

          {statsLoading ? (
            <div className="mt-4 flex justify-center py-4">
              <LoadingSpinner size="md" />
            </div>
          ) : stats ? (
            <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-3 text-center">
                <p className="text-2xl font-bold text-forest-400">
                  {stats.totalReports}
                </p>
                <p className="mt-1 text-xs text-gray-400">Total de reportes</p>
              </div>
              <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-3 text-center">
                <p className="text-2xl font-bold text-green-400">
                  {stats.validatedReports}
                </p>
                <p className="mt-1 text-xs text-gray-400">Validados</p>
              </div>
              <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-3 text-center">
                <p className="text-2xl font-bold text-danger-400">
                  {stats.rejectedReports}
                </p>
                <p className="mt-1 text-xs text-gray-400">Rexeitados</p>
              </div>
              <div className="rounded-lg border border-gray-800 bg-gray-900/50 p-3 text-center">
                <p className="text-2xl font-bold text-gray-100">
                  {Math.round(stats.reputationScore * 100)}%
                </p>
                <p className="mt-1 text-xs text-gray-400">Puntuación</p>
              </div>
            </div>
          ) : (
            <p className="mt-4 text-sm text-gray-500">
              As estatísticas de reputación non están dispoñibles neste momento.
            </p>
          )}
        </div>

        <div className="mt-8 border-t border-gray-800 pt-6">
          <Button variant="danger" onClick={() => signOut({ callbackUrl: "/" })}>
            Pechar sesión
          </Button>
        </div>
      </div>
    </div>
  );
}

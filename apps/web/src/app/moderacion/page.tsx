"use client";

import { useEffect, useRef, useState } from "react";
import { useSession, signOut } from "next-auth/react";
import Link from "next/link";
import Button from "@/components/ui/Button";
import LoadingSpinner from "@/components/ui/LoadingSpinner";
import ModerationCard from "@/components/moderation/ModerationCard";
import ModerationReview from "@/components/moderation/ModerationReview";
import { SkeletonList } from "@/components/Skeleton";
import { useModerationQueue } from "@/hooks/useModerationQueue";
import { moderationApi, type ModerationDecision, type ModerationDetail, type ModerationStatusFilter } from "@/lib/moderation-api";
import { readSessionState } from "@/lib/session-state";

function ModerationWorkspace({ token, isAdmin }: { token: string; isAdmin: boolean }) {
  const [filter, setFilter] = useState<ModerationStatusFilter>("active");
  const { queue, loading, error, refresh } = useModerationQueue(token, filter);
  const [detail, setDetail] = useState<ModerationDetail | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const actionRequest = useRef<AbortController | null>(null);
  const claiming = useRef(false);

  useEffect(() => () => { actionRequest.current?.abort(); }, []);

  async function open(id: string, override: boolean) {
    actionRequest.current?.abort();
    const controller = new AbortController();
    actionRequest.current = controller;
    setDetail(null);
    setActionError(null);
    setDetailLoading(true);
    try {
      const data = await moderationApi.detail(token, id, override, controller.signal);
      if (!controller.signal.aborted) setDetail(data);
    } catch (error) {
      if (!controller.signal.aborted) setActionError(error instanceof Error ? error.message : "Erro ao abrir a revisión.");
    } finally {
      if (!controller.signal.aborted) setDetailLoading(false);
    }
  }

  async function claim(id: string) {
    if (claiming.current) return;
    claiming.current = true;
    setActionError(null);
    setDetailLoading(true);
    try {
      await moderationApi.claim(token, id);
      await open(id, false);
    } catch (error) {
      setActionError(error instanceof Error ? error.message : "Erro ao asumir a revisión.");
      setDetailLoading(false);
    } finally {
      claiming.current = false;
      await refresh();
    }
  }

  async function review(id: string, action: ModerationDecision, notes: string, override: boolean, publicDescription?: string) {
    await moderationApi.review(token, id, action, notes, override, publicDescription);
    setDetail(null);
    setActionError(null);
    await refresh();
  }

  const pending = queue.counts.pending ?? 0;
  const reviewing = queue.counts.in_review ?? 0;
  const approved = queue.counts.approved ?? 0;
  const rejected = queue.counts.rejected ?? 0;

  return (
    <div className="min-h-screen bg-gray-950">
      <nav className="sticky top-0 z-30 border-b border-gray-800 bg-gray-950/95 px-4 py-3 backdrop-blur-md">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
          <div className="flex min-w-0 flex-wrap items-center gap-3">
            <Link href="/" className="text-sm text-gray-300 hover:text-white focus-ring">Voltar</Link>
            <h1 className="text-lg font-bold text-white">Panel de Moderación</h1>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-sm text-gray-300">{isAdmin ? "Administración" : "Moderador"}</span>
            <Button variant="ghost" size="sm" onClick={() => signOut({ callbackUrl: "/" })}>Sair</Button>
          </div>
        </div>
      </nav>

      <main className="mx-auto max-w-7xl space-y-5 px-4 py-6">
        {!detail && (
          <>
            <div className="flex flex-wrap gap-x-6 gap-y-2 border-b border-gray-800 pb-4 text-sm text-gray-300" aria-label="Estado da cola">
              <span>Pendentes <strong className="tabular-nums text-yellow-300">{pending}</strong></span>
              <span>En revisión <strong className="tabular-nums text-white">{reviewing}</strong></span>
              <span>Aprobados <strong className="tabular-nums text-green-300">{approved}</strong></span>
              <span>Rexeitados <strong className="tabular-nums text-red-300">{rejected}</strong></span>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-xl font-semibold text-white">{filter === "supervision" ? "Cola de supervisión" : filter === "approved" ? "Avisos aprobados propios" : "Cola de revisión"}</h2>
              <div className="flex flex-wrap gap-2">
                <Button variant="secondary" onClick={() => setFilter(filter === "approved" ? "active" : "approved")} disabled={detailLoading}>
                  {filter === "approved" ? "Volver á cola de revisión" : "Avisos aprobados"}
                </Button>
                {isAdmin && (
                  <Button variant="secondary" onClick={() => setFilter(filter === "supervision" ? "active" : "supervision")} disabled={detailLoading}>
                    {filter === "supervision" ? "Volver á miña cola" : "Supervisión"}
                  </Button>
                )}
                <Button variant="ghost" onClick={() => void refresh()} disabled={detailLoading}>Actualizar</Button>
              </div>
            </div>
            {filter === "approved" && <p className="text-sm text-gray-300">Avisos da túa revisión, coa comprobación local posterior cando estea dispoñible.</p>}
            {filter === "supervision" && <p className="text-sm text-amber-300">Podes consultar un reporte asignado a outro moderador mediante acceso de supervisión rexistrado.</p>}
          </>
        )}
        {actionError && <p role="alert" className="rounded-lg border border-red-800 bg-red-950/40 p-3 text-sm text-red-200">{actionError}</p>}
        {detailLoading ? (
          <div role="status" className="flex items-center gap-2 py-8 text-gray-300"><LoadingSpinner size="sm" /> Cargando revisión…</div>
        ) : detail ? (
          <ModerationReview key={detail.id} detail={detail} token={token} onClose={() => setDetail(null)} onReview={review} />
        ) : loading ? (
          <SkeletonList count={3} />
        ) : error ? (
          <div role="alert" className="rounded-xl border border-red-800 bg-red-950/40 p-5 space-y-3">
            <p className="text-sm text-red-200">{error}</p>
            <Button variant="secondary" onClick={() => void refresh()}>Téntao de novo</Button>
          </div>
        ) : queue.items.length === 0 ? (
          <div className="space-y-3 py-12 text-center">
            <p className="text-lg font-medium text-gray-200">Cola de moderación baleira</p>
            <p className="text-sm text-gray-400">Non hai reportes dispoñibles para esta cola.</p>
            <Button variant="ghost" onClick={() => void refresh()}>Comprobar de novo</Button>
          </div>
        ) : (
          <div className="space-y-3">
            {queue.items.map((item) => <ModerationCard key={item.id} item={item} onClaim={(id) => void claim(id)} onOpen={(id, override) => void open(id, override)} isLoading={detailLoading} />)}
          </div>
        )}
      </main>
    </div>
  );
}

export default function ModeracionPage() {
  const { data: session, status } = useSession();
  const state = readSessionState(session);
  const token = state.kind === "active" ? state.accessToken : undefined;
  const isAdmin = state.kind === "active" && state.roles.includes("ROLE_ADMIN");
  const isModerator = state.kind === "active" && state.roles.includes("ROLE_MODERATOR");
  if (status === "loading") return <div className="flex min-h-screen items-center justify-center bg-gray-950"><LoadingSpinner size="lg" /></div>;
  if (!token || (!isAdmin && !isModerator)) {
    return <main className="mx-auto max-w-xl space-y-3 p-6 text-gray-200"><h1 className="text-xl font-semibold">Moderación</h1><p>Precisas iniciar sesión como moderador autorizado.</p><Link className="text-green-300 underline" href="/auth/login?callbackUrl=%2Fmoderacion">Iniciar sesión</Link></main>;
  }
  // The key changes when the authenticated session changes, so private photos and stale requests are discarded.
  return <ModerationWorkspace key={token} token={token} isAdmin={isAdmin} />;
}

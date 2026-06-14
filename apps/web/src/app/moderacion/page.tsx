"use client";

import { useState, useCallback, useEffect } from "react";
import { useSession, signOut } from "next-auth/react";
import Link from "next/link";
import toast from "react-hot-toast";
import Button from "@/components/ui/Button";
import Modal from "@/components/ui/Modal";
import LoadingSpinner from "@/components/ui/LoadingSpinner";
import ModerationCard from "@/components/moderation/ModerationCard";
import ValidationDetails from "@/components/moderation/ValidationDetails";
import { useModerationQueue } from "@/hooks/useModerationQueue";

export default function ModeracionPage() {
  const { data: session, status: sessionStatus } = useSession();
  const {
    currentItem,
    items,
    total,
    loading,
    error,
    actionLoading,
    approve,
    reject,
    skip,
    refresh,
    stats,
  } = useModerationQueue({ status: "pendiente" });

  const [detailModalOpen, setDetailModalOpen] = useState(false);
  const [reviewNote, setReviewNote] = useState("");
  const [noteModalOpen, setNoteModalOpen] = useState(false);
  const [pendingAction, setPendingAction] = useState<
    "aprobado" | "rechazado" | null
  >(null);

  const handleApprove = useCallback(
    async (id: string) => {
      try {
        await approve(id, reviewNote || undefined);
        toast.success("Reporte aprobado");
        setReviewNote("");
        setPendingAction(null);
      } catch (err) {
        toast.error(
          err instanceof Error ? err.message : "Erro ao aprobar"
        );
      }
    },
    [approve, reviewNote]
  );

  const handleReject = useCallback(
    async (id: string) => {
      try {
        await reject(id, reviewNote || undefined);
        toast.success("Reporte rexeitado");
        setReviewNote("");
        setPendingAction(null);
      } catch (err) {
        toast.error(
          err instanceof Error ? err.message : "Erro ao rexeitar"
        );
      }
    },
    [reject, reviewNote]
  );

  const handleSkip = useCallback(
    (id: string) => {
      skip();
    },
    [skip]
  );

  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (noteModalOpen || detailModalOpen) return;

      if (e.key === "a" || e.key === "A") {
        e.preventDefault();
        if (currentItem) handleApprove(currentItem.id);
      } else if (e.key === "r" || e.key === "R") {
        e.preventDefault();
        if (currentItem) {
          setPendingAction("rechazado");
          setNoteModalOpen(true);
        }
      } else if (e.key === "s" || e.key === "S") {
        e.preventDefault();
        skip();
      }
    };

    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [
    currentItem,
    handleApprove,
    handleReject,
    skip,
    noteModalOpen,
    detailModalOpen,
  ]);

  if (sessionStatus === "loading") {
    return (
      <div className="flex h-screen items-center justify-center bg-gray-950">
        <LoadingSpinner size="lg" />
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-gray-950">
      <nav className="sticky top-0 z-50 border-b border-gray-800 bg-gray-950/90 px-4 py-2.5 backdrop-blur-md">
        <div className="mx-auto flex max-w-7xl items-center justify-between">
          <div className="flex items-center gap-4">
            <Link
              href="/"
              className="flex items-center gap-2 text-sm text-gray-400 transition-colors hover:text-white"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-4 w-4"
                viewBox="0 0 20 20"
                fill="currentColor"
              >
                <path
                  fillRule="evenodd"
                  d="M9.707 16.707a1 1 0 01-1.414 0l-6-6a1 1 0 010-1.414l6-6a1 1 0 011.414 1.414L5.414 9H17a1 1 0 110 2H5.414l4.293 4.293a1 1 0 010 1.414z"
                  clipRule="evenodd"
                />
              </svg>
              Voltar
            </Link>
            <h1 className="text-lg font-bold text-white">Panel de Moderación</h1>
          </div>

          <div className="flex items-center gap-3">
            <button
              onClick={refresh}
              className="rounded-lg p-1.5 text-gray-400 transition-colors hover:bg-gray-800 hover:text-white"
              aria-label="Actualizar"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-5 w-5"
                viewBox="0 0 20 20"
                fill="currentColor"
              >
                <path
                  fillRule="evenodd"
                  d="M4 2a1 1 0 011 1v2.101a7.002 7.002 0 0111.601 2.566 1 1 0 11-1.885.666A5.002 5.002 0 005.999 7H9a1 1 0 010 2H4a1 1 0 01-1-1V3a1 1 0 011-1zm.008 9.057a1 1 0 011.276.61A5.002 5.002 0 0014.001 13H11a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0v-2.101a7.002 7.002 0 01-11.601-2.566 1 1 0 01.61-1.276z"
                  clipRule="evenodd"
                />
              </svg>
            </button>

            {Array.isArray(((session?.user as unknown as Record<string, unknown> | undefined))?.roles) && (
              <div className="rounded-full bg-forest-500/10 px-2.5 py-0.5 text-xs font-medium text-forest-400">
                Moderador
              </div>
            )}

            <Button
              variant="ghost"
              size="sm"
              onClick={() => signOut({ callbackUrl: "/" })}
            >
              Sair
            </Button>
          </div>
        </div>
      </nav>

      <main className="mx-auto max-w-7xl px-4 py-6">
        <div className="mb-6 flex flex-wrap items-center gap-4">
          <div className="glass-panel px-4 py-2.5 text-sm">
            <span className="text-gray-400">Pendentes: </span>
            <span className="font-semibold text-yellow-400">{stats.pending}</span>
          </div>
          <div className="glass-panel px-4 py-2.5 text-sm">
            <span className="text-gray-400">Aprobados: </span>
            <span className="font-semibold text-green-400">{stats.approved}</span>
          </div>
          <div className="glass-panel px-4 py-2.5 text-sm">
            <span className="text-gray-400">Rexeitados: </span>
            <span className="font-semibold text-red-400">{stats.rejected}</span>
          </div>
          <div className="glass-panel px-4 py-2.5 text-sm">
            <span className="text-gray-400">Total: </span>
            <span className="font-semibold text-gray-200">{stats.total}</span>
          </div>

          <div className="ml-auto flex items-center gap-1.5 text-xs text-gray-500">
            <span>Atallos:</span>
            <kbd className="rounded-md border border-gray-700 bg-gray-900 px-1.5 py-0.5 font-mono text-forest-400">
              A
            </kbd>
            <span>Aprobar</span>
            <kbd className="rounded-md border border-gray-700 bg-gray-900 px-1.5 py-0.5 font-mono text-danger-400">
              R
            </kbd>
            <span>Rexeitar</span>
            <kbd className="rounded-md border border-gray-700 bg-gray-900 px-1.5 py-0.5 font-mono text-gray-400">
              S
            </kbd>
            <span>Saltar</span>
          </div>
        </div>

        {loading ? (
          <div className="flex items-center justify-center py-20">
            <div className="text-center">
              <LoadingSpinner size="lg" className="mb-4" />
              <p className="text-sm text-gray-500">Cargando cola de moderación...</p>
            </div>
          </div>
        ) : error ? (
          <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-6 text-center">
            <p className="text-sm text-red-400">Erro: {error}</p>
            <Button
              variant="ghost"
              size="sm"
              className="mt-3"
              onClick={refresh}
            >
              Téntao de novo
            </Button>
          </div>
        ) : items.length === 0 ? (
          <div className="py-20 text-center">
            <svg
              xmlns="http://www.w3.org/2000/svg"
              className="mx-auto mb-4 h-12 w-12 text-gray-600"
              fill="none"
              viewBox="0 0 24 24"
              stroke="currentColor"
            >
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeWidth={1.5}
                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
              />
            </svg>
            <p className="text-lg font-medium text-gray-400">
              Cola de moderación baleira
            </p>
            <p className="mt-1 text-sm text-gray-500">
              Non hai reportes pendentes de revisión
            </p>
            <Button
              variant="ghost"
              size="sm"
              className="mt-4"
              onClick={refresh}
            >
              Comprobar de novo
            </Button>
          </div>
        ) : (
          <div className="space-y-4">
            {items.map((item) => (
              <ModerationCard
                key={item.id}
                item={item}
                onApprove={handleApprove}
                onReject={(id) => {
                  setPendingAction("rechazado");
                  setNoteModalOpen(true);
                }}
                onSkip={handleSkip}
                isLoading={actionLoading}
              />
            ))}
          </div>
        )}
      </main>

      <Modal
        isOpen={detailModalOpen}
        onClose={() => setDetailModalOpen(false)}
        title="Revisión detallada"
        size="xl"
      >
        {currentItem && (
          <div className="space-y-4">
            {currentItem.photoUrl && (
              <div className="overflow-hidden rounded-xl bg-gray-900">
                <img
                  src={currentItem.photoUrl}
                  alt="Foto a revisar"
                  className="max-h-[500px] w-full object-contain"
                />
              </div>
            )}
            <ValidationDetails results={currentItem.validationResults} />
          </div>
        )}
      </Modal>

      <Modal
        isOpen={noteModalOpen}
        onClose={() => {
          setNoteModalOpen(false);
          setPendingAction(null);
        }}
        title={
          pendingAction === "rechazado" ? "Rexeitar reporte" : "Nota de revisión"
        }
        size="md"
        footer={
          <div className="flex gap-2">
            <Button
              variant="ghost"
              onClick={() => {
                setNoteModalOpen(false);
                setPendingAction(null);
                setReviewNote("");
              }}
              disabled={actionLoading}
            >
              Cancelar
            </Button>
            <Button
              variant="danger"
              onClick={() => {
                if (currentItem && pendingAction) {
                  if (pendingAction === "rechazado") {
                    handleReject(currentItem.id);
                  }
                  setNoteModalOpen(false);
                }
              }}
              isLoading={actionLoading}
            >
              Confirmar rexeitamento
            </Button>
          </div>
        }
      >
        <div className="space-y-3">
          <p className="text-sm text-gray-400">
            Por que rexeitas este reporte? Engade unha nota para o rexistro.
          </p>
          <textarea
            value={reviewNote}
            onChange={(e) => setReviewNote(e.target.value)}
            rows={4}
            className="w-full rounded-xl border border-gray-700 bg-gray-900 px-4 py-3 text-sm text-gray-200 focus-ring"
            placeholder="Motivo do rexeitamento..."
            autoFocus
          />
        </div>
      </Modal>
    </div>
  );
}

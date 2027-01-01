"use client";

import type { ModerationSummary } from "@/lib/moderation-api";
import SeverityBadge from "../ui/SeverityBadge";
import Button from "../ui/Button";

const severity = { low: "bajo", medium: "moderado", high: "alto", critical: "critico" } as const;
const statusLabel = { pending: "Pendente", in_review: "En revisión", approved: "Aprobado", rejected: "Rexeitado" };

interface ModerationCardProps {
  item: ModerationSummary;
  onClaim: (id: string) => void;
  onOpen: (id: string, override: boolean) => void;
  isLoading?: boolean;
}

export default function ModerationCard({ item, onClaim, onOpen, isLoading = false }: ModerationCardProps) {
  return (
    <article className="glass-panel flex min-w-0 flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <SeverityBadge severity={severity[item.severity]} />
          <span className="text-sm font-medium text-gray-200">{statusLabel[item.status]}</span>
        </div>
        <p className="text-sm text-gray-400">
          Prioridade {item.priority} · {new Date(item.created_at).toLocaleString("gl-ES", { dateStyle: "medium", timeStyle: "short" })}
        </p>
        {item.can_claim && <p className="text-sm text-gray-300">Asume o reporte para consultar os datos e a fotografía privada.</p>}
        {!item.can_claim && !item.can_view && item.can_override && <p className="text-sm text-gray-300">Asignado a outro moderador. O acceso de supervisión quedará rexistrado.</p>}
      </div>
      <div className="flex flex-wrap gap-2">
        {item.can_claim && <Button onClick={() => onClaim(item.id)} disabled={isLoading}>Asumir revisión</Button>}
        {item.can_view && <Button onClick={() => onOpen(item.id, false)} disabled={isLoading}>Abrir revisión</Button>}
        {!item.can_claim && !item.can_view && item.can_override && (
          <Button variant="secondary" onClick={() => onOpen(item.id, true)} disabled={isLoading}>Acceder en supervisión</Button>
        )}
      </div>
    </article>
  );
}

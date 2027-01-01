"use client";

import { useEffect, useRef, useState } from "react";
import { moderationApi, type ModerationDecision, type ModerationDetail } from "@/lib/moderation-api";
import Button from "../ui/Button";
import SeverityBadge from "../ui/SeverityBadge";

const severity = { low: "bajo", medium: "moderado", high: "alto", critical: "critico" } as const;

interface Props {
  detail: ModerationDetail;
  token: string;
  onClose: () => void;
  onReview: (id: string, action: ModerationDecision, notes: string, override: boolean, publicDescription?: string) => Promise<void>;
}

function score(value: number | null): string {
  return value === null ? "Non dispoñible" : new Intl.NumberFormat("gl-ES", { maximumFractionDigits: 3 }).format(value);
}

export default function ModerationReview({ detail, token, onClose, onReview }: Props) {
  const [photoUrl, setPhotoUrl] = useState<string | null>(null);
  const [photoLoading, setPhotoLoading] = useState(false);
  const [photoError, setPhotoError] = useState<string | null>(null);
  const [action, setAction] = useState<ModerationDecision | null>(null);
  const [notes, setNotes] = useState("");
  const [publicDescription, setPublicDescription] = useState("");
  const [publicDescriptionReviewed, setPublicDescriptionReviewed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [reviewError, setReviewError] = useState<string | null>(null);
  const photoRequest = useRef<AbortController | null>(null);
  const objectUrl = useRef<string | null>(null);
  const submitting = useRef(false);

  const abortPhoto = () => {
    photoRequest.current?.abort();
    if (objectUrl.current) {
      URL.revokeObjectURL(objectUrl.current);
      objectUrl.current = null;
    }
  };

  useEffect(() => {
    return () => {
      photoRequest.current?.abort();
      if (objectUrl.current) URL.revokeObjectURL(objectUrl.current);
      objectUrl.current = null;
    };
  }, [detail.id, token]);

  async function loadPhoto() {
    abortPhoto();
    setPhotoUrl(null);
    setPhotoError(null);
    setPhotoLoading(true);
    const controller = new AbortController();
    photoRequest.current = controller;
    try {
      const image = await moderationApi.photo(token, detail.id, detail.override, controller.signal);
      if (controller.signal.aborted) return;
      objectUrl.current = URL.createObjectURL(image);
      setPhotoUrl(objectUrl.current);
    } catch (error) {
      if (!controller.signal.aborted) setPhotoError(error instanceof Error ? error.message : "Foto non dispoñible.");
    } finally {
      if (!controller.signal.aborted) setPhotoLoading(false);
    }
  }

  const requiresNotes = action === "reject" || detail.override;
  const needsTextReview = action === "approve" && publicDescription.trim() !== "";
  const canSubmit = detail.can_review && action !== null && (!requiresNotes || notes.trim() !== "") && (!needsTextReview || publicDescriptionReviewed) && !busy;

  async function confirm() {
    if (!canSubmit || !action || submitting.current) return;
    submitting.current = true;
    setBusy(true);
    setReviewError(null);
    try {
      if (needsTextReview) {
        await onReview(detail.id, action, notes.trim(), detail.override, publicDescription.trim());
      } else {
        await onReview(detail.id, action, notes.trim(), detail.override);
      }
    } catch (error) {
      setReviewError(error instanceof Error ? error.message : "Non se puido gardar a decisión.");
    } finally {
      submitting.current = false;
      setBusy(false);
    }
  }

  return (
    <section className="glass-panel space-y-5 p-4 sm:p-6" aria-labelledby="moderation-detail-heading">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 space-y-2">
          <h2 id="moderation-detail-heading" className="text-xl font-semibold text-white">Revisión do reporte</h2>
          <div className="flex flex-wrap gap-2"><SeverityBadge severity={severity[detail.report.severity]} /><span className="text-sm text-gray-300">Prioridade {detail.priority}</span></div>
          {detail.override && <p className="text-sm font-medium text-amber-300">Supervisión administrativa · acceso e decisión rexistrados.</p>}
        </div>
        <Button variant="ghost" onClick={onClose} disabled={busy}>Volver á cola</Button>
      </div>
      <div className="space-y-2">
        <h3 className="font-medium text-gray-100">Datos orixinais do aviso (privados)</h3>
        <p className="break-words text-base leading-relaxed text-gray-200">{detail.report.description || "Non se achegou unha descrición."}</p>
        <dl className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
          <div><dt className="text-gray-400">Coordenadas declaradas</dt><dd className="tabular-nums text-gray-100">{detail.report.latitude.toFixed(5)}, {detail.report.longitude.toFixed(5)}</dd></div>
          <div><dt className="text-gray-400">Data do aviso</dt><dd className="text-gray-100">{new Date(detail.created_at).toLocaleString("gl-ES", { dateStyle: "medium", timeStyle: "short" })}</dd></div>
          <div><dt className="text-gray-400">Puntuación técnica</dt><dd className="text-gray-100">{score(detail.report.technical_score)}</dd></div>
          <div><dt className="text-gray-400">Puntuación automática</dt><dd className="text-gray-100">{score(detail.report.ai_score)}</dd></div>
        </dl>
        <p className="text-sm text-gray-400">As puntuacións son sinais auxiliares, non unha confirmación do incendio.</p>
      </div>
      <section className="space-y-1 rounded-lg border border-gray-700/60 p-3 text-sm text-gray-300" aria-label="Comparación de imaxes">
        {detail.similarity_assessment?.status === "possible_match" ? (
          <>
            <h3 className="font-medium text-amber-200">Posible coincidencia de imaxes</h3>
            <p>Detectouse unha imaxe similar entre avisos anteriores das últimas {detail.similarity_assessment.window_hours} h a menos de {detail.similarity_assessment.radius_meters} m. Non confirma que sexa un duplicado; a decisión require revisión humana.</p>
          </>
        ) : detail.similarity_assessment?.status === "no_match" ? (
          <p>Non se atoparon coincidencias no intervalo de {detail.similarity_assessment.window_hours} h e {detail.similarity_assessment.radius_meters} m. Isto non garante que a imaxe sexa única.</p>
        ) : <p>Comparación de imaxes non dispoñible ou insuficiente.</p>}
      </section>
      {detail.post_publication_check && (
        <section className="space-y-2 border-t border-gray-700/50 pt-4" aria-labelledby="local-review-heading">
          <h3 id="local-review-heading" className="font-medium text-gray-100">Comprobación local posterior</h3>
          {detail.post_publication_check.status === "scheduled" ? (
            <p className="text-sm text-gray-300">Programada para {new Date(detail.post_publication_check.due_at).toLocaleString("gl-ES", { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Madrid" })}.</p>
          ) : detail.post_publication_check.status === "obsolete" ? (
            <p className="text-sm text-gray-300">Non se comprobou: a publicación xa non está vixente.</p>
          ) : (
            <div className="space-y-1 text-sm text-gray-200">
              <p>Comprobación local realizada.</p>
              <p>Avisos publicados próximos: {detail.post_publication_check.nearby_published_count}</p>
              <p>Deteccións FIRMS almacenadas: {detail.post_publication_check.firms_matches_capped ? "100 ou máis" : detail.post_publication_check.stored_firms_matches}</p>
            </div>
          )}
          <p className="text-sm text-gray-300">Só evidencia histórica almacenada; a cobertura pode ser incompleta. Non confirma nin descarta un incendio e non modifica o estado público.</p>
        </section>
      )}
      <div className="space-y-3 border-t border-gray-700/50 pt-4">
        <h3 className="font-medium text-gray-100">Fotografía privada</h3>
        {!detail.report.has_photo ? <p className="text-sm text-gray-400">Este aviso non ten unha fotografía privada dispoñible.</p> : photoUrl ? (
          <div className="space-y-2">
            {/* A revocable local blob URL is created only by the authenticated image endpoint. */}
            <img src={photoUrl} alt="Fotografía privada achegada co aviso" className="max-h-[28rem] w-full rounded-lg bg-gray-900 object-contain" />
            <Button variant="ghost" onClick={() => { abortPhoto(); setPhotoUrl(null); }}>Ocultar fotografía</Button>
          </div>
        ) : <Button variant="secondary" onClick={loadPhoto} isLoading={photoLoading}>Ver fotografía privada</Button>}
        {photoError && <p role="alert" className="text-sm text-red-300">{photoError}</p>}
      </div>
      {detail.can_review && (
        <div className="space-y-4 border-t border-gray-700/50 pt-4">
          <h3 className="font-medium text-gray-100">Decisión de moderación</h3>
          {action === null ? (
            <div className="flex flex-wrap gap-2">
              <Button onClick={() => setAction("approve")}>Aprobar reporte</Button>
              <Button variant="danger" onClick={() => setAction("reject")}>Rexeitar reporte</Button>
            </div>
          ) : (
            <div className="space-y-3 rounded-xl border border-gray-600 p-4">
              <p className="text-base text-gray-100">{action === "approve" ? "A aprobación publicará o aviso cunha localización aproximada. Os datos orixinais seguirán privados." : "O rexeitamento impedirá a publicación do aviso."}</p>
              {action === "approve" && (
                <div className="space-y-2 border-b border-gray-700 pb-4">
                  <label htmlFor="public-description" className="block text-sm font-medium text-gray-200">Descrición pública (opcional)</label>
                  <textarea id="public-description" value={publicDescription} onChange={(event) => {
                    setPublicDescription(event.target.value);
                    setPublicDescriptionReviewed(false);
                  }} disabled={busy} maxLength={1000} rows={3} className="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-base text-gray-100 focus-ring" aria-describedby="public-description-hint" />
                  <p id="public-description-hint" className="text-sm text-gray-300">Redacta só información útil e revisada. Exclúe nomes, enderezos exactos, teléfonos e detalles que identifiquen persoas. Se non podes facelo, deixa o campo en branco: publicarase sen descrición.</p>
                  {needsTextReview && (
                    <label className="flex items-start gap-2 text-sm text-gray-200">
                      <input type="checkbox" className="mt-1 h-4 w-4 shrink-0 focus-ring" checked={publicDescriptionReviewed} onChange={(event) => setPublicDescriptionReviewed(event.target.checked)} disabled={busy} />
                      <span>Confirmei que o texto público non contén datos persoais.</span>
                    </label>
                  )}
                </div>
              )}
              <label htmlFor="moderation-note" className="block text-sm font-medium text-gray-200">Motivo da revisión</label>
              <textarea id="moderation-note" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={2000} required={requiresNotes} disabled={busy} rows={3} className="w-full rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-base text-gray-100 focus-ring" aria-describedby="review-note-hint" />
              <p id="review-note-hint" className="text-sm text-gray-400">{requiresNotes ? "Motivo obrigatorio." : "Motivo opcional."}</p>
              {reviewError && <p role="alert" className="text-sm text-red-300">{reviewError}</p>}
              <div className="flex flex-wrap gap-2">
                <Button variant="ghost" disabled={busy} onClick={() => { setAction(null); setReviewError(null); setPublicDescriptionReviewed(false); }}>Cancelar decisión</Button>
                <Button variant={action === "approve" ? "primary" : "danger"} disabled={!canSubmit} isLoading={busy} onClick={confirm}>{action === "approve" ? "Confirmar aprobación" : "Confirmar rexeitamento"}</Button>
              </div>
            </div>
          )}
        </div>
      )}
    </section>
  );
}

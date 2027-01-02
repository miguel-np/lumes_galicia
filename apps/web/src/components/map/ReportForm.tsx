"use client";

import { useState, useCallback } from "react";
import dynamic from "next/dynamic";
import Link from "next/link";
import toast from "react-hot-toast";
import Button from "@/components/ui/Button";
import Modal from "@/components/ui/Modal";
import { api, ApiError } from "@/lib/api";
import { parseReportLocation } from "@/lib/report-location";
import { severityLevels, type SeverityLevel } from "@lume-galicia/shared-types";
import { severityLabel, isSeverityLevel } from "@/lib/domain-presentation";
import SafetyNotice from "@/components/safety/SafetyNotice";

const ReportLocationPicker = dynamic(
  () => import("@/components/map/ReportLocationPicker"),
  {
    ssr: false,
    loading: () => (
      <p role="status" className="text-sm text-gray-400">
        Cargando selector de mapa…
      </p>
    ),
  }
);

type SeverityFilter = "" | SeverityLevel;

interface ReportFormData {
  latitude: string;
  longitude: string;
  description: string;
  photo: File | null;
  severity: SeverityFilter;
}

export default function ReportForm({
  open,
  onClose,
}: {
  open: boolean;
  onClose: () => void;
}) {
  const [reportForm, setReportForm] = useState<ReportFormData>({
    latitude: "",
    longitude: "",
    description: "",
    photo: null,
    severity: "",
  });
  const [submitting, setSubmitting] = useState(false);
  const [locationConfirmed, setLocationConfirmed] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [needsReauth, setNeedsReauth] = useState(false);
  const location = parseReportLocation(reportForm.latitude, reportForm.longitude);
  const selectLocation = useCallback((latitude: string, longitude: string) => {
    setReportForm((previous) => ({ ...previous, latitude, longitude }));
    setLocationConfirmed(false);
    setSubmitError(null);
    setNeedsReauth(false);
  }, []);

  const handleSubmitReport = async () => {
    if (submitting || !location || !locationConfirmed) return;
    setSubmitError(null);
    setNeedsReauth(false);
    if (!reportForm.severity) {
      setSubmitError("Escolle a gravidade estimada do aviso.");
      return;
    }
    if (!reportForm.description.trim()) {
      toast.error("Engade unha descrición do incendio");
      return;
    }

    setSubmitting(true);
    try {
      await api.submitReport({
        latitude: location.latitude,
        longitude: location.longitude,
        description: reportForm.description,
        photo: reportForm.photo,
        severity: reportForm.severity,
      });
      toast.success("Aviso recibido pola plataforma. Non se enviou a emerxencias.");
      onClose();
      setLocationConfirmed(false);
      setReportForm({
        latitude: "",
        longitude: "",
        description: "",
        photo: null,
        severity: "",
      });
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        setNeedsReauth(true);
        setSubmitError(
          "A sesión caducou. O aviso consérvase nesta pestana. Inicia sesión e despois comproba o envío."
        );
      } else if (err instanceof ApiError && err.status === 422) {
        setSubmitError(
          "A foto non cumpre os requisitos de calidade. Selecciona outra imaxe."
        );
      } else if (err instanceof ApiError && err.status === 413) {
        setSubmitError("A foto supera o tamaño permitido. Selecciona outra imaxe.");
      } else if (err instanceof ApiError && err.status === 429) {
        setSubmitError("Límite de avisos alcanzado. Os datos consérvanse.");
      } else if (err instanceof ApiError && err.status === 400) {
        setSubmitError("Revisa os datos do aviso. Os datos consérvanse.");
      } else {
        setSubmitError(
          "Non se puido confirmar o envío do aviso. Os datos consérvanse; comproba a conexión antes de repetir."
        );
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Modal
      isOpen={open}
      onClose={() => {
        if (!submitting) onClose();
      }}
      title="Reportar incendio forestal"
      size="lg"
      footer={
        <div className="flex gap-2">
          <Button variant="ghost" onClick={() => onClose()} disabled={submitting}>
            Cancelar
          </Button>
          <Button
            variant="danger"
            onClick={handleSubmitReport}
            isLoading={submitting}
            disabled={!location || !locationConfirmed}
          >
            Enviar reporte
          </Button>
        </div>
      }
    >
      <div className="space-y-4">
        <SafetyNotice context="report" />
        <fieldset className="min-w-0 space-y-3">
          <legend className="mb-1 font-medium text-gray-200">
            Localización do aviso
          </legend>
          <p id="location-help" className="text-sm text-gray-400">
            Selecciona no mapa ou escribe as coordenadas do foco. Non se usa a túa
            localización automática.
          </p>
          <ReportLocationPicker location={location} onSelect={selectLocation} />
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label
                htmlFor="report-latitude"
                className="mb-1 block text-sm text-gray-400"
              >
                Latitude
              </label>
              <input
                id="report-latitude"
                type="number"
                step="any"
                min={41}
                max={44}
                required
                value={reportForm.latitude}
                onChange={(e) => selectLocation(e.target.value, reportForm.longitude)}
                aria-describedby="location-help"
                className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                placeholder="41 a 44"
              />
            </div>
            <div>
              <label
                htmlFor="report-longitude"
                className="mb-1 block text-sm text-gray-400"
              >
                Lonxitude
              </label>
              <input
                id="report-longitude"
                type="number"
                step="any"
                min={-9.5}
                max={-6.5}
                required
                value={reportForm.longitude}
                onChange={(e) => selectLocation(reportForm.latitude, e.target.value)}
                aria-describedby="location-help"
                className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                placeholder="-9.5 a -6.5"
              />
            </div>
          </div>
          {!location && (reportForm.latitude || reportForm.longitude) && (
            <p role="status" className="text-sm text-amber-200">
              Indica coordenadas válidas: latitude 41–44 e lonxitude -9,5 a -6,5.
            </p>
          )}
          <label className="flex items-start gap-2 text-sm text-gray-200">
            <input
              type="checkbox"
              className="mt-1 h-4 w-4 shrink-0"
              checked={locationConfirmed}
              disabled={!location}
              onChange={(e) => setLocationConfirmed(e.target.checked)}
            />
            Confirmo que esta é a localización do foco.
          </label>
        </fieldset>

        {submitError && (
          <div
            role="alert"
            className="rounded-lg border border-red-500/30 p-3 text-sm text-red-300"
          >
            <p>{submitError}</p>
            {needsReauth && (
              <Link
                href="/auth/login"
                target="_blank"
                rel="noopener noreferrer"
                className="mt-2 inline-block font-medium underline"
              >
                Iniciar sesión noutra pestana
              </Link>
            )}
          </div>
        )}

        <div>
          <label htmlFor="report-severity" className="mb-1 block text-sm text-gray-200">
            Gravidade estimada (obrigatoria)
          </label>
          <select
            id="report-severity"
            required
            value={reportForm.severity}
            aria-describedby="report-severity-help"
            onChange={(event) => {
              const value = event.target.value;
              setReportForm((previous) => ({
                ...previous,
                severity: isSeverityLevel(value) ? value : "",
              }));
            }}
            className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-gray-100 focus-ring"
          >
            <option value="">Escolle a gravidade</option>
            {severityLevels.map((severity) => (
              <option key={severity} value={severity}>
                {severityLabel(severity)}
              </option>
            ))}
          </select>
          <p id="report-severity-help" className="mt-1 text-sm text-gray-300">
            Valora só o que observas. Se hai perigo inmediato, chama ao 112.
          </p>
        </div>

        <div>
          <label htmlFor="report-photo" className="mb-1 block text-sm text-gray-400">
            Foto do incendio (opcional)
          </label>
          <input
            id="report-photo"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onChange={(e) => {
              const file = e.target.files?.[0] || null;
              if (file && file.size > 10 * 1024 * 1024) {
                e.target.value = "";
                setReportForm((prev) => ({ ...prev, photo: null }));
                setSubmitError(
                  "A foto supera os 10 MiB. Escolle outra ou continúa sen foto."
                );
                return;
              }
              setSubmitError(null);
              setReportForm((prev) => ({ ...prev, photo: file }));
            }}
            className="block w-full text-sm text-gray-400 file:mr-4 file:rounded-lg file:border-0 file:bg-gray-800 file:px-4 file:py-2 file:text-sm file:text-gray-200 hover:file:bg-gray-700"
          />
          <p className="mt-1 text-xs text-gray-400">
            Formatos aceptados: JPEG, PNG, WebP. Máximo 10 MiB.
          </p>
        </div>

        <div>
          <label
            htmlFor="report-description"
            className="mb-1 block text-sm text-gray-400"
          >
            Descrición <span className="text-danger-500">*</span>
          </label>
          <textarea
            id="report-description"
            value={reportForm.description}
            onChange={(e) =>
              setReportForm((prev) => ({
                ...prev,
                description: e.target.value,
              }))
            }
            rows={4}
            className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-gray-200 focus-ring"
            placeholder="Describe o que ves: magnitude do lume, proximidade a vivendas, fume, etc."
          />
        </div>

        <p className="text-xs text-gray-400">
          Non pedimos o teu nome nin teléfono. Evita incluír datos persoais na descrición
          ou na foto.
        </p>
      </div>
    </Modal>
  );
}

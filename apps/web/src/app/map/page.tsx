"use client";

import { useState, useCallback, useRef, useSyncExternalStore, Suspense } from "react";
import { useSearchParams } from "next/navigation";
import dynamic from "next/dynamic";
import Link from "next/link";
import toast from "react-hot-toast";
import Button from "@/components/ui/Button";
import SeverityBadge from "@/components/ui/SeverityBadge";
import Modal from "@/components/ui/Modal";
import LoadingSpinner from "@/components/ui/LoadingSpinner";
import { SkeletonList } from "@/components/Skeleton";
import { useFireReports } from "@/hooks/useFireReports";
import { api, ApiError } from "@/lib/api";
import { parseReportLocation } from "@/lib/report-location";
import type { FireReport } from "@/lib/adapters";
import { severityLevels, type SeverityLevel } from "@lume-galicia/shared-types";
import { severityLabel, isSeverityLevel, reportStatusLabel } from "@/lib/domain-presentation";
import SafetyNotice from "@/components/safety/SafetyNotice";

const FireMap = dynamic(() => import("@/components/map/FireMap"), {
  ssr: false,
  loading: () => (
    <div className="flex h-full w-full items-center justify-center bg-gray-900">
      <LoadingSpinner size="lg" />
    </div>
  ),
});

const ReportLocationPicker = dynamic(() => import("@/components/map/ReportLocationPicker"), {
  ssr: false,
  loading: () => <p role="status" className="text-sm text-gray-400">Cargando selector de mapa…</p>,
});

const desktopSidebarQuery = "(min-width: 640px)";

function subscribeToDesktopViewport(onChange: () => void) {
  const media = window.matchMedia(desktopSidebarQuery);
  media.addEventListener("change", onChange);
  return () => media.removeEventListener("change", onChange);
}

function isDesktopViewport() {
  return window.matchMedia(desktopSidebarQuery).matches;
}

const getServerViewport = () => false;

type SeverityFilter = "" | SeverityLevel;

interface ReportFormData {
  latitude: string;
  longitude: string;
  description: string;
  reporterName: string;
  reporterEmail: string;
  reporterPhone: string;
  photo: File | null;
}

export default function MapPage() {
  return <Suspense fallback={<LoadingSpinner size="lg" />}><MapContent /></Suspense>;
}

function MapContent() {
  const searchParams = useSearchParams();
  const showReport = searchParams.get("report") === "true";

  const [severityFilter, setSeverityFilter] = useState<SeverityFilter>("");
  const [startDate, setStartDate] = useState("");
  const [endDate, setEndDate] = useState("");
  const [selectedReport, setSelectedReport] = useState<FireReport | null>(null);
  const [detailModalOpen, setDetailModalOpen] = useState(false);
  const [reportModalOpen, setReportModalOpen] = useState(showReport);
  const [previousShowReport, setPreviousShowReport] = useState(showReport);
  if (previousShowReport !== showReport) {
    setPreviousShowReport(showReport);
    if (showReport) setReportModalOpen(true);
  }
  const desktopViewport = useSyncExternalStore(subscribeToDesktopViewport, isDesktopViewport, getServerViewport);
  const [sidebarOverride, setSidebarOverride] = useState<boolean | null>(null);
  const sidebarOpen = sidebarOverride ?? desktopViewport;

  const [reportForm, setReportForm] = useState<ReportFormData>({
    latitude: "",
    longitude: "",
    description: "",
    reporterName: "",
    reporterEmail: "",
    reporterPhone: "",
    photo: null,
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
  const fileInputRef = useRef<HTMLInputElement>(null);

  const invalidDateRange = Boolean(startDate && endDate && startDate > endDate);
  const { reports: fetchedReports, loading, error, totalPages, page, setPage } =
    useFireReports({
      limit: 20,
      severity: severityFilter || undefined,
      startDate: startDate || undefined,
      endDate: endDate || undefined,
      pollInterval: 30000,
      enabled: !invalidDateRange,
    });
  const reports = invalidDateRange ? [] : fetchedReports;

  const handleReportClick = useCallback((report: FireReport) => {
    setSelectedReport(report);
    setDetailModalOpen(true);
  }, []);

  const handleSubmitReport = async () => {
    if (submitting || !location || !locationConfirmed) return;
    setSubmitError(null);
    setNeedsReauth(false);
    if (!reportForm.photo) {
      toast.error("Selecciona unha foto para o reporte");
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
        reporterName: reportForm.reporterName || undefined,
        reporterEmail: reportForm.reporterEmail || undefined,
        reporterPhone: reportForm.reporterPhone || undefined,
      });
      toast.success("Aviso recibido pola plataforma. Non se enviou a emerxencias.");
      setReportModalOpen(false);
      setLocationConfirmed(false);
      setReportForm({
        latitude: "",
        longitude: "",
        description: "",
        reporterName: "",
        reporterEmail: "",
        reporterPhone: "",
        photo: null,
      });
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        setNeedsReauth(true);
        setSubmitError("A sesión caducou. O aviso consérvase nesta pestana. Inicia sesión e despois comproba o envío.");
      } else if (err instanceof ApiError && err.status === 422) {
        setSubmitError("A foto non cumpre os requisitos de calidade. Selecciona outra imaxe.");
      } else if (err instanceof ApiError && err.status === 413) {
        setSubmitError("A foto supera o tamaño permitido. Selecciona outra imaxe.");
      } else if (err instanceof ApiError && err.status === 429) {
        setSubmitError("Límite de avisos alcanzado. Os datos consérvanse.");
      } else if (err instanceof ApiError && err.status === 400) {
        setSubmitError("Revisa os datos do aviso. Os datos consérvanse.");
      } else {
        setSubmitError("Non se puido confirmar o envío do aviso. Os datos consérvanse; comproba a conexión antes de repetir.");
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="flex h-screen flex-col overflow-hidden bg-gray-950">
      <nav className="relative z-50 flex-shrink-0 border-b border-gray-800 bg-gray-950/90 px-4 py-2.5 backdrop-blur-md">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex min-w-0 items-center gap-2 sm:gap-4">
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
            <h1 className="text-sm font-bold text-white sm:text-lg">Mapa de avisos</h1>
          </div>

          <div className="flex items-center gap-1 sm:gap-3">
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setReportModalOpen(true)}
              leftIcon={
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  className="h-4 w-4"
                  viewBox="0 0 24 24"
                  fill="currentColor"
                >
                  <path d="M17.66 11.2C17.43 10.9 17.15 10.64 16.89 10.38C16.22 9.78 15.46 9.35 14.82 8.72C13.33 7.26 13 4.85 13.95 3C13 3.23 12.17 3.75 11.46 4.32C8.87 6.4 7.85 10.07 9.07 13.22C9.11 13.32 9.15 13.42 9.15 13.55C9.15 13.77 9 13.97 8.8 14.05C8.57 14.15 8.33 14.09 8.14 13.93C8.08 13.88 8.04 13.83 8 13.76C6.87 12.33 6.69 10.28 7.45 8.64C5.78 10 4.87 12.3 5 14.47C5.06 14.97 5.12 15.47 5.29 15.97C5.43 16.57 5.7 17.17 6 17.7C7.08 19.43 8.95 20.55 10.89 20.5C12.5 20.45 14.05 19.4 14.78 17.95C15.24 17.05 15.38 16.04 15.5 15.05C15.62 14.06 15.72 13.06 16.08 12.13C16.5 11.04 17.24 10.41 17.66 11.2Z" />
                </svg>
              }
            >
              Reportar incendio
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setSidebarOverride(!sidebarOpen)}
              aria-label={sidebarOpen ? "Ocultar lista de avisos" : "Amosar lista de avisos"}
              aria-expanded={sidebarOpen}
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-5 w-5"
                viewBox="0 0 20 20"
                fill="currentColor"
              >
                {sidebarOpen ? (
                  <path
                    fillRule="evenodd"
                    d="M4.293 15.707a1 1 0 010-1.414l5-5a1 1 0 011.414 0l5 5a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414 0z"
                    clipRule="evenodd"
                  />
                ) : (
                  <path
                    fillRule="evenodd"
                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                    clipRule="evenodd"
                  />
                )}
              </svg>
            </Button>
          </div>
        </div>
      </nav>

      <SafetyNotice />

      <div className="flex min-h-0 flex-1 overflow-hidden">
        {sidebarOpen && (
          <aside className="w-full sm:w-80 flex-shrink-0 overflow-y-auto border-r border-gray-800 bg-gray-950">
            <div className="space-y-4 p-4">
              <div>
                <h3 className="mb-3 text-sm font-semibold text-gray-200">
                  Filtros
                </h3>
                <div className="space-y-2">
                  <select
                    aria-label="Severidade do aviso"
                    value={severityFilter}
                    onChange={(e) => {
                      setSeverityFilter(isSeverityLevel(e.target.value) ? e.target.value : "");
                      setPage(1);
                    }}
                    className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                  >
                    <option value="">Todas as severidades</option>
                    {severityLevels.map((level) => <option key={level} value={level}>{severityLabel(level)}</option>)}
                  </select>

                  <div>
                    <label htmlFor="report-start-date" className="mb-1 block text-xs text-gray-500">
                      Data inicio
                    </label>
                    <input
                      id="report-start-date"
                      type="date"
                      value={startDate}
                      onChange={(e) => { setStartDate(e.target.value); setPage(1); }}
                      className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                    />
                  </div>

                  <div>
                    <label htmlFor="report-end-date" className="mb-1 block text-xs text-gray-500">
                      Data fin
                    </label>
                    <input
                      id="report-end-date"
                      type="date"
                      value={endDate}
                      aria-invalid={invalidDateRange}
                      aria-describedby={invalidDateRange ? "report-date-error" : undefined}
                      onChange={(e) => { setEndDate(e.target.value); setPage(1); }}
                      className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                    />
                  </div>
                  {invalidDateRange && (
                    <p id="report-date-error" role="alert" className="text-sm text-red-400">
                      A data de fin non pode ser anterior á de inicio.
                    </p>
                  )}
                </div>
              </div>

              <div>
                <h3 className="mb-3 text-sm font-semibold text-gray-200">
                  Reportes ({reports.length})
                </h3>
                {invalidDateRange ? (
                  <p className="py-4 text-sm text-gray-400">Corrixe as datas para ver os avisos.</p>
                ) : loading && reports.length === 0 ? (
                  <SkeletonList count={5} />
                ) : error ? (
                  <div className="rounded-lg border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-400">
                    {error}
                  </div>
                ) : reports.length === 0 ? (
                  <div className="py-8 text-center text-sm text-gray-500">
                    Non se atoparon reportes
                  </div>
                ) : (
                  <>
                    <div className="space-y-2">
                      {reports.map((report) => (
                        <button
                          key={report.id}
                          onClick={() => handleReportClick(report)}
                          className={`w-full rounded-lg border border-gray-800 p-3 text-left transition-colors hover:border-gray-600 ${
                            selectedReport?.id === report.id
                              ? "border-forest-600 bg-forest-500/10"
                              : ""
                          }`}
                        >
                          <div className="mb-1 flex items-center justify-between">
                            <SeverityBadge
                              severity={report.severity}
                              size="sm"
                            />
                            <span className="text-xs text-gray-500">
                              {new Date(report.createdAt).toLocaleDateString(
                                "gl-ES",
                                { day: "numeric", month: "short" }
                              )}
                            </span>
                          </div>
                          <div className="text-xs text-gray-400">
                            {[report.municipality, report.province].filter(Boolean).join(", ") || "Municipio non dispoñible"}
                          </div>
                          <p className="mt-1 line-clamp-2 break-words text-xs text-gray-400">
                            {report.description || "Sen descrición pública revisada."}
                          </p>
                        </button>
                      ))}
                    </div>

                    {totalPages > 1 && (
                      <div className="mt-4 flex items-center justify-center gap-2">
                        <Button
                          variant="ghost"
                          size="sm"
                          disabled={page <= 1}
                          onClick={() => setPage(page - 1)}
                        >
                          Anterior
                        </Button>
                        <span className="text-xs text-gray-500">
                          {page} / {totalPages}
                        </span>
                        <Button
                          variant="ghost"
                          size="sm"
                          disabled={page >= totalPages}
                          onClick={() => setPage(page + 1)}
                        >
                          Seguinte
                        </Button>
                      </div>
                    )}
                  </>
                )}
              </div>
            </div>
          </aside>
        )}

        <div className={`relative min-w-0 flex-1 ${sidebarOpen ? "hidden sm:block" : ""}`}>
          <FireMap
            reports={reports}
            externalDataUnavailable={!invalidDateRange && !!error}
            onReportClick={handleReportClick}
            showFilters={false}
            centerOnGalicia={true}
          />
        </div>
      </div>

      <Modal
        isOpen={detailModalOpen}
        onClose={() => setDetailModalOpen(false)}
        title="Detalles do aviso"
        size="lg"
      >
        {selectedReport && (
          <div className="space-y-4">
            <SafetyNotice context="detail" />
            {selectedReport.photoUrl && (
              <img
                src={selectedReport.photoUrl}
                alt="Foto do incendio"
                className="max-h-64 w-full rounded-lg object-cover"
              />
            )}
            <div className="flex items-center gap-3">
              <SeverityBadge severity={selectedReport.severity} />
              <span className="rounded-full bg-gray-800 px-2.5 py-0.5 text-xs text-gray-400">
                {reportStatusLabel(selectedReport.status)}
              </span>
            </div>
            <div className="grid grid-cols-2 gap-3 text-sm">
              <div>
                <span className="text-gray-500">Concello:</span>
                <span className="ml-2 text-gray-200">
                  {selectedReport.municipality}
                </span>
              </div>
              <div>
                <span className="text-gray-500">Provincia:</span>
                <span className="ml-2 text-gray-200">
                  {selectedReport.province}
                </span>
              </div>
              <div className="col-span-2">
                <span className="text-gray-400">Localización:</span>
                <span className="ml-2 text-gray-200">Aproximada (arredor de 1 km)</span>
              </div>
              <div className="col-span-2">
                <span className="text-gray-500">Data:</span>
                <span className="ml-2 text-gray-200">
                  {new Date(selectedReport.createdAt).toLocaleDateString(
                    "gl-ES",
                    {
                      day: "numeric",
                      month: "long",
                      year: "numeric",
                      hour: "2-digit",
                      minute: "2-digit",
                    }
                  )}
                </span>
              </div>
            </div>
            <div>
              <span className="text-sm text-gray-400">Descrición pública revisada:</span>
              <p className="mt-1 break-words text-sm text-gray-300">
                {selectedReport.description || "Sen descrición pública revisada."}
              </p>
            </div>
          </div>
        )}
      </Modal>

      <Modal
        isOpen={reportModalOpen}
        onClose={() => { if (!submitting) setReportModalOpen(false); }}
        title="Reportar incendio forestal"
        size="lg"
        footer={
          <div className="flex gap-2">
            <Button
              variant="ghost"
              onClick={() => setReportModalOpen(false)}
              disabled={submitting}
            >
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
            <legend className="mb-1 font-medium text-gray-200">Localización do aviso</legend>
            <p id="location-help" className="text-sm text-gray-400">
              Selecciona no mapa ou escribe as coordenadas do foco. Non se usa a túa localización automática.
            </p>
            <ReportLocationPicker location={location} onSelect={selectLocation} />
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <label htmlFor="report-latitude" className="mb-1 block text-sm text-gray-400">Latitude</label>
                <input id="report-latitude" type="number" step="any" min={41} max={44} required
                  value={reportForm.latitude} onChange={(e) => selectLocation(e.target.value, reportForm.longitude)}
                  aria-describedby="location-help"
                  className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                  placeholder="41 a 44" />
              </div>
              <div>
                <label htmlFor="report-longitude" className="mb-1 block text-sm text-gray-400">Lonxitude</label>
                <input id="report-longitude" type="number" step="any" min={-9.5} max={-6.5} required
                  value={reportForm.longitude} onChange={(e) => selectLocation(reportForm.latitude, e.target.value)}
                  aria-describedby="location-help"
                  className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
                  placeholder="-9.5 a -6.5" />
              </div>
            </div>
            {!location && (reportForm.latitude || reportForm.longitude) && (
              <p role="status" className="text-sm text-amber-200">Indica coordenadas válidas: latitude 41–44 e lonxitude -9,5 a -6,5.</p>
            )}
            <label className="flex items-start gap-2 text-sm text-gray-200">
              <input type="checkbox" className="mt-1 h-4 w-4 shrink-0" checked={locationConfirmed} disabled={!location}
                onChange={(e) => setLocationConfirmed(e.target.checked)} />
              Confirmo que esta é a localización do foco.
            </label>
          </fieldset>

          {submitError && <div role="alert" className="rounded-lg border border-red-500/30 p-3 text-sm text-red-300"><p>{submitError}</p>{needsReauth && <Link href="/auth/login" target="_blank" rel="noopener noreferrer" className="mt-2 inline-block font-medium underline">Iniciar sesión noutra pestana</Link>}</div>}

          <div>
            <label htmlFor="report-photo" className="mb-1 block text-sm text-gray-400">
              Foto do incendio <span className="text-danger-500">*</span>
            </label>
            <input
              ref={fileInputRef}
              id="report-photo"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={(e) => {
                const file = e.target.files?.[0] || null;
                setReportForm((prev) => ({ ...prev, photo: file }));
              }}
              className="block w-full text-sm text-gray-400 file:mr-4 file:rounded-lg file:border-0 file:bg-gray-800 file:px-4 file:py-2 file:text-sm file:text-gray-200 hover:file:bg-gray-700"
            />
            <p className="mt-1 text-xs text-gray-500">
              Formatos aceptados: JPEG, PNG, WebP. Máx 10MB.
            </p>
          </div>

          <div>
            <label htmlFor="report-description" className="mb-1 block text-sm text-gray-400">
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

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="mb-1 block text-sm text-gray-400">
                Nome (opcional)
              </label>
              <input
                type="text"
                value={reportForm.reporterName}
                onChange={(e) =>
                  setReportForm((prev) => ({
                    ...prev,
                    reporterName: e.target.value,
                  }))
                }
                className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
              />
            </div>
            <div>
              <label className="mb-1 block text-sm text-gray-400">
                Teléfono (opcional)
              </label>
              <input
                type="tel"
                value={reportForm.reporterPhone}
                onChange={(e) =>
                  setReportForm((prev) => ({
                    ...prev,
                    reporterPhone: e.target.value,
                  }))
                }
                className="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-gray-200 focus-ring"
              />
            </div>
          </div>
        </div>
      </Modal>
    </div>
  );
}

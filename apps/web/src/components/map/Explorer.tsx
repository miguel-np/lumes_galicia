"use client";
import { useCallback, useState, useEffect, useMemo, useSyncExternalStore } from "react";
import { useSearchParams } from "next/navigation";
import dynamic from "next/dynamic";
import {
  ChevronRight,
  CalendarDays,
  ChevronDown,
  Flame,
  MapPin,
  Satellite,
  History,
  List,
  ArrowUpDown,
  RefreshCw,
  Map as MapIcon,
  Info,
} from "lucide-react";
import { severityLevels } from "@lume-galicia/shared-types";
import { severityLabel, isSeverityLevel } from "@/lib/domain-presentation";
import { api } from "@/lib/api";
import {
  archive,
  distanceKm,
  areaColor,
  regions,
  formatDate,
  hectares,
  reportItem,
  municipalities,
  type LocationItem,
} from "@/lib/fire-data";
import { useFireReports } from "@/hooks/useFireReports";
import { XuntaNotices } from "./XuntaNotices";
import { usePublicData } from "@/hooks/usePublicData";
import { MapHeader, SafetyBar, type Mode } from "./MapHeader";
import ReportForm from "./ReportForm";
import { Detail, type Tab, archiveSource } from "./Detail";
import PublishedReportStats from "../stats/PublishedReportStats";

const FireMap = dynamic(() => import("./FireMap"), {
  ssr: false,
  loading: () => <p className="p-6">Cargando mapa…</p>,
});
const field =
  "w-full min-w-0 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm text-slate-700";
const title = "text-[22px] font-bold leading-tight tracking-tight";
function Row({
  item,
  select,
}: {
  item: LocationItem;
  select: (i: LocationItem) => void;
}) {
  const historic = item.kind === "history";
  const sat = item.kind === "satellite";
  const Icon = sat ? Satellite : Flame;
  const color = historic
    ? areaColor(item.area)
    : sat
      ? "#7546a2"
      : item.kind === "bulletin"
        ? "#ad1535"
        : "#cf421f";
  return (
    <button
      onClick={() => select(item)}
      className="group flex w-full items-center gap-3 border-b border-slate-100 px-5 py-4 text-left hover:bg-[#f4f8f6]"
    >
      <span
        style={{ color, backgroundColor: color + "17" }}
        className="grid size-10 shrink-0 place-items-center rounded-full"
      >
        <Icon size={21} strokeWidth={2} fill={sat ? "none" : color} />
      </span>
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[15px] font-semibold tracking-[-0.015em]">
          {item.name}
        </span>
        <span className="mt-1 block text-xs text-slate-500">
          {historic
            ? regions[item.region] + " · " + formatDate(item.date)
            : sat
              ? formatDate(item.observed_at)
              : item.kind === "report"
                ? formatDate(item.createdAt)
                : item.kind === "bulletin"
                  ? formatDate(item.latest.time)
                  : regions[item.region]}
        </span>
        {item.kind === "report" && (
          <span className="mt-1 line-clamp-2 break-words text-xs text-slate-600">
            {item.description || "Sen descrición pública revisada."}
          </span>
        )}
      </span>
      <span className="text-[13px] font-semibold tabular-nums">
        {historic
          ? hectares(item.area)
          : sat
            ? item.frp + " MW"
            : item.kind === "report"
              ? severityLabel(item.severity)
              : item.kind === "bulletin"
                ? item.latest.state
                : ""}
      </span>
      <ChevronRight size={16} className="text-slate-400 group-hover:text-emerald-800" />
    </button>
  );
}
function watchMobile(notify: () => void) {
  const media = window.matchMedia("(max-width: 767px)");
  media.addEventListener("change", notify);
  return () => media.removeEventListener("change", notify);
}
function isMobile() {
  return window.matchMedia("(max-width: 767px)").matches;
}
export default function Explorer({ reportsPage = false }: { reportsPage?: boolean }) {
  const showReport = useSearchParams().get("report") === "true";
  const [report, setReport] = useState(showReport);
  const [previousReport, setPreviousReport] = useState(showReport);
  if (previousReport !== showReport) {
    setPreviousReport(showReport);
    if (showReport) setReport(true);
  }
  const [view, setView] = useState<Mode | null>(reportsPage ? "recent" : null);
  const [panel, setPanel] = useState(false);
  const mobile = useSyncExternalStore(watchMobile, isMobile, () => false);
  const sidebar = !mobile || panel;
  const [selection, setItem] = useState<LocationItem | null>(null);
  const [tab, setTab] = useState<Tab>("Ficha");
  const [step, setStep] = useState(0);
  const [hour, setHour] = useState(0);
  const [reset, setReset] = useState(0);
  const [region, setRegion] = useState("");
  const [year, setYear] = useState("2025");
  const [areaSort, setAreaSort] = useState(false);
  const [severity, setSeverity] = useState("");
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const invalid = !!(start && end && start > end);
  const { reports, total, loading, error, page, totalPages, setPage, refetch } =
    useFireReports({
      limit: reportsPage ? 20 : 100,
      status: "validated",
      severity: isSeverityLevel(severity) ? severity : undefined,
      startDate: start || undefined,
      endDate: end || undefined,
      pollInterval: 30000,
      enabled: !invalid,
    });
  const bulletins = usePublicData(api.getBulletins, 30000);
  const official = bulletins?.incidents ?? [];
  const firms = usePublicData(api.getHotspots, 60000);
  const current = useMemo(
    () => (error || invalid ? [] : reports.map(reportItem)),
    [error, invalid, reports]
  );
  const detections = firms?.fires ?? [];
  const item =
    selection?.kind === "bulletin"
      ? (official.find((b) => b.id === selection.id) ?? null)
      : selection?.kind === "satellite"
        ? (detections.find((d) => d.id === selection.id) ?? null)
        : selection?.kind === "report"
          ? (current.find((d) => d.id === selection.id) ?? null)
          : selection;
  const [cutoff, setCutoff] = useState(() => Date.now() - 86400000);
  useEffect(() => {
    const timer = setInterval(() => setCutoff(Date.now() - 86400000), 60000);
    return () => clearInterval(timer);
  }, []);
  const recent = current.filter((r) => Date.parse(r.createdAt) >= cutoff);
  const fallback =
    !reportsPage && !official.length && !recent.length && !detections.length;
  const mode =
    view === "weather" && !item ? "recent" : (view ?? (fallback ? "history" : "recent"));
  const historical = mode === "history";
  const filtered = archive.filter(
    (a) => a.date.startsWith(year) && (!region || a.region === region)
  );
  if (areaSort) filtered.sort((a, b) => b.area - a.area);
  const visibleReports = !view ? recent : current;
  const onMap = historical ? filtered : [...official, ...detections, ...visibleReports];
  const status = invalid
    ? "Corrixe as datas para ver os avisos."
    : loading
      ? "Cargando avisos…"
      : error
        ? "Datos dos avisos non dispoñibles."
        : `Avisos cargados: ${current.length} de ${total} publicados`;
  const latitude = item?.latitude,
    longitude = item?.longitude;
  const getWeather = useCallback(
    (signal: AbortSignal) =>
      latitude !== undefined && longitude !== undefined && tab === "Tempo"
        ? api.getWeather(latitude, longitude, signal)
        : Promise.resolve(null),
    [latitude, longitude, tab]
  );
  const hours = usePublicData(getWeather, 600000);
  const availableProjection = item?.kind === "bulletin" ? item.forecast : null;
  const [expired, setExpired] = useState<string | null>(null);
  const projection =
    availableProjection?.validUntil === expired ? null : availableProjection;
  useEffect(() => {
    if (!projection) return;
    const validUntil = projection.validUntil;
    const timer = setTimeout(
      () => setExpired(validUntil),
      Math.max(0, Date.parse(validUntil) - Date.now())
    );
    return () => clearTimeout(timer);
  }, [projection]);
  const index = projection?.frames[step] ? step : 0;
  const activeTab = tab === "Avance" && !projection ? "Ficha" : tab;
  const getThermal = useCallback(
    (signal: AbortSignal) =>
      latitude !== undefined && longitude !== undefined && tab === "Zona"
        ? api.getThermalHistory(latitude, longitude, signal)
        : Promise.resolve(null),
    [latitude, longitude, tab]
  );
  const thermal = usePublicData(getThermal, 120000);
  function choose(next: LocationItem) {
    setView(
      next.kind === "history" ? "history" : next.kind === "place" ? mode : "recent"
    );
    setItem(next);
    setHour(0);
    setStep(0);
    setTab(mode === "weather" && next.kind !== "history" ? "Tempo" : "Ficha");
    setPanel(true);
  }
  function change(next: Mode) {
    setView(next);
    setPanel(true);
    setHour(0);
    setReset((r) => r + 1);
    if (next === "weather") {
      setItem(item ?? municipalities.find((t) => t.name === "Santiago de Compostela")!);
      setTab("Tempo");
    } else {
      setItem(null);
      setTab("Ficha");
    }
  }
  function back() {
    change(mode === "weather" ? "history" : mode);
  }
  const nearby =
    item?.kind === "place"
      ? [
          ...official,
          ...detections.filter((d) => Date.parse(d.observed_at) >= cutoff),
          ...recent,
        ].filter((d) => distanceKm(item, d) <= 15)
      : [];
  const rows = (items: LocationItem[]) =>
    items.map((a) => <Row key={a.id} item={a} select={choose} />);
  return (
    <div className="flex h-dvh min-h-[430px] flex-col overflow-hidden bg-white text-[#172d2a] selection:bg-emerald-100">
      <MapHeader
        mode={mode}
        change={change}
        report={reportsPage ? () => setReport(true) : undefined}
      />
      <SafetyBar />
      <main className="flex min-h-0 flex-1">
        <section
          aria-label="Mapa de avisos"
          className="relative flex min-h-0 min-w-0 flex-1"
        >
          <aside
            className={`${panel ? "flex" : "hidden"} absolute inset-x-0 bottom-0 z-20 h-[60%] md:h-auto flex-col overflow-hidden rounded-t-2xl bg-white text-sm shadow-map max-md:overflow-y-auto md:static md:flex md:max-h-none md:w-[346px] md:shrink-0 md:rounded-none xl:w-[382px]`}
          >
            <button
              className="flex shrink-0 items-center justify-center gap-2 border-b py-2 text-sm font-medium md:hidden"
              onClick={() => setPanel(false)}
            >
              <MapIcon size={16} />
              Ver mapa
              <ChevronDown size={16} />
            </button>
            {item ? (
              <div className="overflow-y-auto" key={item.id}>
                <Detail
                  item={item}
                  back={back}
                  select={choose}
                  tab={activeTab}
                  change={(t) => {
                    setTab(t);
                    setStep(0);
                  }}
                  step={index}
                  setStep={setStep}
                  projection={projection}
                  thermal={thermal}
                  hours={hours}
                  index={hour}
                  setIndex={setHour}
                  local={
                    item.kind === "place" && (
                      <>
                        <section>
                          <h3 className="font-bold">Nun radio de 15 km</h3>
                          <p className="my-2 text-xs leading-5 text-slate-600">
                            Partes dispoñibles e actividade das últimas 24 h. Cobertura
                            parcial.
                          </p>
                          <div className="space-y-1 text-xs">
                            {!bulletins && <p>Sen partes oficiais actualizados.</p>}
                            {!firms && <p>Sen datos actuais de satélite.</p>}
                            <p>{status}</p>
                            {(page > 1 ||
                              totalPages > 1 ||
                              !!severity ||
                              !!start ||
                              !!end) && (
                              <p>
                                Só se inclúen os avisos da páxina e filtros seleccionados.
                              </p>
                            )}
                          </div>
                          {nearby.length ? (
                            rows(nearby)
                          ) : (
                            <p className="my-2">
                              Sen coincidencias nos datos cargados. Pode haber lume na
                              zona.
                            </p>
                          )}
                          <a
                            className="font-semibold text-emerald-800 underline"
                            href="https://mediorural.xunta.gal/gl/recursos/novas"
                            target="_blank"
                            rel="noreferrer"
                          >
                            Partes da Xunta
                          </a>
                        </section>
                      </>
                    )
                  }
                />
              </div>
            ) : historical ? (
              <>
                <div className="px-5 pb-3 pt-5">
                  <h1 className={title}>Histórico de incendios</h1>
                  <p className="mt-1.5 flex items-center gap-1.5 text-[13px] text-slate-600">
                    Perímetros de satélite · EFFIS
                  </p>
                  <div className="mt-4 flex gap-2">
                    <label className="relative flex w-[37%] items-center">
                      <CalendarDays
                        className="pointer-events-none absolute left-3 text-slate-500"
                        size={16}
                      />
                      <select
                        className={field + " h-10 appearance-none !pl-9 font-medium"}
                        value={year}
                        aria-label="Ano"
                        onChange={(e) => {
                          setYear(e.target.value);
                          setReset((r) => r + 1);
                        }}
                      >
                        {Array.from({ length: 10 }, (_, i) => (
                          <option key={i}>{2025 - i}</option>
                        ))}
                      </select>
                      <ChevronDown
                        size={15}
                        className="pointer-events-none absolute right-2"
                      />
                    </label>
                    <label className="relative flex flex-1 items-center">
                      <MapPin
                        className="pointer-events-none absolute left-3 text-slate-500"
                        size={16}
                      />
                      <select
                        className={field + " h-10 appearance-none !pl-9 font-medium"}
                        value={region}
                        aria-label="Provincia"
                        onChange={(e) => {
                          setRegion(e.target.value);
                          setReset((r) => r + 1);
                        }}
                      >
                        <option value="">Toda Galicia</option>
                        {Object.entries(regions)
                          .filter(([id]) => id !== "12")
                          .map(([id, name]) => (
                            <option key={id} value={id}>
                              {name}
                            </option>
                          ))}
                      </select>
                      <ChevronDown
                        size={15}
                        className="pointer-events-none absolute right-3"
                      />
                    </label>
                  </div>
                </div>
                <div className="flex items-center justify-between border-b px-5 pb-3 pt-1 text-[13px]">
                  <strong>{filtered.length} rexistros</strong>
                  <button
                    className="flex items-center gap-1.5 text-slate-600 hover:text-emerald-800"
                    onClick={() => setAreaSort(!areaSort)}
                  >
                    <ArrowUpDown size={15} />
                    {areaSort ? "Maior superficie" : "Máis recentes"}
                  </button>
                </div>
                <div
                  className="min-h-0 flex-1 overflow-y-auto max-md:min-h-[140px]"
                  key={year + region + areaSort}
                >
                  {filtered.length ? (
                    rows(filtered)
                  ) : (
                    <p className="p-5">Sen rexistros para esta selección.</p>
                  )}
                  <p className="p-5 text-xs leading-5">
                    Selección de áreas de 20 ha ou máis. <br />
                    {archiveSource}
                  </p>
                </div>
                <div className="flex items-start gap-2 border-t bg-[#f7faf9] p-4 text-xs leading-5 text-slate-600">
                  <Info size={16} className="mt-0.5 shrink-0" />
                  <div>
                    <p>Arquivo histórico. Non indica lumes activos.</p>
                    {!view && sidebar && <p role="status">{status}</p>}
                    <button
                      className="font-semibold text-emerald-800 hover:underline"
                      onClick={() => change("recent")}
                    >
                      Consultar avisos e deteccións
                    </button>
                  </div>
                </div>
              </>
            ) : (
              <div className="flex-1 overflow-y-auto pb-5">
                <div className="space-y-3 p-5">
                  <h1 className={title}>Avisos e deteccións</h1>
                  <p className="text-xs leading-5 text-slate-600">
                    Cobertura parcial. Os avisos cidadáns e as deteccións de calor non
                    confirman incendios activos.{" "}
                    <a
                      className="font-semibold text-emerald-800 underline"
                      href="https://mediorural.xunta.gal/gl/recursos/novas"
                      target="_blank"
                      rel="noreferrer"
                    >
                      Partes da Xunta
                    </a>
                  </p>
                  <button
                    onClick={() => change("history")}
                    className="flex w-full items-center gap-2 rounded-lg bg-emerald-50 px-3 py-3 font-semibold text-emerald-800"
                  >
                    <History size={17} />
                    Histórico de incendios
                    <ChevronRight size={16} className="ml-auto" />
                  </button>
                  <h2 className="pt-2 font-semibold">Partes oficiais</h2>
                  <p className="text-xs text-slate-600">
                    {bulletins === undefined
                      ? "Consultando…"
                      : bulletins
                        ? official.length + " partes · " + formatDate(bulletins.asOf)
                        : "Sen conexión a partes actuais."}
                  </p>
                  {rows(official)}
                  <XuntaNotices />
                  <h2 className="pt-2 font-semibold">Satélite · NASA FIRMS</h2>
                  <p className="text-xs text-slate-600">
                    {firms === undefined
                      ? "Consultando…"
                      : firms
                        ? firms.count + " deteccións · " + formatDate(firms.fetched_at)
                        : "Deteccións non dispoñibles."}
                  </p>
                </div>
                {rows(detections)}
                <div className="space-y-3 px-5 pb-2">
                  <div className="flex items-center justify-between">
                    <h2 className="font-semibold">Avisos cidadáns{!view && " · 24 h"}</h2>
                    {!view && (
                      <button
                        className="text-xs font-semibold text-emerald-800 underline"
                        onClick={() => setView("recent")}
                      >
                        Ver todos
                      </button>
                    )}
                  </div>
                  <select
                    aria-label="Severidade do aviso"
                    className={field}
                    value={severity}
                    onChange={(e) => {
                      setView("recent");
                      setPage(1);
                      setSeverity(e.target.value);
                    }}
                  >
                    <option value="">Todas as severidades</option>
                    {severityLevels.map((l) => (
                      <option value={l} key={l}>
                        {severityLabel(l)}
                      </option>
                    ))}
                  </select>
                  <div className="flex gap-2 text-xs">
                    <label className="min-w-0 flex-1">
                      Data inicio
                      <input
                        className={field}
                        type="date"
                        value={start}
                        onChange={(e) => {
                          setView("recent");
                          setPage(1);
                          setStart(e.target.value);
                        }}
                      />
                    </label>
                    <label className="min-w-0 flex-1">
                      Data fin
                      <input
                        className={field}
                        type="date"
                        value={end}
                        onChange={(e) => {
                          setView("recent");
                          setPage(1);
                          setEnd(e.target.value);
                        }}
                      />
                    </label>
                  </div>
                  {invalid && (
                    <p role="alert" className="text-red-700">
                      A data de fin non pode ser anterior á de inicio.
                    </p>
                  )}
                  <div className="flex items-center justify-between gap-1 text-xs text-slate-600">
                    {sidebar && <p role="status">{status}</p>}
                    <button
                      disabled={invalid || loading}
                      aria-label="Actualizar avisos"
                      onClick={() => void refetch()}
                      className="p-2"
                    >
                      <RefreshCw size={15} />
                    </button>
                  </div>
                </div>
                {rows(visibleReports)}
                {totalPages > 1 && !invalid && !error && (
                  <div className="flex justify-around py-3">
                    <button
                      disabled={page <= 1}
                      onClick={() => {
                        setView("recent");
                        setPage(page - 1);
                      }}
                    >
                      Anterior
                    </button>
                    {page}/{totalPages}
                    <button
                      disabled={page >= totalPages}
                      onClick={() => {
                        setView("recent");
                        setPage(page + 1);
                      }}
                    >
                      Seguinte
                    </button>
                  </div>
                )}
              </div>
            )}
            <div
              className={
                !item && (mode === "recent" || (!view && !error && !loading))
                  ? "max-md:hidden shrink-0"
                  : "hidden"
              }
            >
              <PublishedReportStats />
            </div>
          </aside>
          <div
            className={
              "relative isolate min-w-0 flex-1 overflow-hidden bg-[#abd6ec] " +
              (panel && item ? "max-md:h-[40%]" : "")
            }
          >
            {!sidebar && !item && (!view || !historical) && (
              <p
                role="status"
                className="absolute bottom-[5.25rem] left-3 z-10 max-w-[70%] rounded-lg bg-white px-2 py-1 text-[11px] leading-4 text-slate-600 shadow-map md:hidden"
              >
                {status}
              </p>
            )}
            <FireMap
              items={onMap}
              selected={item}
              nearby={activeTab === "Zona" ? [] : nearby}
              archived={
                activeTab === "Zona"
                  ? thermal?.observations.filter(
                      (observation) => observation.id !== item?.id
                    )
                  : undefined
              }
              frame={activeTab === "Avance" ? projection?.frames[index] : undefined}
              select={choose}
              reset={reset}
              compact={mobile && panel && !!item}
              history={historical}
              weather={tab === "Tempo" ? hours?.[hour] : undefined}
            />
            {!panel && (
              <button
                aria-label="Amosar lista de avisos"
                onClick={() => setPanel(true)}
                className="absolute bottom-8 left-3 z-10 flex max-w-[74%] items-center gap-2 rounded-lg bg-white px-3 py-3 text-sm font-semibold shadow-map md:hidden"
              >
                <List size={17} />
                {item
                  ? "Ver ficha"
                  : historical
                    ? "Histórico · " + year
                    : "Avisos e deteccións"}
              </button>
            )}
          </div>
        </section>
      </main>
      {reportsPage && <ReportForm open={report} onClose={() => setReport(false)} />}
    </div>
  );
}

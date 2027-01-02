"use client";
import { useCallback, useEffect, useState } from "react";
import {
  ArrowLeft,
  ArrowUpRight,
  MapPin,
  PersonStanding,
  Wind,
  Pause,
  Play,
  Thermometer,
  Droplets,
  CloudOff,
  ChevronRight,
} from "lucide-react";
import type { Projection } from "@/lib/bulletins";
import { Progression } from "./Progression";
import {
  archive,
  distanceKm,
  formatDate,
  regions,
  hectares,
  type LocationItem,
} from "@/lib/fire-data";
import { windLabel, windTo, type Weather } from "@/lib/forecast";
import { api } from "@/lib/api";
import { severityLabel } from "@/lib/domain-presentation";
import { usePublicData } from "@/hooks/usePublicData";
import SafetyNotice from "../safety/SafetyNotice";

export type Tab = "Ficha" | "Zona" | "Tempo" | "Avance";
const link =
  "inline-flex items-center gap-1 font-semibold text-emerald-800 hover:underline";
export const archiveSource = (
  <a
    className={link}
    href="https://github.com/frasanz/incendios-espana/tree/bf55fe91143687274aa64fa78a00b21bb83c2735"
    target="_blank"
    rel="noreferrer"
  >
    EFFIS / Copernicus · F. Sanz
    <ArrowUpRight size={14} />
  </a>
);

function Series({ region }: { region: string }) {
  const get = useCallback(
    (signal: AbortSignal) => api.getSeries(region, signal),
    [region]
  );
  const data = usePublicData(get);
  return (
    <section className="space-y-2 border-t pt-4 text-xs leading-5">
      <h3 className="text-sm font-bold">
        IGE · {region === "12" ? "Galicia" : "Provincia de " + regions[region]}
      </h3>
      <p>Número de incendios forestais · 2001–2025</p>
      {data === undefined ? (
        "Cargando serie…"
      ) : !data ? (
        <p>
          Serie non dispoñible.{" "}
          <a
            className={link}
            href="https://www.ige.gal/igebdt/taboa.jsp?COD=3726&idioma=gl"
            target="_blank"
            rel="noreferrer"
          >
            Consultar o IGE
            <ArrowUpRight size={13} />
          </a>
        </p>
      ) : (
        <>
          <p>{data.attribution}</p>
          <p>
            Cambio de táboa en 2007. A data de consulta non indica unha revisión
            definitiva.
          </p>
          {data.years
            .slice()
            .reverse()
            .map((y) => {
              const row = y.data?.datos.find(
                (r) => r[0] === "Número de incendios forestais"
              );
              return (
                <details key={y.year} className="border-t py-1">
                  <summary className="cursor-pointer">
                    {y.year} ·{" "}
                    {y.status === "available" && row
                      ? row[row.length - 1]
                      : y.status === "revision_conflict"
                        ? "Versións en conflito"
                        : "Sen dato"}
                  </summary>
                  <a
                    className={link}
                    href={y.source_url}
                    target="_blank"
                    rel="noreferrer"
                  >
                    Táboa {y.table} <ArrowUpRight size={12} />
                  </a>
                  {y.retrieved_at && " · Consulta " + formatDate(y.retrieved_at)}
                  {y.status === "available" &&
                    y.data?.datos.map((r) => (
                      <p key={r[0]}>
                        {r[0]} · {r[r.length - 1]}
                      </p>
                    ))}
                </details>
              );
            })}
        </>
      )}
    </section>
  );
}

type Thermal = Awaited<ReturnType<typeof api.getThermalHistory>> | null | undefined;

function NearbyObservations({ item, data }: { item: LocationItem; data: Thermal }) {
  return (
    <section className="space-y-2 border-t pt-4 text-xs leading-5">
      <h3 className="text-sm font-bold">Observacións térmicas próximas</h3>
      <p>NASA FIRMS · Arquivo das últimas 72 h · 15 km arredor do punto redondeado.</p>
      {data === undefined ? (
        <p role="status">Consultando o arquivo…</p>
      ) : !data ? (
        <p>Arquivo non dispoñible.</p>
      ) : (
        <>
          <p>
            Período ata {formatDate(data.window_end)}. Cada punto indica unha detección,
            con cobertura dependente do paso do satélite.
          </p>
          {data.truncated && <p>Amósanse as 100 deteccións máis recentes.</p>}
          {data.observations.length === 0 ? (
            <p>Sen deteccións arquivadas nesta consulta.</p>
          ) : (
            <ol className="max-h-52 overflow-auto divide-y">
              {data.observations.map((d) => (
                <li key={d.id} className="flex justify-between gap-2 py-1.5">
                  <time dateTime={d.observed_at}>{formatDate(d.observed_at)}</time>
                  <span>
                    {distanceKm(item, d).toFixed(1)} km · {d.frp} MW
                  </span>
                </li>
              ))}
            </ol>
          )}
        </>
      )}
    </section>
  );
}

function Zone({
  thermal,
  item,
  select,
}: {
  thermal: Thermal;
  item: LocationItem;
  select: (i: LocationItem) => void;
}) {
  const town =
    item.kind === "history" ? item.town : item.kind === "place" ? item.id : undefined;
  const nearby =
    item.id === "local" ||
    item.kind === "satellite" ||
    item.kind === "bulletin" ||
    (item.kind === "report" && !item.municipality);
  const related = archive.filter(
    (a) =>
      a.id !== item.id &&
      (nearby
        ? distanceKm(item, a) <= 15
        : town
          ? a.town === town
          : a.name === item.name && a.region === item.region)
  );
  return (
    <>
      <section>
        <h3 className="font-bold">
          {nearby ? "Rexistros a menos de 15 km" : "Outros rexistros no concello"}
        </h3>
        <p className="mb-2 mt-1 text-xs text-slate-600">
          Perímetros de 20 ha ou máis · 2016–2025{" "}
          {nearby && "· Distancia entre puntos de referencia"}
        </p>
        {related.length ? (
          related.map((a) => (
            <button
              key={a.id}
              onClick={() => select(a)}
              className="flex w-full items-center justify-between border-t py-3 hover:text-emerald-800"
            >
              {formatDate(a.date)}
              <span className="ml-auto">{hectares(a.area)}</span>
              <ChevronRight size={16} />
            </button>
          ))
        ) : (
          <p className="text-slate-600">Sen coincidencias no arquivo local.</p>
        )}
        <div className="mt-2 text-xs">{archiveSource}</div>
      </section>
      <NearbyObservations item={item} data={thermal} />
      <Series region={item.region} />
    </>
  );
}

const hour = (w: Weather) =>
  new Date(w.time * 1000).toLocaleTimeString(["gl-ES", "es-ES"], {
    timeZone: "Europe/Madrid",
    hour: "2-digit",
    minute: "2-digit",
  });
function Forecast({
  hours,
  index,
  setIndex,
}: {
  hours: Weather[] | null | undefined;
  index: number;
  setIndex: (i: number) => void;
}) {
  const [playing, setPlaying] = useState(false);
  const w = hours?.[index];
  useEffect(() => {
    if (!playing || !w) return;
    const timer = setTimeout(() => {
      if (index === 12) setPlaying(false);
      else setIndex(index + 1);
    }, 1300);
    return () => clearTimeout(timer);
  }, [playing, index, setIndex, w]);
  return (
    <>
      {hours === undefined ? (
        <p>Consultando o tempo…</p>
      ) : !w || !hours ? (
        <div className="space-y-2">
          <CloudOff size={25} />
          <p>Previsión non dispoñible. Reintento automático en 10 minutos.</p>
          <a
            className={link}
            href="https://www.meteogalicia.gal/"
            target="_blank"
            rel="noreferrer"
          >
            Consultar MeteoGalicia <ArrowUpRight size={15} />
          </a>
        </div>
      ) : (
        <section className="space-y-4">
          <h3 className="font-semibold">
            {index === 0 ? "Agora" : "Previsión"} ·{" "}
            {formatDate(new Date(w.time * 1000).toISOString())}
          </h3>
          <div className="flex items-center justify-between text-lg font-semibold">
            <span className="flex items-center gap-2">
              <Thermometer size={19} />
              {w.temperature_2m} °C
            </span>
            <span className="flex items-center gap-2">
              <Droplets size={18} />
              {w.relative_humidity_2m} %
            </span>
          </div>
          <p className="flex items-center gap-2 font-semibold text-sky-800">
            <Wind size={19} />
            {windLabel(w)}
          </p>
          <div className="flex items-center gap-3">
            <button
              className="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-800 text-white"
              aria-label={playing ? "Pausar vento" : "Animar vento"}
              onClick={() => {
                if (index === 12) setIndex(0);
                setPlaying(!playing);
              }}
            >
              {playing ? <Pause size={17} /> : <Play size={17} />}
            </button>
            <div className="flex-1">
              <input
                aria-label="Hora da previsión"
                className="w-full accent-emerald-800"
                type="range"
                min={0}
                max={12}
                value={index}
                onChange={(e) => {
                  setPlaying(false);
                  setIndex(+e.target.value);
                }}
              />
              <div className="flex justify-between text-xs">
                <span>Agora</span>
                <span>{hour(hours[6])}</span>
                <span>{hour(hours[12])}</span>
              </div>
            </div>
          </div>
          <div className="grid grid-cols-4 gap-1 text-center text-xs">
            {[0, 3, 6, 12].map((i) => (
              <button
                key={i}
                className={
                  "space-y-2 rounded-lg py-2 " +
                  (index === i ? "bg-sky-100" : "bg-slate-50")
                }
                onClick={() => {
                  setIndex(i);
                  setPlaying(false);
                }}
              >
                {hour(hours[i])}
                <div className="font-bold">{hours[i].temperature_2m}°</div>
                <span className="block">{hours[i].relative_humidity_2m} %</span>
                {hours[i].wind_speed_10m > 0 && (
                  <ArrowUpRight
                    style={{ transform: "rotate(" + (windTo(hours[i]) - 45) + "deg)" }}
                    className="mx-auto"
                    size={14}
                  />
                )}
              </button>
            ))}
          </div>
        </section>
      )}
      <div className="space-y-2 border-t pt-3 text-xs leading-5 text-slate-600">
        <p>
          As frechas indican o vento a 10 m. A dirección e a velocidade do lume dependen
          tamén do relevo, a vexetación e a humidade. O vento por si só non permite
          calcular a propagación.
        </p>
        <a
          className={link}
          href="https://open-meteo.com/"
          target="_blank"
          rel="noreferrer"
        >
          Modelo de Open-Meteo · hora galega <ArrowUpRight size={13} />
        </a>
      </div>
    </>
  );
}

type DetailProps = {
  projection: Projection | null;
  thermal: Thermal;
  local: React.ReactNode;
  step: number;
  setStep: (i: number) => void;
  item: LocationItem;
  back: () => void;
  select: (i: LocationItem) => void;
  tab: Tab;
  change: (tab: Tab) => void;
  hours: Weather[] | null | undefined;
  index: number;
  setIndex: (i: number) => void;
};
export function Detail({
  projection,
  thermal,
  local,
  step,
  setStep,
  item,
  back,
  select,
  tab,
  change,
  hours,
  index,
  setIndex,
}: DetailProps) {
  const tabs: Tab[] = projection
    ? ["Ficha", "Zona", "Tempo", "Avance"]
    : ["Ficha", "Zona", "Tempo"];
  const coord = item.latitude + "," + item.longitude;
  return (
    <div className="space-y-4 p-5 text-sm">
      <button onClick={back} className={link}>
        <ArrowLeft size={17} />
        Volver á lista
      </button>
      <h2 className="text-[22px] font-bold leading-tight tracking-tight">
        {item.kind === "report" ? "Detalles do aviso" : item.name}
      </h2>
      {item.kind === "report" && <SafetyNotice context="detail" />}
      <p className="text-slate-600">
        {item.kind === "report" ? item.name + " · " : ""}
        {item.kind === "satellite" || item.id === "local"
          ? "Galicia e arredores"
          : regions[item.region]}
        {item.kind === "history" && " · " + formatDate(item.date)}
      </p>
      <div className="flex border-b">
        {tabs.map((t) => (
          <button
            key={t}
            aria-pressed={tab === t}
            className={
              "h-10 flex-1 font-semibold " +
              (tab === t
                ? "border-b-2 border-emerald-800 text-emerald-800"
                : "text-slate-500")
            }
            onClick={() => change(t)}
          >
            {t}
          </button>
        ))}
      </div>
      {tab === "Avance" && projection ? (
        <Progression data={projection} index={step} setIndex={setStep} />
      ) : tab === "Zona" ? (
        <Zone item={item} select={select} thermal={thermal} />
      ) : tab === "Tempo" ? (
        <Forecast hours={hours} index={index} setIndex={setIndex} />
      ) : (
        <>
          {item.kind === "bulletin" && (
            <>
              <h3 className="font-semibold">
                Último estado comunicado · {item.latest.state}
              </h3>
              <p>{item.precision}</p>
              {item.updates
                .slice()
                .reverse()
                .map((u) => (
                  <div key={u.time} className="border-t pt-2">
                    <a className={link} href={u.source} target="_blank" rel="noreferrer">
                      {new URL(u.source).hostname} <ArrowUpRight size={14} />
                    </a>
                    <p className="my-1 text-xs">
                      {formatDate(u.time)} · {u.state}
                    </p>
                    {u.summary}
                  </div>
                ))}
              {!projection && <p>Sen previsión de avance validada.</p>}
            </>
          )}
          {item.kind === "history" && (
            <>
              <div>
                <h3 className="font-semibold">Superficie queimada estimada</h3>
                <p className="mt-1 text-2xl font-bold">{hectares(item.area)}</p>
              </div>
              <p>
                Perímetro histórico de satélite. O punto está dentro da área cartografada
                e non identifica o inicio do lume. Pode abarcar varios concellos.
              </p>
              <p className="text-xs">
                {archiveSource} · {item.id}
              </p>
            </>
          )}
          {item.kind === "satellite" && (
            <>
              <p>
                NASA FIRMS · VIIRS {item.satellite}
                <br />
                {formatDate(item.observed_at)}
              </p>
              <p>
                Confianza {{ l: "baixa", n: "nominal", h: "alta" }[item.confidence]} ·
                Potencia radiativa {item.frp} MW
              </p>
              <p>
                Anomalía térmica por satélite. Non confirma un incendio nin a súa
                extensión. A cobertura inclúe zonas limítrofes con Galicia.
              </p>
            </>
          )}
          {item.kind === "place" && (
            <>
              <p>
                {item.id === "local"
                  ? "Posición aproximada, redondeada a 0,01°."
                  : "Punto de referencia aproximado do concello."}
              </p>
              {local}
            </>
          )}
          {item.kind === "report" && (
            <>
              <p className="font-semibold">Publicado na plataforma</p>
              <p>Severidade estimada · {severityLabel(item.severity)}</p>
              <p className="break-words">
                {item.description || "Sen descrición pública revisada."}
              </p>
              <p>
                Creado · {formatDate(item.createdAt)}
                <br />
                Actualizado · {formatDate(item.updatedAt)}
              </p>
              {item.photoUrl && (
                <img
                  src={item.photoUrl}
                  alt="Foto do aviso"
                  className="max-h-56 rounded-lg"
                />
              )}
              <p>
                Localización do aviso · <span>Aproximada (arredor de 1 km)</span>
              </p>
            </>
          )}
          <div className="border-t pt-3 text-xs text-slate-600">
            <p>{coord.replace(",", ", ")}</p>
            <div className="mt-3 flex flex-wrap gap-4 text-sm">
              <a
                className={link}
                target="_blank"
                rel="noreferrer"
                href={"https://www.google.com/maps/search/?api=1&query=" + coord}
              >
                <MapPin size={16} />
                Google Maps
              </a>
              <a
                className={link}
                target="_blank"
                rel="noreferrer"
                href={
                  "https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=" + coord
                }
              >
                <PersonStanding size={17} />
                Street View
              </a>
            </div>
            <p className="mt-2">
              Vista da vía máis próxima se hai cobertura. As imaxes poden ser antigas.
            </p>
          </div>
          <button
            className="flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-800 p-3 font-semibold text-white"
            onClick={() => change("Tempo")}
          >
            <Wind size={17} />
            Tempo e vento
          </button>
          {item.id === "local" && (
            <p className="text-xs leading-5 text-slate-600">
              Ao consultar o tempo compartes as coordenadas redondeadas con Open-Meteo. Os
              enlaces de Google tamén usan esa posición aproximada.
            </p>
          )}
        </>
      )}
    </div>
  );
}

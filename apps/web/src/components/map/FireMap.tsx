"use client";
import { useEffect, useState, useMemo } from "react";
import {
  Circle,
  MapContainer,
  TileLayer,
  Polygon,
  Marker,
  Tooltip,
  CircleMarker,
  Popup,
  useMapEvents,
} from "react-leaflet";
import L from "leaflet";
import { createPortal } from "react-dom";
import {
  Plus,
  Minus,
  Maximize,
  Map as MapIcon,
  Satellite,
  Mountain,
  Wind,
} from "lucide-react";
import toast from "react-hot-toast";
import "leaflet/dist/leaflet.css";
import { groupPoints, markerIcon } from "./FireMarker";
import { Atlas } from "./Atlas";
import { type LocationItem, areaColor, formatDate } from "@/lib/fire-data";
import { type Weather, windLabel, windTo } from "@/lib/forecast";
import { parseReportLocation } from "@/lib/report-location";
import type { Frame } from "@/lib/bulletins";
import { LocationSearch } from "./LocationSearch";

const layers = {
  standard: {
    title: "Mapa base",
    icon: MapIcon,
    url: "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
    credit:
      '<a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a>',
  },
  satellite: {
    title: "Satélite",
    icon: Satellite,
    url: "https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
    credit: "Tiles © Esri, Maxar, Earthstar Geographics, IGN, GIS Community",
  },
  terrain: {
    title: "Relevo",
    icon: Mountain,
    url: "https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png",
    credit: "© OpenTopoMap (CC BY-SA), OpenStreetMap contributors, SRTM",
  },
};
type Layer = keyof typeof layers;
type Props = {
  nearby: LocationItem[];
  archived?: Extract<LocationItem, { kind: "satellite" }>[];
  frame?: Frame;
  compact: boolean;
  items: LocationItem[];
  selected: LocationItem | null;
  select: (item: LocationItem) => void;
  weather?: Weather;
  reset: number;
  history: boolean;
};
function overview(map: L.Map) {
  map.fitBounds(
    [
      [41.77, -9.38],
      [43.86, -6.67],
    ],
    { paddingTopLeft: [14, 66], paddingBottomRight: [18, 56], animate: false, maxZoom: 9 }
  );
}
function MapBody({
  items,
  nearby,
  archived,
  selected,
  select,
  weather,
  reset,
  history,
  frame,
  compact,
  target,
}: Props & { target: HTMLDivElement }) {
  const [zoom, setZoom] = useState(8);
  const [layer, setLayer] = useState<Layer>("standard");
  const [failed, setFailed] = useState(false);
  const [atlasError, setAtlasError] = useState(false);
  const map = useMapEvents({
    zoomend() {
      setZoom(map.getZoom());
    },
  });
  const local = layer === "standard" && zoom <= 10;
  const source = layers[layer];
  useEffect(() => {
    const observer = new ResizeObserver(() => map.invalidateSize({ animate: false }));
    observer.observe(map.getContainer());
    const scale = L.control
      .scale({ imperial: false, maxWidth: 80, position: "bottomleft" })
      .addTo(map);
    return () => {
      observer.disconnect();
      scale.remove();
    };
  }, [map]);
  useEffect(() => {
    map.invalidateSize({ animate: false });
    if (!selected) overview(map);
    else if (selected.kind === "history") {
      map.fitBounds(L.latLngBounds(selected.perimeter.flat(2) as L.LatLngTuple[]), {
        maxZoom: Math.min(map.getMaxZoom(), 14),
        padding: [30, 38],
        animate: false,
      });
    } else if (selected.kind === "place") {
      map.fitBounds(L.latLng(selected.latitude, selected.longitude).toBounds(30000), {
        padding: [15, 25],
        maxZoom: 10,
        animate: false,
      });
    } else map.setView([selected.latitude, selected.longitude], 10, { animate: false });
  }, [map, selected, reset]);
  function locate() {
    if (!navigator.geolocation) {
      toast.error("Localización non dispoñible");
      return;
    }
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => {
        const p = parseReportLocation(String(coords.latitude), String(coords.longitude));
        if (!p) {
          toast.error("A túa posición está fóra da zona do mapa.");
          return;
        }

        select({
          kind: "place",
          id: "local",
          name: "A miña zona",
          region: "12",
          latitude: +p.latitude.toFixed(2),
          longitude: +p.longitude.toFixed(2),
        });
      },
      () => toast.error("Non se puido acceder á túa posición."),
      { timeout: 10000 }
    );
  }
  useEffect(() => {
    map.setMaxZoom(failed ? 10 : 18);
  }, [failed, map]);
  const showProgression = !!frame;
  const showLocal = local || failed;
  const groups = useMemo(
    () => groupPoints(selected ? [...nearby, selected] : items, zoom),
    [items, nearby, selected, zoom]
  );
  const reserved = useMemo(() => groups.map((g) => g.point), [groups]);
  useEffect(() => {
    if (selected?.kind !== "bulletin" || !selected.forecast || !showProgression) return;
    const bounds = L.latLngBounds([[selected.latitude, selected.longitude]]);
    for (const sample of selected.forecast.frames) {
      bounds.extend([sample.latitude, sample.longitude]);
      for (const [longitude, latitude] of sample.perimeter ?? []) {
        bounds.extend([latitude, longitude]);
      }
    }
    map.fitBounds(bounds, { padding: [48, 50], maxZoom: 10, animate: false });
  }, [showProgression, selected, map]);
  const btn = "grid size-11 place-items-center text-slate-700 hover:bg-slate-100";
  return (
    <>
      {showLocal && !atlasError && (
        <Atlas zoom={zoom} reserved={reserved} failed={() => setAtlasError(true)} />
      )}
      {!local && !failed && (
        <TileLayer
          key={layer}
          url={source.url}
          attribution={source.credit}
          eventHandlers={{
            tileerror: () => {
              setFailed(true);
              if (map.getZoom() > 10) map.setZoom(10, { animate: false });
            },
          }}
        />
      )}
      {!(showLocal && atlasError) && (
        <>
          {selected?.kind === "place" && (
            <Circle
              center={[selected.latitude, selected.longitude]}
              radius={15000}
              interactive={false}
              pathOptions={{
                color: "#157459",
                weight: 2,
                fillOpacity: 0.05,
                dashArray: "6 5",
              }}
            />
          )}
          {selected?.kind === "history" && (
            <Polygon
              positions={selected.perimeter as L.LatLngTuple[][][]}
              pathOptions={{
                color: "#ab4118",
                fillColor: "#fa6a2c",
                weight: 2,
                fillOpacity: 0.32,
              }}
            />
          )}
          {groups.map(({ item, count }) => {
            const title =
              count > 1
                ? count + " rexistros · ampliar"
                : item.name +
                  (item.kind === "history" ? " · " + formatDate(item.date) : "");
            return (
              <Marker
                key={item.id}
                position={[item.latitude, item.longitude]}
                alt={title}
                title={title}
                icon={markerIcon(item, count, selected?.id === item.id)}
                eventHandlers={{
                  click: () => {
                    if (count > 1 && zoom < map.getMaxZoom()) {
                      map.setView(
                        [item.latitude, item.longitude],
                        Math.min(zoom + 2, map.getMaxZoom())
                      );
                      return;
                    }
                    select(item);
                  },
                }}
              >
                <Tooltip direction="top" offset={[0, -16]}>
                  {title}
                </Tooltip>
              </Marker>
            );
          })}
          {archived?.map((observation) => (
            <CircleMarker
              key={observation.id}
              center={[observation.latitude, observation.longitude]}
              radius={6}
              pathOptions={{
                color: "#fff",
                weight: 1.5,
                fillColor: "#7546a2",
                fillOpacity: 0.9,
              }}
            >
              <Popup>
                <strong>Observación arquivada · NASA FIRMS</strong>
                <br />
                {formatDate(observation.observed_at)} · {observation.frp} MW
              </Popup>
            </CircleMarker>
          ))}
          {frame?.perimeter && (
            <Polygon
              positions={frame.perimeter.map(([lon, lat]) => [lat, lon] as L.LatLngTuple)}
              interactive={false}
              pathOptions={{
                color: "#a61d39",
                weight: 2,
                dashArray: "6 5",
                fillOpacity: 0.14,
              }}
            />
          )}
          {frame && (
            <Marker
              position={[frame.latitude, frame.longitude]}
              zIndexOffset={1000}
              interactive={false}
              keyboard={false}
              icon={L.divIcon({
                className: "motion-safe:transition-transform motion-safe:duration-500",
                iconSize: [40, 40],
                html: `<svg viewBox="0 0 40 40" style="transform:rotate(${frame.bearing}deg)"><path d="M20 2L36 36L20 29L4 36Z" fill="#b71935" stroke="white" stroke-width="2"/></svg>`,
              })}
            />
          )}
          {weather && selected && (
            <Marker
              position={[selected.latitude, selected.longitude]}
              interactive={false}
              keyboard={false}
              icon={L.divIcon({
                className: "",
                iconSize: [0, 0],
                html: weather.wind_speed_10m
                  ? `<div style="transform:rotate(${windTo(weather)}deg)"><svg width="44" height="90" style="position:absolute;left:-22px;bottom:22px" viewBox="0 0 44 90"><path d="M22 90V8M7 24L22 7L37 24" fill="none" stroke="white" stroke-width="9"/><path d="M22 90V8" stroke="#1268a7" stroke-width="5" stroke-dasharray="11 6">${window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "" : '<animate attributeName="stroke-dashoffset" from="0" to="-17" dur="0.8s" repeatCount="indefinite"/>'}</path><path d="M7 24L22 7L37 24" fill="none" stroke="#1268a7" stroke-width="5"/></svg></div>`
                  : "",
              })}
            />
          )}
        </>
      )}
      {createPortal(
        <>
          <div className={compact ? "max-md:hidden" : ""}>
            <LocationSearch select={select} locate={locate} />
            <div
              role="group"
              aria-label="Capas do mapa"
              className="absolute right-3 top-[4.5rem] flex gap-1 rounded-xl bg-white p-1 text-[13px] shadow-map sm:right-5 min-[840px]:top-5"
            >
              {(Object.keys(layers) as Layer[]).map((k) => {
                const Icon = layers[k].icon;
                return (
                  <button
                    key={k}
                    type="button"
                    aria-pressed={layer === k}
                    aria-label={layers[k].title}
                    onClick={() => {
                      setLayer(k);
                      setFailed(false);
                    }}
                    className={`flex h-10 items-center justify-center gap-2 rounded-lg px-2.5 font-semibold xl:px-4 ${layer === k ? "bg-[#e2f2eb] text-[#11644c]" : "text-slate-600 hover:bg-slate-50"}`}
                  >
                    <Icon size={18} />
                    <span className="hidden min-[1060px]:inline">
                      {k === "standard" ? "Mapa" : layers[k].title}
                    </span>
                  </button>
                );
              })}
            </div>
          </div>
          {showLocal && atlasError ? (
            <p role="status" className="absolute inset-x-4 top-1/3 bg-white p-2 text-sm">
              Cartografía non dispoñible. Proba outra capa ou consulta a lista de avisos.
            </p>
          ) : (
            failed && (
              <button
                className={
                  "absolute left-3 rounded-lg bg-white p-2 text-xs shadow-map sm:top-20 " +
                  (compact ? "top-2" : "top-32")
                }
                onClick={() => {
                  map.setZoom(Math.min(zoom, 10));
                  setLayer("standard");
                  setFailed(false);
                }}
              >
                Sen detalle externo · Usar mapa local
              </button>
            )
          )}
          <div
            className={
              "absolute bottom-9 right-3 flex flex-col gap-3 sm:right-5 " +
              (compact ? "max-md:hidden" : "")
            }
          >
            <button
              className={btn + " rounded-xl bg-white shadow-map"}
              aria-label="Ver Galicia"
              title="Ver Galicia"
              onClick={() => overview(map)}
            >
              <Maximize size={19} />
            </button>

            <div className="divide-y overflow-hidden rounded-xl bg-white shadow-map">
              <button aria-label="Achegar" className={btn} onClick={() => map.zoomIn()}>
                <Plus size={21} />
              </button>
              <button aria-label="Afastar" className={btn} onClick={() => map.zoomOut()}>
                <Minus size={21} />
              </button>
            </div>
          </div>
          {frame ? (
            <p className="absolute bottom-8 left-3 max-w-[72%] rounded-lg bg-white p-2 text-xs font-bold text-red-800 shadow-map">
              Previsión do lume · {frame.bearing}° · {frame.speedKmh} km/h
            </p>
          ) : weather ? (
            <div
              className={
                "absolute left-3 flex max-w-[74%] items-center gap-2 rounded-xl bg-white px-3 py-2 text-sm font-medium text-sky-800 shadow-map sm:left-5 md:bottom-10 " +
                (compact ? "bottom-6" : "bottom-24")
              }
            >
              <Wind size={19} />
              Vento · {windLabel(weather)}
            </div>
          ) : (
            history &&
            !selected && (
              <div className="absolute bottom-10 left-5 hidden rounded-xl bg-white px-4 py-3 text-xs shadow-map md:block">
                <p className="mb-2 font-semibold">Superficie queimada</p>
                <div className="flex items-center gap-3">
                  {["< 100 ha", "100–999 ha", "≥ 1.000 ha"].map((l, i) => (
                    <span key={l} className="flex items-center gap-1.5">
                      <i
                        className="size-2.5 rounded-full"
                        style={{ backgroundColor: areaColor([0, 100, 1000][i]) }}
                      />
                      {l}
                    </span>
                  ))}
                </div>
                <p className="mt-1.5 text-[11px] text-slate-600">
                  Grupos por número de rexistros
                </p>
              </div>
            )
          )}
        </>,
        target
      )}
    </>
  );
}

export default function FireMap(props: Props) {
  const [target, setTarget] = useState<HTMLDivElement | null>(null);
  return (
    <>
      <div
        className="absolute inset-0 z-10 pointer-events-none [&>*]:pointer-events-auto"
        ref={setTarget}
      />
      {target && (
        <MapContainer
          center={[42.8, -8]}
          zoom={8}
          minZoom={6}
          maxZoom={18}
          zoomSnap={0.25}
          zoomControl={false}
          maxBounds={[
            [40, -12],
            [45, -4],
          ]}
          className="!z-0 h-full w-full !bg-[#abd6ec]"
        >
          <MapBody {...props} target={target} />
        </MapContainer>
      )}
    </>
  );
}

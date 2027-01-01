"use client";

import { useEffect, useState, useCallback } from "react";
import {
  MapContainer,
  TileLayer,
  Marker,
  Popup,
  useMap,
} from "react-leaflet";
import "leaflet/dist/leaflet.css";
import { createFireIcon } from "./FireMarker";
import SeverityBadge from "../ui/SeverityBadge";
import { api } from "@/lib/api";
import type { FireReport } from "@/lib/adapters";
import { severityLevels } from "@lume-galicia/shared-types";
import { severityLabel, severityColors } from "@/lib/domain-presentation";

interface FireMapProps {
  reports?: FireReport[];
  onReportClick?: (report: FireReport) => void;
  externalTotal?: number;
  centerOnGalicia?: boolean;
  externalState?: "loading" | "invalid" | "unavailable" | "available";
}

const GALICIA_CENTER: [number, number] = [42.8, -7.8];
const GALICIA_BOUNDS: [[number, number], [number, number]] = [
  [41.8, -9.3],
  [43.8, -6.7],
];

const TILE_LAYERS = {
  standard: {
    url: "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",
    attribution:
      '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    label: "Estándar",
  },
  satellite: {
    url: "https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
    attribution:
      "Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community",
    label: "Satélite",
  },
  terrain: {
    url: "https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png",
    attribution:
      'Map data: &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, <a href="http://viewfinderpanoramas.org">SRTM</a> | Map style: &copy; <a href="https://opentopomap.org">OpenTopoMap</a>',
    label: "Topográfico",
  },
};

type TileLayerType = keyof typeof TILE_LAYERS;

function FitBounds({ bounds }: { bounds: [[number, number], [number, number]] }) {
  const map = useMap();
  useEffect(() => {
    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 9 });
  }, [map, bounds]);
  return null;
}

function MapLegend() {
  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-xs">
      <span className="font-medium text-gray-200">Severidade estimada</span>
      {severityLevels.map((level) => (
        <div key={level} className="flex items-center gap-1">
          <span
            className="inline-block h-3 w-3 rounded-full border border-white/80"
            style={{ backgroundColor: severityColors[level] }}
          />
          <span className="text-gray-300">{severityLabel(level)}</span>
        </div>
      ))}
    </div>
  );
}

function MapLayerToggle({
  current,
  onChange,
}: {
  current: TileLayerType;
  onChange: (layer: TileLayerType) => void;
}) {
  return (
    <div role="group" aria-label="Capas do mapa" className="flex flex-wrap gap-1">
      {(Object.keys(TILE_LAYERS) as TileLayerType[]).map((key) => (
        <button
          key={key}
          type="button"
          aria-pressed={current === key}
          onClick={() => { if (key !== current) onChange(key); }}
          className={`min-h-11 rounded-md px-2 text-sm transition-colors focus-ring ${
            current === key
              ? "bg-forest-700 font-semibold text-white"
              : "text-gray-300 hover:bg-gray-800"
          }`}
        >
          {TILE_LAYERS[key].label}
        </button>
      ))}
    </div>
  );
}

export default function FireMap({
  reports: externalReports,
  onReportClick,
  centerOnGalicia = true,
  externalState = "available",
  externalTotal,
}: FireMapProps) {
  const [fetchedReports, setReports] = useState<FireReport[]>([]);
  const reports = externalState === "unavailable" || externalState === "invalid" ? [] : externalReports ?? fetchedReports;
  const [total, setTotal] = useState(0);
  const [failedLayer, setFailedLayer] = useState<TileLayerType | null>(null);
  const [loadedLayer, setLoadedLayer] = useState<TileLayerType | null>(null);
  const [tileLayer, setTileLayer] = useState<TileLayerType>("standard");
  const [loadingInternal, setLoading] = useState(true);
  const [dataUnavailable, setDataUnavailable] = useState(false);
  const loading = externalReports ? externalState === "loading" : loadingInternal;

  const fetchData = useCallback(async (signal: AbortSignal) => {
    try {
      if (!externalReports) {
        const data = await api.getFireIncidents({
          limit: 100,
          status: "validated",
        }, signal);
        if (signal.aborted) return;
        setTotal(data.total);
        setReports(data.items);
        setDataUnavailable(false);
      }
    } catch {
      if (signal.aborted) return;
      setReports([]);
      setDataUnavailable(true);
    } finally {
      if (!signal.aborted) setLoading(false);
    }
  }, [externalReports]);

  useEffect(() => {
    if (externalReports) return;
    let request: AbortController | undefined;
    function refresh() {
      request?.abort();
      request = new AbortController();
      void fetchData(request.signal);
    }
    const timer = setTimeout(refresh, 0);
    const interval = setInterval(refresh, 60000);
    return () => {
      clearTimeout(timer);
      clearInterval(interval);
      request?.abort();
    };
  }, [externalReports, fetchData]);

  const unavailable = externalState === "unavailable" || (!externalReports && dataUnavailable);
  const cartographyUnavailable = failedLayer === tileLayer && loadedLayer !== tileLayer;
  return (
    <section aria-label="Mapa de avisos" className="flex h-full flex-col overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
      <div className="flex flex-wrap items-center justify-between gap-x-4 border-b border-gray-800 px-3 py-1">
        <MapLayerToggle current={tileLayer} onChange={(layer) => { setFailedLayer(null); setLoadedLayer(null); setTileLayer(layer); }} />
        <p role="status" className="py-1 text-sm text-gray-200">
          {externalState === "invalid" ? "Corrixe as datas para ver os avisos." : loading ? "Cargando avisos…" : unavailable ? "Datos dos avisos non dispoñibles." :
            `Avisos cargados: ${reports.length} de ${externalTotal ?? total} publicados`}
        </p>
      </div>
      {failedLayer === tileLayer && <p role="status" className="px-3 py-2 text-sm text-amber-200">{cartographyUnavailable
        ? "Cartografía non dispoñible. Proba outra capa ou consulta a lista de avisos."
        : "Parte da cartografía non está dispoñible. Proba outra capa."}</p>}
      <div className="relative isolate min-h-64 flex-1">
        <MapContainer
          center={GALICIA_CENTER}
          zoom={7}
          minZoom={7}
          maxZoom={18}
          maxBounds={GALICIA_BOUNDS}
          maxBoundsViscosity={0.8}
          className="h-full w-full"
          zoomControl={false}
        >
          {centerOnGalicia && <FitBounds bounds={GALICIA_BOUNDS} />}

          <TileLayer
            key={tileLayer}
            url={TILE_LAYERS[tileLayer].url}
            attribution={TILE_LAYERS[tileLayer].attribution}
            eventHandlers={{ tileerror: () => setFailedLayer(tileLayer), tileload: () => setLoadedLayer(tileLayer) }}
          />

          {(cartographyUnavailable ? [] : reports).map((report) => (
            <Marker
              key={report.id}
              position={[report.latitude, report.longitude]}
              title="Localización aproximada do aviso"
              alt="Localización aproximada do aviso"
              icon={createFireIcon(report.severity, false)}
              eventHandlers={{
                click: () => {
                  if (onReportClick) onReportClick(report);
                },
              }}
            >
              <Popup maxWidth={280} className="fire-popup">
                <div className="min-w-[220px] font-sans text-sm">
                  {report.thumbnailUrl && (
                    <img
                      src={report.thumbnailUrl}
                      alt="Foto do incendio"
                      className="mb-2 h-28 w-full rounded-lg object-cover"
                      loading="lazy"
                    />
                  )}
                  <p className="mb-1 text-xs text-gray-600">Aviso cidadán · non é un parte oficial</p>
                  <p className="mb-2 text-xs text-gray-700">Aviso de incendio: <a href="tel:085" className="underline">085</a> · Emerxencias: <a href="tel:112" className="underline">112</a></p>
                  <div className="mb-1">
                    <SeverityBadge severity={report.severity} size="sm" />
                  </div>
                  <div className="text-xs text-gray-600">
                    <div>{[report.municipality, report.province].filter(Boolean).join(", ") || "Municipio non dispoñible"}</div>
                    <div className="mt-0.5">Localización aproximada (arredor de 1 km)</div>
                    <div className="mt-0.5">
                      {new Date(report.createdAt).toLocaleDateString("gl-ES", {
                        day: "numeric",
                        month: "short",
                        year: "numeric",
                        hour: "2-digit",
                        minute: "2-digit",
                      })}
                    </div>
                    <p className="mt-1.5 line-clamp-3 text-gray-600">
                      {report.description || "Sen descrición pública revisada."}
                    </p>
                  </div>
                </div>
              </Popup>
            </Marker>
          ))}
        </MapContainer>
      </div>
      <MapLegend />
    </section>
  );
}

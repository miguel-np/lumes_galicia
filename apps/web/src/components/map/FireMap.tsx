"use client";

import { useEffect, useState, useCallback, useMemo } from "react";
import {
  MapContainer,
  TileLayer,
  Marker,
  Popup,
  GeoJSON,
  useMap,
} from "react-leaflet";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { createFireIcon } from "./FireMarker";
import SeverityBadge from "../ui/SeverityBadge";
import { api } from "@/lib/api";
import type { FireReport, MunicipalityRisk } from "@/lib/adapters";
import type { FeatureCollection, Geometry } from "geojson";

interface FireMapProps {
  reports?: FireReport[];
  onReportClick?: (report: FireReport) => void;
  showFilters?: boolean;
  centerOnGalicia?: boolean;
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
    <div className="absolute bottom-6 left-6 z-[1000] glass-panel p-3 text-xs">
      <h4 className="mb-2 font-semibold text-gray-200">Nivel de severidade</h4>
      {(
        ["bajo", "moderado", "alto", "extremo", "critico"] as const
      ).map((level) => (
        <div key={level} className="mb-1 flex items-center gap-2">
          <span
            className="inline-block h-3 w-3 rounded-full border border-white/80"
            style={{
              backgroundColor: {
                bajo: "#22c55e",
                moderado: "#eab308",
                alto: "#f97316",
                extremo: "#ef4444",
                critico: "#7c0000",
              }[level],
            }}
          />
          <span className="text-gray-300">
            {{
              bajo: "Baixo",
              moderado: "Moderado",
              alto: "Alto",
              extremo: "Extremo",
              critico: "Crítico",
            }[level] || level}
          </span>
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
    <div className="absolute right-4 top-4 z-[1000] glass-panel overflow-hidden p-0">
      {(Object.keys(TILE_LAYERS) as TileLayerType[]).map((key) => (
        <button
          key={key}
          onClick={() => onChange(key)}
          className={`block w-full px-3 py-1.5 text-xs transition-colors ${
            current === key
              ? "bg-forest-600 text-white"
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
}: FireMapProps) {
  const [fetchedReports, setReports] = useState<FireReport[]>([]);
  const reports = externalReports ?? fetchedReports;
  const [municipalityRisks, setMunicipalityRisks] = useState<MunicipalityRisk[]>(
    []
  );
  const [tileLayer, setTileLayer] = useState<TileLayerType>("standard");
  const [showRiskOverlay, setShowRiskOverlay] = useState(false);
  const [loadingInternal, setLoading] = useState(true);
  const loading = !externalReports && loadingInternal;

  const fetchData = useCallback(async () => {
    try {
      if (!externalReports) {
        const data = await api.getFireIncidents({
          limit: 500,
          status: "verificado",
        });
        setReports(data.items);
      }
      const risks = await api.getMunicipalityRisks();
      setMunicipalityRisks(risks);
    } catch {
      // Silently handle errors - map still renders
    } finally {
      setLoading(false);
    }
  }, [externalReports]);

  useEffect(() => {
    if (externalReports) return;
    const timer = setTimeout(() => void fetchData(), 0);
    return () => clearTimeout(timer);
  }, [externalReports, fetchData]);

  useEffect(() => {
    const interval = setInterval(fetchData, 60000);
    return () => clearInterval(interval);
  }, [fetchData]);

  const riskGeoJSON = useMemo((): FeatureCollection<Geometry> => {
    return {
      type: "FeatureCollection",
      features: municipalityRisks.map((risk) => ({
        type: "Feature" as const,
        properties: {
          name: risk.name,
          riskLevel: risk.riskLevel,
          activeFires: risk.activeFires,
          fireDensity: risk.fireDensity,
        },
        geometry: {
          type: "Polygon" as const,
          coordinates: [risk.coordinates],
        },
      })),
    };
  }, [municipalityRisks]);

  const riskStyle = useCallback(
    (feature: GeoJSON.Feature | undefined) => {
      if (!feature) return {};
      const riskLevel = feature.properties?.riskLevel as
        | string
        | undefined;
      const colorMap: Record<string, string> = {
        bajo: "rgba(34,197,94,0.15)",
        moderado: "rgba(234,179,8,0.2)",
        alto: "rgba(249,115,22,0.25)",
        extremo: "rgba(239,68,68,0.3)",
        critico: "rgba(124,0,0,0.4)",
      };
      const borderMap: Record<string, string> = {
        bajo: "rgba(34,197,94,0.4)",
        moderado: "rgba(234,179,8,0.5)",
        alto: "rgba(249,115,22,0.6)",
        extremo: "rgba(239,68,68,0.7)",
        critico: "rgba(124,0,0,0.9)",
      };
      return {
        fillColor: colorMap[riskLevel || "bajo"] || "rgba(34,197,94,0.15)",
        color: borderMap[riskLevel || "bajo"] || "rgba(34,197,94,0.4)",
        weight: 1.5,
        fillOpacity: 0.8,
      };
    },
    []
  );

  const onEachRiskFeature = useCallback(
    (feature: GeoJSON.Feature, layer: L.Layer) => {
      if (feature.properties) {
        const { name, riskLevel, activeFires, fireDensity } =
          feature.properties;
        layer.bindPopup(
          `<div style="font-family: Inter, sans-serif; min-width: 180px;">
            <strong style="font-size: 14px; display: block; margin-bottom: 6px;">${name}</strong>
            <div style="font-size: 12px; color: #9ca3af;">
              <div>Nivel de risco: ${riskLevel}</div>
              <div>Incendios activos: ${activeFires}</div>
              <div>Densidade: ${fireDensity.toFixed(2)}</div>
            </div>
          </div>`
        );
      }
    },
    []
  );

  return (
    <div className="relative isolate h-full w-full overflow-hidden rounded-xl">
      {loading && (
        <div className="absolute inset-0 z-[999] flex items-center justify-center bg-gray-950/50">
          <div className="glass-panel px-6 py-3 text-sm text-gray-300">
            Cargando datos do mapa...
          </div>
        </div>
      )}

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
        />

        {showRiskOverlay && municipalityRisks.length > 0 && (
          <GeoJSON
            key={`risks-${municipalityRisks.length}`}
            data={riskGeoJSON}
            style={riskStyle}
            onEachFeature={onEachRiskFeature}
          />
        )}

        {reports.map((report) => (
          <Marker
            key={report.id}
            position={[report.latitude, report.longitude]}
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
                <div className="mb-1">
                  <SeverityBadge severity={report.severity} size="sm" />
                </div>
                <div className="text-xs text-gray-500">
                  <div>{report.municipality}, {report.province}</div>
                  <div className="mt-0.5">
                    {new Date(report.createdAt).toLocaleDateString("gl-ES", {
                      day: "numeric",
                      month: "short",
                      year: "numeric",
                      hour: "2-digit",
                      minute: "2-digit",
                    })}
                  </div>
                  {report.description && (
                    <p className="mt-1.5 line-clamp-3 text-gray-400">
                      {report.description}
                    </p>
                  )}
                </div>
              </div>
            </Popup>
          </Marker>
        ))}
      </MapContainer>

      <div className="absolute right-4 top-4 z-[1000] flex flex-col gap-2">
        <MapLayerToggle current={tileLayer} onChange={setTileLayer} />

        {municipalityRisks.length > 0 && (
          <button
            onClick={() => setShowRiskOverlay(!showRiskOverlay)}
            className={`glass-panel px-3 py-1.5 text-xs font-medium transition-colors ${
              showRiskOverlay
                ? "bg-orange-500/20 text-orange-400 border-orange-500/40"
                : "text-gray-300 hover:bg-gray-800"
            }`}
          >
            {showRiskOverlay ? "Ocultar risco" : "Amosar risco municipal"}
          </button>
        )}
      </div>

      <MapLegend />
    </div>
  );
}

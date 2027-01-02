"use client";

import { useState } from "react";
import { Atlas } from "./Atlas";
import { CircleMarker, MapContainer, TileLayer, useMapEvents } from "react-leaflet";
import "leaflet/dist/leaflet.css";
import type { ReportLocation } from "@/lib/report-location";

type Props = {
  location: ReportLocation | null;
  onSelect: (latitude: string, longitude: string) => void;
};

function MapClick({ onSelect }: Pick<Props, "onSelect">) {
  useMapEvents({
    click: ({ latlng }) => onSelect(latlng.lat.toFixed(5), latlng.lng.toFixed(5)),
  });
  return null;
}

export default function ReportLocationPicker({ location, onSelect }: Props) {
  const [tileError, setTileError] = useState(false);
  return (
    <div>
      <div
        role="region"
        aria-label="Mapa para seleccionar a localización"
        className="relative isolate h-52 overflow-hidden rounded-lg border border-gray-700"
      >
        <MapContainer
          center={[42.8, -7.8]}
          zoom={7}
          minZoom={7}
          maxZoom={18}
          maxBounds={[
            [41, -9.5],
            [44, -6.5],
          ]}
          scrollWheelZoom={false}
          className="h-full w-full"
        >
          {tileError && <Atlas zoom={7} />}
          <TileLayer
            url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
            eventHandlers={{ tileerror: () => setTileError(true) }}
            attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
          />
          <MapClick onSelect={onSelect} />
          {location && (
            <CircleMarker
              center={[location.latitude, location.longitude]}
              radius={8}
              interactive={false}
              pathOptions={{
                color: "#fff",
                fillColor: "#dc2626",
                fillOpacity: 1,
                weight: 2,
              }}
            />
          )}
        </MapContainer>
      </div>
      {tileError && (
        <p role="status" className="mt-2 text-sm text-amber-200">
          Parte da cartografía non está dispoñible. Se non podes situar o foco, escribe as
          coordenadas.
        </p>
      )}
    </div>
  );
}

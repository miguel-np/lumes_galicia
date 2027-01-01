"use client";

import { useMemo } from "react";
import Leaflet from "leaflet";
import type { SeverityLevel } from "@lume-galicia/shared-types";
import { severityColors } from "@/lib/domain-presentation";

interface FireMarkerProps {
  latitude: number;
  longitude: number;
  severity: SeverityLevel;
  isActive?: boolean;
  onClick?: () => void;
}

const severityGlow: Record<SeverityLevel, string> = {
  low: "rgba(34,197,94,0.5)",
  medium: "rgba(234,179,8,0.5)",
  high: "rgba(249,115,22,0.5)",
  critical: "rgba(239,68,68,0.6)",
};

export function createFireIcon(
  severity: SeverityLevel,
  isActive = false
): Leaflet.DivIcon {
  const color = severityColors[severity];
  const glow = severityGlow[severity];
  const size = isActive ? 32 : 24;
  return Leaflet.divIcon({
    className: "",
    iconSize: [size, size],
    iconAnchor: [size / 2, size / 2],
    popupAnchor: [0, -(size / 2 + 4)],
    html: `
      <div style="
        width: ${size}px;
        height: ${size}px;
        border-radius: 50%;
        background: ${color};
        border: 2px solid rgba(255,255,255,0.9);
        box-shadow: 0 0 ${isActive ? 16 : 10}px ${glow}, 0 0 ${isActive ? 32 : 20}px ${glow}40;
        cursor: pointer;
        transition: transform 0.2s ease;
        position: relative;
      "
      ></div>
    `,
  });
}

export default function FireMarker({
  latitude,
  longitude,
  severity,
  isActive = false,
}: FireMarkerProps) {
  const icon = useMemo(
    () => createFireIcon(severity, isActive),
    [severity, isActive]
  );

  return {
    position: [latitude, longitude] as [number, number],
    icon,
  };
}

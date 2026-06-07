"use client";

import { useMemo } from "react";
import Leaflet from "leaflet";

type SeverityLevel = "bajo" | "moderado" | "alto" | "extremo" | "critico";

interface FireMarkerProps {
  latitude: number;
  longitude: number;
  severity: SeverityLevel;
  isActive?: boolean;
  onClick?: () => void;
}

const severityColors: Record<SeverityLevel, string> = {
  bajo: "#22c55e",
  moderado: "#eab308",
  alto: "#f97316",
  extremo: "#ef4444",
  critico: "#7c0000",
};

const severityGlow: Record<SeverityLevel, string> = {
  bajo: "rgba(34,197,94,0.5)",
  moderado: "rgba(234,179,8,0.5)",
  alto: "rgba(249,115,22,0.5)",
  extremo: "rgba(239,68,68,0.6)",
  critico: "rgba(124,0,0,0.7)",
};

export function createFireIcon(
  severity: SeverityLevel,
  isActive = false
): Leaflet.DivIcon {
  const color = severityColors[severity];
  const glow = severityGlow[severity];
  const size = isActive ? 32 : 24;
  const pulseClass =
    severity === "extremo" || severity === "critico"
      ? "severity-dot-" + severity
      : "";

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
      class="${pulseClass}"
      >
        ${
          isActive
            ? `<div style="
            position: absolute;
            inset: -4px;
            border-radius: 50%;
            border: 2px solid transparent;
            border-top-color: ${color};
            animation: spin 2s linear infinite;
          "></div>`
            : ""
        }
      </div>
      <style>
        @keyframes spin {
          to { transform: rotate(360deg); }
        }
      </style>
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

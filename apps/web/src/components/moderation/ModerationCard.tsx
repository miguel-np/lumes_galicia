"use client";

import { useState } from "react";
import type { ModerationItem } from "@/lib/adapters";
import SeverityBadge from "../ui/SeverityBadge";
import Button from "../ui/Button";
import ValidationDetails from "./ValidationDetails";

interface ModerationCardProps {
  item: ModerationItem;
  onApprove: (id: string) => void;
  onReject: (id: string) => void;
  onSkip: (id: string) => void;
  isLoading?: boolean;
}

export default function ModerationCard({
  item,
  onApprove,
  onReject,
  onSkip,
  isLoading = false,
}: ModerationCardProps) {
  const [showDetails, setShowDetails] = useState(false);
  const { report, validationResults, thumbnailUrl } = item;
  const formattedDate = new Date(report.createdAt).toLocaleDateString("gl-ES", {
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });

  return (
    <div className="glass-panel overflow-hidden transition-all hover:border-gray-600/50">
      <div className="flex flex-col sm:flex-row">
        <div
          className="relative h-40 w-full flex-shrink-0 cursor-pointer sm:h-48 sm:w-60"
          onClick={() => window.open(item.photoUrl, "_blank")}
        >
          {thumbnailUrl ? (
            <img
              src={thumbnailUrl}
              alt="Foto do reporte"
              className="h-full w-full object-cover"
              loading="lazy"
            />
          ) : (
            <div className="flex h-full w-full items-center justify-center bg-gray-800 text-gray-500">
              <svg
                xmlns="http://www.w3.org/2000/svg"
                className="h-10 w-10"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={1.5}
                  d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"
                />
              </svg>
            </div>
          )}
          <div className="absolute left-2 top-2">
            <SeverityBadge severity={report.severity} size="sm" />
          </div>
          {validationResults.overallScore < 0.6 && (
            <div className="absolute right-2 top-2 rounded-full bg-red-500/20 px-2 py-0.5 text-xs font-medium text-red-400">
              Baixa confianza
            </div>
          )}
        </div>

        <div className="flex flex-1 flex-col justify-between p-4">
          <div>
            <div className="mb-1 flex flex-wrap items-center gap-2">
              <span className="text-sm font-medium text-gray-200">
                {report.municipality}, {report.province}
              </span>
              <span className="rounded-full bg-gray-800 px-2 py-0.5 text-xs text-gray-400">
                {report.id.slice(0, 8)}
              </span>
            </div>
            <p className="mb-2 text-sm text-gray-400">{formattedDate}</p>

            {report.description && (
              <p className="mb-3 line-clamp-2 text-sm text-gray-300">
                {report.description}
              </p>
            )}

            <div className="flex flex-wrap items-center gap-2 text-xs text-gray-500">
              <span className="rounded-full bg-gray-800/50 px-2 py-0.5">
                EXIF:{" "}
                {(validationResults.exifAnalysis?.score ?? 0) >= 0.7
                  ? "OK"
                  : "Revisar"}
              </span>
              <span className="rounded-full bg-gray-800/50 px-2 py-0.5">
                Hash:{" "}
                {(validationResults.perceptualHash?.score ?? 0) >= 0.7
                  ? "Única"
                  : "Similar"}
              </span>
              <span className="rounded-full bg-gray-800/50 px-2 py-0.5">
                IA:{" "}
                {(
                  (validationResults.aiScores.reduce(
                    (acc, s) => acc + s.confidence,
                    0
                  ) /
                    (validationResults.aiScores.length || 1)) *
                  100
                ).toFixed(0)}
                %
              </span>
            </div>
          </div>

          <div className="mt-3 flex flex-wrap items-center gap-2">
            <Button
              variant="primary"
              size="sm"
              onClick={() => onApprove(item.id)}
              isLoading={isLoading}
            >
              Aprobar
            </Button>
            <Button
              variant="danger"
              size="sm"
              onClick={() => onReject(item.id)}
              isLoading={isLoading}
            >
              Rexeitar
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => onSkip(item.id)}
              disabled={isLoading}
            >
              Saltar
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setShowDetails(!showDetails)}
            >
              {showDetails ? "Ocultar detalles" : "Ver detalles"}
            </Button>
          </div>
        </div>
      </div>

      {showDetails && <ValidationDetails results={validationResults} />}
    </div>
  );
}

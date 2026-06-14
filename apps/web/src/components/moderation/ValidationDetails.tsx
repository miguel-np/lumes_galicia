"use client";

import type { ValidationResults } from "@/lib/adapters";

interface ValidationDetailsProps {
  results: ValidationResults;
}

function ScoreBar({ score, label }: { score: number; label: string }) {
  const percentage = Math.round(score * 100);
  const color =
    percentage >= 80
      ? "bg-green-500"
      : percentage >= 60
        ? "bg-yellow-500"
        : percentage >= 40
          ? "bg-orange-500"
          : "bg-red-500";

  return (
    <div className="space-y-1">
      <div className="flex items-center justify-between text-xs">
        <span className="text-gray-400">{label}</span>
        <span className="font-medium text-gray-200">{percentage}%</span>
      </div>
      <div className="h-1.5 w-full overflow-hidden rounded-full bg-gray-700">
        <div
          className={`h-full rounded-full transition-all ${color}`}
          style={{ width: `${percentage}%` }}
        />
      </div>
    </div>
  );
}

export default function ValidationDetails({
  results,
}: ValidationDetailsProps) {
  const { exifAnalysis, perceptualHash, aiScores, overallScore } = results;

  return (
    <div className="border-t border-gray-700/50 px-4 py-4 animate-slide-up">
      <h4 className="mb-3 text-sm font-semibold text-gray-200">
        Resultados da validación
      </h4>

      <div className="mb-4">
        <ScoreBar score={overallScore} label="Puntuación global" />
      </div>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <div className="rounded-lg border border-gray-700/50 bg-gray-900/50 p-3">
          <h5 className="mb-2 text-xs font-medium uppercase tracking-wider text-gray-500">
            Análise EXIF
          </h5>
          {exifAnalysis ? (
            <div className="space-y-2">
              <ScoreBar score={exifAnalysis.score} label="Confianza" />
              <div className="space-y-1 text-xs text-gray-400">
                <div className="flex justify-between">
                  <span>Ten EXIF:</span>
                  <span
                    className={
                      exifAnalysis.hasExif
                        ? "text-green-400"
                        : "text-red-400"
                    }
                  >
                    {exifAnalysis.hasExif ? "Si" : "Non"}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span>Editada:</span>
                  <span
                    className={
                      exifAnalysis.isEdited
                        ? "text-yellow-400"
                        : "text-green-400"
                    }
                  >
                    {exifAnalysis.isEdited ? "Si" : "Non"}
                  </span>
                </div>
                {exifAnalysis.deviceInfo && (
                  <div className="flex justify-between">
                    <span>Dispositivo:</span>
                    <span>{exifAnalysis.deviceInfo}</span>
                  </div>
                )}
                {exifAnalysis.dateTaken && (
                  <div className="flex justify-between">
                    <span>Data EXIF:</span>
                    <span>{exifAnalysis.dateTaken}</span>
                  </div>
                )}
              </div>
              {exifAnalysis.anomalies.length > 0 && (
                <div className="mt-2 rounded-md bg-yellow-500/10 p-2 text-xs text-yellow-400">
                  <strong>Anomalías:</strong>
                  <ul className="mt-1 list-inside list-disc">
                    {exifAnalysis.anomalies.map((a, i) => (
                      <li key={i}>{a}</li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          ) : (
            <p className="text-xs text-gray-500">Non dispoñible</p>
          )}
        </div>

        <div className="rounded-lg border border-gray-700/50 bg-gray-900/50 p-3">
          <h5 className="mb-2 text-xs font-medium uppercase tracking-wider text-gray-500">
            Hash perceptual
          </h5>
          {perceptualHash ? (
            <div className="space-y-2">
              <ScoreBar score={perceptualHash.score} label="Unicidade" />
              <div className="space-y-1 text-xs text-gray-400">
                <div className="flex justify-between">
                  <span>Duplicada:</span>
                  <span
                    className={
                      perceptualHash.isDuplicate
                        ? "text-red-400"
                        : "text-green-400"
                    }
                  >
                    {perceptualHash.isDuplicate ? "Si" : "Non"}
                  </span>
                </div>
                {perceptualHash.hashDistance !== null && (
                  <div className="flex justify-between">
                    <span>Distancia hash:</span>
                    <span>{perceptualHash.hashDistance}</span>
                  </div>
                )}
              </div>
              {perceptualHash.similarImageIds.length > 0 && (
                <div className="mt-2 rounded-md bg-red-500/10 p-2 text-xs text-red-400">
                  <strong>{perceptualHash.similarImageIds.length}</strong>{" "}
                  imaxes similares detectadas
                </div>
              )}
            </div>
          ) : (
            <p className="text-xs text-gray-500">Non dispoñible</p>
          )}
        </div>

        <div className="rounded-lg border border-gray-700/50 bg-gray-900/50 p-3">
          <h5 className="mb-2 text-xs font-medium uppercase tracking-wider text-gray-500">
            Servizos de IA
          </h5>
          {aiScores.length > 0 ? (
            <div className="space-y-3">
              {aiScores.map((score, i) => (
                <div key={i} className="space-y-1">
                  <div className="flex items-center justify-between text-xs">
                    <span className="text-gray-400">
                      {score.service} - {score.label}
                    </span>
                    <span className="font-medium text-gray-200">
                      {Math.round(score.confidence * 100)}%
                    </span>
                  </div>
                  <ScoreBar
                    score={score.confidence}
                    label=""
                  />
                  {Object.keys(score.details).length > 0 && (
                    <div className="mt-1 space-y-0.5 pl-1 text-xs text-gray-500">
                      {Object.entries(score.details).map(([key, value]) => (
                        <div key={key} className="flex justify-between">
                          <span>{key}:</span>
                          <span>{String(value)}</span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              ))}
            </div>
          ) : (
            <p className="text-xs text-gray-500">Non dispoñible</p>
          )}
        </div>
      </div>
    </div>
  );
}

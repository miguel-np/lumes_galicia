"use client";

import { useEffect, useRef, useState } from "react";
import { z } from "zod";

const integerCount = z.number().int().nonnegative();
const schema = z.object({
  metric: z.literal("published_reports"), window_hours: z.literal(24),
  window_start: z.string(), window_end: z.string(), total: integerCount,
  by_severity: z.object({ low: integerCount, medium: integerCount, high: integerCount, critical: integerCount }),
}).refine((value) => Object.values(value.by_severity).reduce((sum, count) => sum + count, 0) === value.total && Date.parse(value.window_end) - Date.parse(value.window_start) === 86_400_000);

type Stats = z.infer<typeof schema>;
const severities = [
  { key: "low", label: "Baixo", color: "bg-green-500" },
  { key: "medium", label: "Moderado", color: "bg-yellow-500" },
  { key: "high", label: "Alto", color: "bg-orange-500" },
  { key: "critical", label: "Crítico", color: "bg-red-500" },
] as const;

export default function PublishedReportStats() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [failed, setFailed] = useState(false);
  const current = useRef<AbortController | null>(null);

  async function load() {
    current.current?.abort();
    const controller = new AbortController();
    current.current = controller;
    try {
      const base = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";
      const response = await fetch(`${base}/api/reports/statistics`, { signal: controller.signal, credentials: "omit", cache: "no-store" });
      if (!response.ok) throw new Error("Unavailable");
      const parsed = schema.parse(await response.json());
      if (!controller.signal.aborted) { setStats(parsed); setFailed(false); }
    } catch {
      if (!controller.signal.aborted) { setStats(null); setFailed(true); }
    }
  }

  useEffect(() => {
    const timer = setTimeout(() => void load(), 0);
    const interval = setInterval(() => void load(), 60000);
    return () => { clearTimeout(timer); clearInterval(interval); current.current?.abort(); };
  }, []);

  return (
    <section className="glass-panel absolute left-4 top-4 z-[1000] max-w-[calc(100%_-_5rem)] space-y-2 p-3 sm:max-w-sm" aria-labelledby="published-stats-heading">
      <h2 id="published-stats-heading" className="text-sm font-semibold text-gray-100">Avisos publicados · 24 h</h2>
      <p className="text-xs text-gray-300">Non é un reconto de incendios activos.</p>
      <div role="status" aria-live="polite">
        {stats ? (
          <>
            <p className="mb-1 text-sm font-medium text-gray-100">Total: {stats.total}</p>
            <p className="mb-2 text-xs text-gray-300">Actualizado ás {new Intl.DateTimeFormat("gl-ES", { timeStyle: "short", timeZone: "Europe/Madrid" }).format(new Date(stats.window_end))}</p>
            <div className="flex flex-wrap gap-1.5">
              {severities.map(({ key, label, color }) => (
                <span key={key} className="flex items-center gap-1.5 rounded-full bg-gray-800 px-2 py-1 text-xs text-gray-200">
                  <span className={`h-2 w-2 rounded-full ${color}`} aria-hidden="true" />
                  {label}: {stats.by_severity[key]}
                </span>
              ))}
            </div>
          </>
        ) : failed ? <p className="text-sm text-amber-300">Datos non dispoñibles</p> : <p className="text-sm text-gray-400">Cargando datos…</p>}
      </div>
      {failed && <button className="text-sm text-gray-100 underline focus-ring" onClick={() => void load()}>Tentar de novo</button>}
    </section>
  );
}

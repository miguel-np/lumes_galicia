"use client";
import { useEffect, useState } from "react";
import { ArrowUp, Pause, Play } from "lucide-react";
import type { Projection } from "@/lib/bulletins";
import { formatDate } from "@/lib/fire-data";

export function Progression({
  data,
  index,
  setIndex,
}: {
  data: Projection;
  index: number;
  setIndex: (i: number) => void;
}) {
  const [playing, setPlaying] = useState(false);
  const last = data.frames.length - 1;
  const frame = data.frames[index] ?? data.frames[0];
  useEffect(() => {
    if (!playing) return;
    const timer = setTimeout(() => {
      if (index >= last) setPlaying(false);
      else setIndex(index + 1);
    }, 1500);
    return () => clearTimeout(timer);
  }, [playing, index, setIndex, last]);
  return (
    <section className="space-y-3">
      <h3 className="font-bold">Posible avance do lume</h3>
      <p>
        {formatDate(frame.time)}
        {frame.perimeter && " · Perímetro previsto"}
      </p>
      <div className="flex items-center gap-2 text-base font-semibold text-red-800">
        <ArrowUp style={{ transform: "rotate(" + frame.bearing + "deg)" }} size={20} />
        {frame.bearing}° · {frame.speedKmh} km/h
      </div>
      <div className="flex items-center gap-3">
        <button
          className="rounded-full bg-red-800 p-3 text-white"
          aria-label={playing ? "Pausar avance" : "Animar avance"}
          onClick={() => {
            if (index >= last) setIndex(0);
            setPlaying(!playing);
          }}
        >
          {playing ? <Pause size={18} /> : <Play size={18} />}
        </button>
        <input
          type="range"
          min={0}
          max={last}
          value={index}
          aria-label="Instante do avance"
          className="flex-1 accent-red-800"
          onChange={(e) => {
            setPlaying(false);
            setIndex(+e.target.value);
          }}
        />
      </div>
      <p>
        Escenario do modelo. Cada paso corresponde á hora indicada. Non o uses para
        decidir rutas nin evacuacións.
      </p>
      <p>{data.uncertainty}</p>
      <p className="text-xs leading-5">
        <a href={data.source} className="underline" target="_blank" rel="noreferrer">
          {data.model}
        </a>{" "}
        · Emitido o {formatDate(data.issuedAt)} · Válido ata {formatDate(data.validUntil)}
      </p>
    </section>
  );
}

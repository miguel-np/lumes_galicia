import { ArrowUpRight } from "lucide-react";
import { usePublicData } from "@/hooks/usePublicData";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/fire-data";

export function XuntaNotices() {
  const feed = usePublicData(api.getXuntaNotices, 120000);
  return (
    <details className="rounded-lg border border-slate-200 px-3 py-2 text-xs">
      <summary className="cursor-pointer font-semibold">
        Comunicados de Medio Rural
      </summary>
      <p className="mt-2 text-slate-600">
        Selección de notas recentes por título. Cobertura parcial.
      </p>
      {feed === undefined ? (
        <p role="status">Consultando…</p>
      ) : !feed ? (
        <p role="status">Canle de comunicados non dispoñible.</p>
      ) : (
        <>
          <p>Fonte consultada · {formatDate(feed.retrieved_at)}</p>
          {feed.candidates.length === 0 ? (
            <p>Sen notas coincidentes na selección.</p>
          ) : (
            <ul className="mt-2 divide-y">
              {[...feed.candidates]
                .sort((a, b) => b.published_at.localeCompare(a.published_at))
                .map((notice) => (
                  <li key={notice.notice_id}>
                    <a
                      className="flex items-center justify-between gap-1 py-2 font-semibold text-emerald-800 underline"
                      href={notice.source_url}
                      target="_blank"
                      rel="noreferrer"
                    >
                      {formatDate(notice.published_at)} · Nota {notice.notice_id}
                      <ArrowUpRight size={14} />
                    </a>
                  </li>
                ))}
            </ul>
          )}
        </>
      )}
    </details>
  );
}

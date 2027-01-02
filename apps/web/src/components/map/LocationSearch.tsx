import { useState } from "react";
import { Search, MapPin, X, LocateFixed } from "lucide-react";
import { municipalities, normalize, regions, type LocationItem } from "@/lib/fire-data";

export function LocationSearch({
  select,
  locate,
}: {
  locate: () => void;
  select: (item: LocationItem) => void;
}) {
  const [query, setQuery] = useState("");
  const [open, setOpen] = useState(false);
  const results = municipalities
    .filter((t) => normalize(t.name).includes(normalize(query)))
    .sort((a, b) => a.name.localeCompare(b.name, "gl"))
    .slice(0, 7);
  function choose(t: LocationItem) {
    select(t);
    setOpen(false);
    setQuery("");
  }
  return (
    <form
      role="search"
      className="absolute left-3 right-3 top-3 z-10 rounded-xl bg-white text-sm shadow-map sm:left-5 sm:right-auto sm:top-5 sm:w-[316px] xl:w-[355px]"
      onSubmit={(e) => {
        e.preventDefault();
        if (results[0] && query.trim()) choose(results[0]);
      }}
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false);
      }}
      onKeyDown={(e) => {
        if (e.key === "Escape") setOpen(false);
      }}
    >
      <div className="flex h-12 items-center gap-2 pl-3 pr-2 text-slate-500">
        <Search size={20} />
        <input
          aria-label="Buscar concello"
          className="min-w-0 flex-1 text-slate-900 outline-none placeholder:text-slate-500"
          value={query}
          placeholder="Buscar concello…"
          onChange={(e) => {
            setQuery(e.target.value);
            setOpen(true);
          }}
          onFocus={() => setOpen(true)}
        />
        {query && (
          <button type="button" aria-label="Limpar" onClick={() => setQuery("")}>
            <X size={17} />
          </button>
        )}
        <button
          type="button"
          className="flex items-center gap-1.5 rounded-lg bg-[#e5f3ed] px-2.5 py-2 text-[13px] font-semibold text-emerald-800 hover:bg-emerald-100"
          aria-label="A miña zona"
          onClick={() => {
            setOpen(false);
            locate();
          }}
        >
          <LocateFixed size={17} />
          <span className="max-[340px]:hidden">A miña zona</span>
        </button>
      </div>
      {open && query.trim() && (
        <div className="max-h-60 overflow-auto border-t">
          {results.length ? (
            results.map((t) => (
              <button
                type="button"
                className="flex w-full items-center gap-2 p-3 text-left hover:bg-emerald-50"
                onClick={() => choose(t)}
                key={t.id}
              >
                <MapPin size={16} />
                {t.name}
                <span className="ml-auto text-xs text-slate-500">
                  {regions[t.region]}
                </span>
              </button>
            ))
          ) : (
            <p className="p-4">Non se atoparon concellos.</p>
          )}
        </div>
      )}
    </form>
  );
}

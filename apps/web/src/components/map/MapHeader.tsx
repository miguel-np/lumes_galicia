"use client";
import { useState } from "react";
import { signOut, useSession } from "next-auth/react";
import Link from "next/link";
import {
  Map as MapIcon,
  History,
  CloudSun,
  Menu,
  UserRound,
  X,
  Phone,
  TriangleAlert,
  Info,
  ArrowUpRight,
} from "lucide-react";
import { readSessionState } from "@/lib/session-state";

export type Mode = "recent" | "history" | "weather";
export function MapHeader({
  mode,
  change,
  report,
}: {
  mode: Mode;
  change: (mode: Mode) => void;
  report?: () => void;
}) {
  const session = readSessionState(useSession().data);
  const [menu, setMenu] = useState(false);
  const nav = "flex items-center gap-2 px-2 py-3 hover:text-emerald-800 lg:px-3";
  const tab = (active: boolean) =>
    nav +
    (active ? " text-[#13634f] font-semibold md:shadow-[inset_0_-3px_#15735a]" : "");
  const reportClass =
    "flex h-10 items-center justify-center gap-2 rounded-lg bg-[#d94123] px-3 max-[350px]:px-2 max-[350px]:text-xs text-sm font-semibold text-white hover:bg-[#bc3219] lg:px-4";
  const label = (
    <>
      <TriangleAlert size={18} className="max-[350px]:hidden" />
      <span className="hidden sm:inline">Reportar incendio</span>
      <span className="sm:hidden">Reportar</span>
    </>
  );
  return (
    <nav className="relative z-30 flex min-h-16 shrink-0 items-center gap-2 border-b border-black/10 bg-white px-3 text-sm font-medium text-slate-600 lg:px-6 md:h-[72px] lg:gap-8">
      <Link
        href="/"
        className="mr-auto flex items-center gap-2 text-lg max-[350px]:gap-1 max-[350px]:text-base font-bold tracking-tight text-[#122f2a] lg:mr-3 lg:text-[22px]"
        onClick={() => setMenu(false)}
      >
        <svg
          className="h-9 w-7 sm:w-8"
          viewBox="0 0 32 38"
          fill="none"
          aria-hidden="true"
        >
          <path
            fill="#ed5029"
            d="M13 1C14 9 2 14 2 23a14 14 0 0 0 28 0c0-6-3-10-6-13 0 3-1 5-3 6C22 9 18 4 13 1Z"
          />
          <path
            fill="white"
            d="M15 15c2 6-7 8-6 15 .5 4 4 6 7 6s7-3 7-7c0-5-4-10-8-14Z"
          />
          <path fill="#f07722" d="M16 24c0 3-4 5-4 8a4 4 0 0 0 8 0c0-4-2-5-4-8Z" />
        </svg>
        <span>LumeGalicia</span>
      </Link>
      <div
        className={`${menu ? "flex" : "hidden"} absolute inset-x-0 top-full flex-col bg-white p-3 shadow-lg md:static md:flex md:h-full md:flex-1 md:flex-row md:gap-0 md:p-0 md:shadow-none lg:gap-4`}
        onClick={() => setMenu(false)}
      >
        <Link
          href="/map"
          onClick={() => change("recent")}
          className={tab(mode === "recent")}
        >
          <MapIcon size={18} />
          Mapa
        </Link>
        <button onClick={() => change("history")} className={tab(mode === "history")}>
          <History size={18} />
          Histórico
        </button>
        <button onClick={() => change("weather")} className={tab(mode === "weather")}>
          <CloudSun size={19} />
          Tempo
        </button>
        <div className="md:flex-1" />
        {session.kind === "active" ? (
          <>
            {session.roles.includes("ROLE_MODERATOR") && (
              <Link href="/moderacion" className={nav}>
                Moderación
              </Link>
            )}
            <Link href="/perfil" className={nav}>
              Perfil
            </Link>
            <button className={nav} onClick={() => signOut({ callbackUrl: "/" })}>
              Sair
            </button>
          </>
        ) : (
          <Link href="/auth/login" className={nav}>
            <UserRound size={18} />
            Iniciar sesión
          </Link>
        )}
      </div>
      {report ? (
        <button className={reportClass} aria-label="Reportar incendio" onClick={report}>
          {label}
        </button>
      ) : (
        <Link
          aria-label="Reportar incendio"
          href="/map?report=true"
          className={reportClass}
        >
          {label}
        </Link>
      )}
      <button
        aria-expanded={menu}
        aria-label="Menú"
        onClick={() => setMenu(!menu)}
        className="p-1 md:hidden"
      >
        {menu ? <X /> : <Menu />}
      </button>
    </nav>
  );
}

export function SafetyBar() {
  return (
    <section
      aria-label="Información de seguridade"
      className="order-last flex shrink-0 flex-wrap items-center justify-center gap-x-4 gap-y-1 border-t border-amber-700/40 bg-gray-900 px-2 py-2 text-[11px] text-gray-200 sm:text-xs lg:justify-between lg:px-6 lg:py-3"
    >
      <div className="flex items-center gap-1.5 font-semibold text-gray-100 sm:gap-3 sm:text-sm">
        <Phone size={15} className="text-amber-200" />
        Incendios{" "}
        <a className="text-amber-200 underline" href="tel:085">
          085
        </a>
        <span className="text-gray-500">|</span> Emerxencias{" "}
        <a className="text-amber-200 underline" href="tel:112">
          112
        </a>
      </div>
      <p className="flex items-center gap-1.5 text-center">
        <Info size={15} className="hidden sm:block" />
        <span>
          <span className="hidden lg:inline">Servizo non oficial. </span>O mapa non indica
          que unha zona sexa segura.
        </span>
      </p>
      <a
        className="flex items-center gap-1 font-semibold text-amber-200 hover:underline"
        href="https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi"
        target="_blank"
        rel="noreferrer"
      >
        IRDI oficial
        <ArrowUpRight size={14} />
      </a>
    </section>
  );
}

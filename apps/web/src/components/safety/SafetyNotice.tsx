const OFFICIAL_IRDI = "https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi";

type NoticeContext = "map" | "detail" | "report";

export default function SafetyNotice({ context = "map" }: { context?: NoticeContext }) {
  const title = context === "report" ? "Antes de enviar un aviso" : "Información de seguridade";
  const text = context === "report"
    ? "Enviar un aviso aquí non contacta cos servizos de emerxencias. Non te expoñas ao perigo para obter fotos."
    : context === "detail"
      ? "Aviso cidadán publicado pola plataforma. Non é unha confirmación oficial nin indica a situación actual do lume."
      : "Información de avisos cidadáns, non un servizo oficial. O mapa non indica que unha zona sexa segura.";

  return (
    <section aria-label={title} className="shrink-0 border-b border-amber-700/40 bg-gray-900 px-4 py-2 text-sm text-gray-200">
      <div className="mx-auto flex max-w-7xl flex-col gap-1 sm:flex-row sm:items-center sm:gap-4">
        <p className="min-w-0">{text}</p>
        <p className="shrink-0 font-medium text-amber-200">
          Aviso de incendio: <a className="underline focus-ring" href="tel:085">085</a>
          {" · "}Emerxencias: <a className="underline focus-ring" href="tel:112">112</a>
        </p>
        {context === "map" && (
          <p className="text-xs text-gray-300 sm:max-w-xs">
            Risco municipal non dispoñible aquí. Consulta o{" "}
            <a className="font-medium text-amber-200 underline focus-ring" href={OFFICIAL_IRDI}>IRDI oficial</a>.
          </p>
        )}
      </div>
    </section>
  );
}

import { severityLevels, type SeverityLevel, type ModerationStatus, type ValidationStatus } from "@lume-galicia/shared-types";

type Locale = "gl" | "es";
const severityLabels = {
  gl: { low: "Baixo", medium: "Moderado", high: "Alto", critical: "Crítico" },
  es: { low: "Bajo", medium: "Moderado", high: "Alto", critical: "Crítico" },
} satisfies Record<Locale, Record<SeverityLevel, string>>;
const moderationLabels = {
  gl: { pending: "Pendente", in_review: "En revisión", approved: "Aprobado", rejected: "Rexeitado" },
  es: { pending: "Pendiente", in_review: "En revisión", approved: "Aprobado", rejected: "Rechazado" },
} satisfies Record<Locale, Record<ModerationStatus, string>>;
const reportLabels = {
  gl: { pending: "Pendente", validated: "Publicado na plataforma", rejected: "Rexeitado" },
  es: { pending: "Pendiente", validated: "Publicado en la plataforma", rejected: "Rechazado" },
} satisfies Record<Locale, Record<ValidationStatus, string>>;

export const severityLabel = (value: SeverityLevel, locale: Locale = "gl") => severityLabels[locale][value];
export const moderationStatusLabel = (value: ModerationStatus, locale: Locale = "gl") => moderationLabels[locale][value];
export const reportStatusLabel = (value: ValidationStatus, locale: Locale = "gl") => reportLabels[locale][value];
export const isSeverityLevel = (value: string): value is SeverityLevel => severityLevels.some(level => level === value);

export const severityColors = {
  low: "#22c55e", medium: "#eab308", high: "#f97316", critical: "#ef4444",
} satisfies Record<SeverityLevel, string>;

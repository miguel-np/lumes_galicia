type SeverityLevel = "bajo" | "moderado" | "alto" | "extremo" | "critico";

interface SeverityBadgeProps {
  severity: SeverityLevel;
  size?: "sm" | "md" | "lg";
  showLabel?: boolean;
}

const config: Record<
  SeverityLevel,
  { bg: string; text: string; border: string; dot: string; label: string }
> = {
  bajo: {
    bg: "bg-green-500/10",
    text: "text-green-400",
    border: "border-green-500/30",
    dot: "bg-green-500",
    label: "Baixo",
  },
  moderado: {
    bg: "bg-yellow-500/10",
    text: "text-yellow-400",
    border: "border-yellow-500/30",
    dot: "bg-yellow-500",
    label: "Moderado",
  },
  alto: {
    bg: "bg-orange-500/10",
    text: "text-orange-400",
    border: "border-orange-500/30",
    dot: "bg-orange-500",
    label: "Alto",
  },
  extremo: {
    bg: "bg-red-500/10",
    text: "text-red-400",
    border: "border-red-500/30",
    dot: "bg-red-500",
    label: "Extremo",
  },
  critico: {
    bg: "bg-red-900/20",
    text: "text-red-600",
    border: "border-red-800/40",
    dot: "bg-red-800",
    label: "Crítico",
  },
};

const sizeClasses = {
  sm: "px-1.5 py-0.5 text-xs gap-1",
  md: "px-2.5 py-1 text-sm gap-1.5",
  lg: "px-3 py-1.5 text-base gap-2",
};

const dotSize = {
  sm: "h-1.5 w-1.5",
  md: "h-2 w-2",
  lg: "h-2.5 w-2.5",
};

export default function SeverityBadge({
  severity,
  size = "md",
  showLabel = true,
}: SeverityBadgeProps) {
  const { bg, text, border, dot, label } = config[severity];

  return (
    <span
      className={`inline-flex items-center rounded-full border font-medium ${bg} ${text} ${border} ${sizeClasses[size]}`}
    >
      <span className={`inline-block rounded-full ${dotSize[size]} ${dot}`} />
      {showLabel && <span>{label}</span>}
    </span>
  );
}

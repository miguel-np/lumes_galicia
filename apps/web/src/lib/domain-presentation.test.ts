import { describe, expect, it } from "vitest";
import { severityLevels, validationStatuses, moderationStatuses } from "@lume-galicia/shared-types";
import { isSeverityLevel, severityLabel, moderationStatusLabel, reportStatusLabel } from "./domain-presentation";

describe("domain values and presentation", () => {
  it("uses the same four canonical severity values in both languages", () => {
    expect(severityLevels).toEqual(["low", "medium", "high", "critical"]);
    expect(severityLevels.map(value => severityLabel(value, "gl"))).toEqual(["Baixo", "Moderado", "Alto", "Crítico"]);
    expect(severityLevels.map(value => severityLabel(value, "es"))).toEqual(["Bajo", "Moderado", "Alto", "Crítico"]);
    expect(["bajo", "extremo", "crítico", "unknown"].some(isSeverityLevel)).toBe(false);
  });
  it("keeps report validation and moderation workflow statuses distinct", () => {
    expect(validationStatuses).toEqual(["pending", "validated", "rejected"]);
    expect(moderationStatuses).toEqual(["pending", "in_review", "approved", "rejected"]);
    for (const locale of ["gl", "es"] as const) {
      expect(validationStatuses.every(value => !!reportStatusLabel(value, locale))).toBe(true);
      expect(moderationStatuses.every(value => !!moderationStatusLabel(value, locale))).toBe(true);
    }
    expect(reportStatusLabel("validated", "gl")).toBe("Publicado na plataforma");
    expect(reportStatusLabel("validated", "es")).toBe("Publicado en la plataforma");
  });
});

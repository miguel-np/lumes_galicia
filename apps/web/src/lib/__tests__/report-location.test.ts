import { describe, expect, it } from "vitest";
import { parseReportLocation } from "../report-location";

describe("report-location", () => {
  it.each([["", ""], ["  ", "-8"], ["43", ""], ["Infinity", "-8"], ["NaN", "-8"], ["89", "-8"], ["43", "-10"], ["40.99", "-8"], ["43", "-6.49"]])(
    "rejects missing or outside-supported coordinates (%s, %s)",
    (latitude, longitude) => expect(parseReportLocation(latitude, longitude)).toBeNull(),
  );
  it("preserves explicit precision at supported boundaries", () => {
    expect(parseReportLocation("43.51234", "-8.34713")).toEqual({ latitude: 43.51234, longitude: -8.34713 });
    expect(parseReportLocation("41", "-9.5")).toEqual({ latitude: 41, longitude: -9.5 });
    expect(parseReportLocation("44", "-6.5")).toEqual({ latitude: 44, longitude: -6.5 });
  });
});

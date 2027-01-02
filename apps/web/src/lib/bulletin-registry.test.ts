// @vitest-environment node
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { describe, it, expect, beforeEach, afterEach } from "vitest";
import { latestBulletins, publishBulletins } from "./bulletin-registry";

const review = "2025-08-03T11:00:00Z";
const incident = {
  id: "local-1",
  name: "Synthetic test",
  region: "15",
  latitude: 42.88,
  longitude: -8.55,
  precision: "Location certified in the reviewed notice",
  updates: [
    {
      time: "2025-08-03T09:00:00Z",
      source: "https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/synthetic",
      summary: "Synthetic official source",
      state: "activo",
    },
  ],
};
const first = { asOf: review, incidents: [incident] };
const now = Date.parse(review);
let folder: string;
let registry: string;
beforeEach(() => {
  folder = mkdtempSync(join(tmpdir(), "lume-registry-"));
  registry = join(folder, "registry.sqlite");
});
afterEach(() => rmSync(folder, { recursive: true, force: true }));

describe("Reviewed bulletin registry", () => {
  it("only publishes fresh authoritatively sourced snapshots and expires the last one", () => {
    expect(publishBulletins(registry, first, now)).toBe(true);
    expect(publishBulletins(registry, first, now)).toBe(false);
    expect(latestBulletins(registry, now)).toEqual(first);
    expect(() => latestBulletins(registry, now + 1800001)).toThrow();
    expect(() =>
      publishBulletins(
        registry,
        {
          ...first,
          incidents: [
            {
              ...incident,
              updates: [
                { ...incident.updates[0], source: "https://unverified.invalid/" },
              ],
            },
          ],
        },
        now
      )
    ).toThrow();
  });

  it("requires append-only chronology even after an incident leaves the public roster", () => {
    publishBulletins(registry, first, now);
    const later = "2025-08-03T11:01:00Z";
    const withdrawal = { asOf: later, incidents: [] };
    publishBulletins(registry, withdrawal, Date.parse(later));
    const conflict = {
      asOf: "2025-08-03T11:02:00Z",
      incidents: [
        {
          ...incident,
          updates: [{ ...incident.updates[0], state: "extinguido" }],
        },
      ],
    };
    expect(() => publishBulletins(registry, conflict, Date.parse(conflict.asOf))).toThrow(
      /history/
    );
    expect(latestBulletins(registry, Date.parse(conflict.asOf))).toEqual(withdrawal);
    conflict.incidents[0].updates.unshift(incident.updates[0]);
    conflict.incidents[0].updates[1] = {
      ...conflict.incidents[0].updates[1],
      time: "2025-08-03T11:01:20Z",
    };
    expect(publishBulletins(registry, conflict, Date.parse(conflict.asOf))).toBe(true);
    expect(latestBulletins(registry, Date.parse(conflict.asOf))).toEqual(conflict);
  });
});

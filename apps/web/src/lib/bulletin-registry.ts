import { DatabaseSync } from "node:sqlite";
import { parseReviewedBulletins } from "./bulletins.ts";

type ReviewedSnapshot = ReturnType<typeof parseReviewedBulletins>;
const schema = `
  CREATE TABLE IF NOT EXISTS published_bulletins (
    slot INTEGER PRIMARY KEY CHECK (slot = 1),
    verified_at INTEGER NOT NULL,
    payload TEXT NOT NULL
  ) STRICT;
  CREATE TABLE IF NOT EXISTS bulletin_histories (
    incident_id TEXT PRIMARY KEY,
    updates TEXT NOT NULL
  ) STRICT;
`;

function assertPreservedHistory(
  previous: string,
  updates: ReviewedSnapshot["incidents"][number]["updates"]
) {
  const count = (JSON.parse(previous) as unknown[]).length;
  if (previous !== JSON.stringify(updates.slice(0, count))) {
    throw new Error(
      "An incident history was altered. Append the source's correction as a new update"
    );
  }
}

export function publishBulletins(path: string, raw: unknown, now = Date.now()) {
  const { asOf, incidents } = parseReviewedBulletins(raw, now);
  const payload = JSON.stringify({ asOf, incidents });
  if (Buffer.byteLength(payload) > 2097152) throw new Error("Snapshot exceeds 2 MiB");
  const db = new DatabaseSync(path);
  try {
    db.exec("PRAGMA busy_timeout = 5000");
    db.exec(schema);
    db.exec("BEGIN IMMEDIATE");
    try {
      const time = Date.parse(asOf);
      const latest = db
        .prepare(
          "SELECT verified_at, payload FROM published_bulletins WHERE slot = 1"
        )
        .get();
      if (latest?.verified_at === time && latest.payload === payload) {
        db.exec("COMMIT");
        return false;
      }
      if (latest && Number(latest.verified_at) >= time)
        throw new Error("Review is older than or conflicts with the published snapshot");

      const find = db.prepare(
        "SELECT updates FROM bulletin_histories WHERE incident_id = ?"
      );
      const store = db.prepare(`
        INSERT INTO bulletin_histories (incident_id, updates) VALUES (?, ?)
        ON CONFLICT(incident_id) DO UPDATE SET updates = excluded.updates
      `);
      for (const incident of incidents) {
        const previous = find.get(incident.id);
        if (previous) assertPreservedHistory(String(previous.updates), incident.updates);
        store.run(incident.id, JSON.stringify(incident.updates));
      }
      db.prepare(
        `INSERT INTO published_bulletins (slot, verified_at, payload) VALUES (1, ?, ?)
         ON CONFLICT(slot) DO UPDATE SET verified_at = excluded.verified_at, payload = excluded.payload`
      ).run(time, payload);
      db.exec("COMMIT");
      return true;
    } catch (error) {
      db.exec("ROLLBACK");
      throw error;
    }
  } finally {
    db.close();
  }
}

export function latestBulletins(path: string, now = Date.now()): ReviewedSnapshot | null {
  const db = new DatabaseSync(path, { readOnly: true });
  try {
    const latest = db
      .prepare("SELECT payload FROM published_bulletins WHERE slot = 1")
      .get();
    if (typeof latest?.payload !== "string") return null;
    return parseReviewedBulletins(JSON.parse(latest.payload), now);
  } finally {
    db.close();
  }
}

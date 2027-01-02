import { isAbsolute } from "node:path";
import { latestBulletins } from "@/lib/bulletin-registry";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";
const headers = { "Cache-Control": "no-store" };

export function GET() {
  const registry = process.env.OFFICIAL_BULLETIN_DB;
  if (!registry)
    return Response.json({ status: "unconfigured" }, { status: 404, headers });
  try {
    if (isAbsolute(registry)) {
      const snapshot = latestBulletins(registry);
      if (snapshot) return Response.json(snapshot, { headers });
    }
  } catch {
    // Invalid/stale snapshots and storage errors all withhold publication.
  }
  return Response.json({ status: "unavailable" }, { status: 503, headers });
}

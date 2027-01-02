import { openSync, readSync, closeSync } from "node:fs";
import { isAbsolute } from "node:path";
import { publishBulletins, publishForecast } from "../src/lib/bulletin-registry.ts";

const args = process.argv.slice(2);
const forecast = args[0] === "--forecast";
const [file, ...extra] = forecast ? args.slice(1) : args;
const registry = process.env.OFFICIAL_BULLETIN_DB;

try {
  if (!file || extra.length || !registry || !isAbsolute(registry)) {
    throw new Error(
      "Set OFFICIAL_BULLETIN_DB to an absolute private database path and pass one reviewed JSON file"
    );
  }
  process.umask(0o077);
  const fd = openSync(file, "r");
  try {
    const bytes = Buffer.alloc(2097153);
    let size = 0;
    while (size < bytes.length) {
      const read = readSync(fd, bytes, size, bytes.length - size, null);
      if (!read) break;
      size += read;
    }
    if (size === bytes.length) throw new Error("Snapshot exceeds 2 MiB");
    const raw: unknown = JSON.parse(bytes.toString("utf8", 0, size));
    const result = forecast
      ? publishForecast(registry, raw)
      : publishBulletins(registry, raw);
    console.log(result ? "Reviewed data published" : "Reviewed data already published");
  } finally {
    closeSync(fd);
  }
} catch (error) {
  console.error(error instanceof Error ? error.message : "Publication failed");
  process.exitCode = 1;
}

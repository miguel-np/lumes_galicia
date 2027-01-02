import { openSync, readSync, closeSync } from "node:fs";
import { isAbsolute } from "node:path";
import { publishBulletins } from "../src/lib/bulletin-registry.ts";

const [, , file, ...extra] = process.argv;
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
    const result = publishBulletins(
      registry,
      JSON.parse(bytes.toString("utf8", 0, size))
    );
    console.log(
      result ? "Reviewed snapshot published" : "Reviewed snapshot already published"
    );
  } finally {
    closeSync(fd);
  }
} catch (error) {
  console.error(error instanceof Error ? error.message : "Publication failed");
  process.exitCode = 1;
}

import { z } from "zod";
import { severityLevels, moderationStatuses } from "@lume-galicia/shared-types";

const API_BASE = process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000";
const MAX_PHOTO_BYTES = 10 * 1024 * 1024;
const dateSchema = z.string().refine((value) => Number.isFinite(Date.parse(value)));
const statusSchema = z.enum(moderationStatuses);
const severitySchema = z.enum(severityLevels);
const summarySchema = z.object({
  id: z.uuid(),
  status: statusSchema,
  priority: z.number().int().nonnegative(),
  severity: severitySchema,
  created_at: dateSchema,
  can_claim: z.boolean(),
  can_view: z.boolean(),
  can_review: z.boolean(),
  can_override: z.boolean(),
});
const queueSchema = z.object({
  items: z.array(summarySchema),
  counts: z.record(z.string(), z.number().int().nonnegative()),
  total: z.number().int().nonnegative(),
});
const detailSchema = z.object({
  id: z.uuid(),
  report_id: z.uuid(),
  status: statusSchema,
  priority: z.number().int().nonnegative(),
  report: z.object({
    severity: severitySchema,
    has_photo: z.boolean(),
    description: z.string().nullable(),
    latitude: z.number().min(-90).max(90),
    longitude: z.number().min(-180).max(180),
    exif_timestamp: dateSchema.nullable(),
    ai_score: z.number().nullable(),
    technical_score: z.number().nullable(),
  }),
  similarity_assessment: z.object({
    status: z.enum(["not_checked", "no_match", "possible_match"]),
    nearest_distance: z.number().int().min(0).max(256).nullable(),
    window_hours: z.literal(72),
    radius_meters: z.number().int().min(1).max(10000),
    max_distance: z.number().int().min(0).max(256),
  }).refine((value) => value.status === "possible_match"
    ? value.nearest_distance !== null && value.nearest_distance <= value.max_distance
    : value.nearest_distance === null).optional(),
  created_at: dateSchema,
  post_publication_check: z.object({
    status: z.enum(["scheduled", "completed", "obsolete"]),
    due_at: dateSchema,
    checked_at: dateSchema.nullable(),
    nearby_published_count: z.number().int().nonnegative().nullable(),
    stored_firms_matches: z.number().int().min(0).max(100).nullable(),
    firms_matches_capped: z.boolean(),
    coverage: z.literal("historical_stored_only"),
  }).refine((value) => value.status !== "completed" ||
    (value.checked_at !== null && value.nearby_published_count !== null && value.stored_firms_matches !== null)).nullable().optional(),
  can_review: z.boolean(),
  override: z.boolean(),
});
const mutationSchema = z.object({ id: z.uuid(), status: statusSchema });

export type ModerationSummary = z.infer<typeof summarySchema>;
export type ModerationQueue = z.infer<typeof queueSchema>;
export type ModerationDetail = z.infer<typeof detailSchema>;
export type ModerationStatusFilter = "active" | "supervision" | "pending" | "in_review" | "approved";
export type ModerationDecision = "approve" | "reject";

export class ModerationApiError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message);
    this.name = "ModerationApiError";
  }
}

function statusMessage(status: number): string {
  switch (status) {
    case 400: return "Revisa os datos da acción e o motivo da revisión.";
    case 401: return "A sesión caducou. Volve iniciar sesión.";
    case 403: return "Non tes permiso para esta acción.";
    case 404: return "A revisión ou a foto xa non está dispoñible para ti.";
    case 409: return "Outra revisión modificou este reporte. Actualiza a cola antes de continuar.";
    case 422: return "A foto non está dispoñible nun formato válido.";
    case 429: return "Demasiadas accións. Agarda antes de tentalo de novo.";
    default: return "O servizo de moderación non está dispoñible. Téntao máis tarde.";
  }
}

async function request(token: string, path: string, options: RequestInit = {}): Promise<Response> {
  if (!token) throw new ModerationApiError(401, statusMessage(401));
  let response: Response;
  try {
    response = await fetch(`${API_BASE}/api/moderator/queue${path}`, {
      ...options,
      method: options.method ?? "GET",
      headers: { Authorization: `Bearer ${token}`, ...(options.body ? { "Content-Type": "application/json" } : {}) },
      cache: "no-store",
      credentials: "omit",
      redirect: "error",
    });
  } catch (error) {
    if (options.signal?.aborted) throw error;
    throw new ModerationApiError(0, "Non se puido conectar. Se estabas enviando unha decisión, actualiza a cola para comprobar o resultado.");
  }
  if (!response.ok) throw new ModerationApiError(response.status, statusMessage(response.status));
  return response;
}

async function json<T>(response: Response, schema: z.ZodType<T>): Promise<T> {
  let value: unknown;
  try { value = await response.json(); } catch { throw new ModerationApiError(502, "Resposta de moderación non válida."); }
  const parsed = schema.safeParse(value);
  if (!parsed.success) throw new ModerationApiError(502, "Resposta de moderación non válida.");
  return parsed.data;
}

function itemPath(id: string): string {
  if (!z.uuid().safeParse(id).success) throw new ModerationApiError(400, "Identificador de revisión non válido.");
  return `/${encodeURIComponent(id)}`;
}

export const moderationApi = {
  async queue(token: string, status: ModerationStatusFilter = "active", signal?: AbortSignal): Promise<ModerationQueue> {
    return json(await request(token, `?status=${status}&limit=100`, { signal }), queueSchema);
  },
  async claim(token: string, id: string): Promise<z.infer<typeof mutationSchema>> {
    return json(await request(token, `${itemPath(id)}/claim`, { method: "POST" }), mutationSchema);
  },
  async detail(token: string, id: string, override: boolean, signal?: AbortSignal): Promise<ModerationDetail> {
    return json(await request(token, `${itemPath(id)}${override ? "?override=1" : ""}`, { signal }), detailSchema);
  },
  async photo(token: string, id: string, override: boolean, signal?: AbortSignal): Promise<Blob> {
    const response = await request(token, `${itemPath(id)}/photo${override ? "?override=1" : ""}`, { signal });
    const mime = response.headers.get("content-type")?.split(";")[0].trim().toLowerCase();
    const declaredLength = Number(response.headers.get("content-length"));
    if (!mime || !["image/jpeg", "image/png", "image/webp"].includes(mime) || declaredLength > MAX_PHOTO_BYTES) {
      throw new ModerationApiError(422, statusMessage(422));
    }
    const photo = await response.blob();
    if (photo.size === 0 || photo.size > MAX_PHOTO_BYTES || !["image/jpeg", "image/png", "image/webp"].includes(photo.type)) {
      throw new ModerationApiError(422, statusMessage(422));
    }
    return photo;
  },
  async review(token: string, id: string, action: ModerationDecision, notes: string, override: boolean, publicDescription?: string): Promise<z.infer<typeof mutationSchema>> {
    return json(await request(token, `${itemPath(id)}/review`, {
      method: "POST", body: JSON.stringify({ action, notes: notes.trim() || undefined, override, ...(action === "approve" && publicDescription?.trim() ? { public_description: publicDescription.trim(), public_description_reviewed: true } : {}) }),
    }), mutationSchema);
  },
};

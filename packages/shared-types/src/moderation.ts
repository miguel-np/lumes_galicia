import type { SeverityLevel } from "./report";
export const moderationStatuses = ["pending", "in_review", "approved", "rejected"] as const;
export type ModerationStatus = (typeof moderationStatuses)[number];

export interface ModerationQueueItem {
  id: string;
  report_id: string;
  report_title: string;
  report_severity: SeverityLevel;
  report_images: string[];
  submitted_at: string;
  ai_confidence_score: number | null;
  ai_service_type: string | null;
  status: ModerationStatus;
  assigned_to: string | null;
  priority: number;
  duplicate_count: number;
}

export interface ReviewSubmissionDTO {
  report_id: string;
  action: ModerationStatus;
  moderator_notes: string;
  severity_override: string | null;
  mark_as_duplicate_of: string | null;
}

export interface ModerationStats {
  total_pending: number;
  total_in_review: number;
  total_approved: number;
  total_rejected: number;
  avg_review_time_seconds: number;
  reviewed_today: number;
  reviewed_this_week: number;
  reviewed_this_month: number;
  by_severity: Record<string, number>;
  by_moderator: Record<string, number>;
}

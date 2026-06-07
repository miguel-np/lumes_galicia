export enum UserRole {
  ROLE_USER = "ROLE_USER",
  ROLE_MODERATOR = "ROLE_MODERATOR",
  ROLE_ADMIN = "ROLE_ADMIN",
}

export interface User {
  id: string;
  username: string;
  email: string;
  full_name: string;
  role: UserRole;
  avatar_url: string | null;
  municipality: string | null;
  province: string | null;
  created_at: string;
  updated_at: string;
  last_login: string | null;
  is_active: boolean;
  is_verified: boolean;
}

export interface UserReputation {
  user_id: string;
  score: number;
  total_reports: number;
  accepted_reports: number;
  rejected_reports: number;
  duplicate_reports: number;
  avg_validation_time_hours: number;
  badges: string[];
  trust_level: "new" | "basic" | "trusted" | "expert";
  last_evaluated_at: string;
}

export interface AuthResponse {
  access_token: string;
  refresh_token: string;
  token_type: "Bearer";
  expires_in: number;
  user: User;
}

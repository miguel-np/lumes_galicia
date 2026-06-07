variable "project_name" {
  description = "Project name for resource naming"
  type        = string
}

variable "environment" {
  description = "Environment name"
  type        = string
}

variable "db_username" {
  description = "Database username"
  type        = string
  sensitive   = true
}

variable "google_vision_api_key" {
  description = "Google Cloud Vision API key"
  type        = string
  sensitive   = true
  default     = ""
}

variable "hive_moderation_api_key" {
  description = "Hive Moderation API key"
  type        = string
  sensitive   = true
  default     = ""
}

variable "app_secret" {
  description = "JWT application secret"
  type        = string
  sensitive   = true
  default     = ""
}

variable "aws_rekognition_region" {
  description = "AWS region for Rekognition"
  type        = string
  default     = "eu-west-1"
}

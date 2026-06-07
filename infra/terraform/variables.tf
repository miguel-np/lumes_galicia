variable "project_name" {
  description = "Name of the project for resource naming"
  type        = string
  default     = "lume-galicia"
}

variable "environment" {
  description = "Environment name: dev, staging, or prod"
  type        = string
  default     = "dev"

  validation {
    condition     = contains(["dev", "staging", "prod"], var.environment)
    error_message = "Environment must be one of: dev, staging, prod"
  }
}

variable "aws_region" {
  description = "AWS region for primary resources"
  type        = string
  default     = "eu-west-1"
}

variable "db_instance_class" {
  description = "RDS instance class"
  type        = string
  default     = "db.t3.medium"
}

variable "db_name" {
  description = "Database name"
  type        = string
  default     = "lume_galicia"
}

variable "db_username" {
  description = "Database master username"
  type        = string
  default     = "lume_admin"
  sensitive   = true
}

variable "redis_node_type" {
  description = "ElastiCache Redis node type"
  type        = string
  default     = "cache.t3.micro"
}

variable "ecs_task_cpu" {
  description = "ECS API web task CPU (vCPU)"
  type        = number
  default     = 512
}

variable "ecs_task_memory" {
  description = "ECS API web task memory (MB)"
  type        = number
  default     = 1024
}

variable "worker_task_cpu" {
  description = "ECS worker task CPU (vCPU)"
  type        = number
  default     = 1024
}

variable "worker_task_memory" {
  description = "ECS worker task memory (MB)"
  type        = number
  default     = 2048
}

variable "ecs_service_count" {
  description = "Number of ECS service tasks"
  type        = number
  default     = 1
}

variable "domain_name" {
  description = "Domain name for the application"
  type        = string
  default     = ""
}

variable "google_vision_api_key" {
  description = "Google Cloud Vision API key"
  type        = string
  default     = ""
  sensitive   = true
}

variable "aws_rekognition_region" {
  description = "AWS region for Rekognition service"
  type        = string
  default     = "eu-west-1"
}

variable "hive_moderation_api_key" {
  description = "Hive Moderation API key"
  type        = string
  default     = ""
  sensitive   = true
}

variable "app_secret" {
  description = "JWT application secret key"
  type        = string
  default     = ""
  sensitive   = true
}

variable "s3_photo_bucket_name" {
  description = "S3 bucket name for photo uploads"
  type        = string
  default     = ""
}

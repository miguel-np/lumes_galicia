variable "project_name" {
  description = "Project name for resource naming"
  type        = string
}

variable "environment" {
  description = "Environment name"
  type        = string
}

variable "aws_region" {
  description = "AWS region"
  type        = string
}

variable "vpc_id" {
  description = "VPC ID"
  type        = string
}

variable "private_subnet_ids" {
  description = "Private subnet IDs for ECS tasks"
  type        = list(string)
}

variable "public_subnet_ids" {
  description = "Public subnet IDs for ALB"
  type        = list(string)
}

variable "ecs_security_group_id" {
  description = "Security group ID for ECS tasks"
  type        = string
}

variable "ecs_task_cpu" {
  description = "ECS API web task CPU units (1024 = 1 vCPU)"
  type        = number
  default     = 512
}

variable "ecs_task_memory" {
  description = "ECS API web task memory (MB)"
  type        = number
  default     = 1024
}

variable "ecs_service_count" {
  description = "Number of ECS service tasks"
  type        = number
  default     = 1
}

variable "worker_task_cpu" {
  description = "ECS worker task CPU units"
  type        = number
  default     = 1024
}

variable "worker_task_memory" {
  description = "ECS worker task memory (MB)"
  type        = number
  default     = 2048
}

variable "nginx_ecr_repository_url" {
  description = "ECR repository URL for the nginx sidecar"
  type        = string
}

variable "api_ecr_repository_url" {
  description = "ECR repository URL for API image"
  type        = string
}

variable "worker_ecr_repository_url" {
  description = "ECR repository URL for worker image"
  type        = string
}

variable "db_endpoint" {
  description = "RDS endpoint"
  type        = string
}

variable "db_name" {
  description = "Database name"
  type        = string
}

variable "db_username" {
  description = "Database username"
  type        = string
  sensitive   = true
}

variable "db_password_arn" {
  description = "Secrets Manager ARN for database password"
  type        = string
  sensitive   = true
}

variable "redis_endpoint" {
  description = "Redis endpoint"
  type        = string
}

variable "jwt_secret_arn" {
  description = "Secrets Manager ARN for JWT secret"
  type        = string
  sensitive   = true
}

variable "google_vision_key_arn" {
  description = "Secrets Manager ARN for Google Vision API key"
  type        = string
  sensitive   = true
}

variable "hive_moderation_key_arn" {
  description = "Secrets Manager ARN for Hive Moderation API key"
  type        = string
  sensitive   = true
}

variable "domain_name" {
  description = "Domain name for the application"
  type        = string
  default     = ""
}

variable "s3_bucket_name" {
  description = "S3 bucket name for photo storage"
  type        = string
}

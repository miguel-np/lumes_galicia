output "db_endpoint" {
  description = "RDS PostgreSQL endpoint"
  value       = module.rds.db_endpoint
}

output "db_port" {
  description = "RDS PostgreSQL port"
  value       = module.rds.db_port
}

output "redis_endpoint" {
  description = "ElastiCache Redis primary endpoint"
  value       = module.elasticache.redis_endpoint
}

output "redis_port" {
  description = "ElastiCache Redis port"
  value       = module.elasticache.redis_port
}

output "ecs_cluster_name" {
  description = "ECS cluster name"
  value       = module.ecs.cluster_name
}

output "api_service_name" {
  description = "ECS API service name"
  value       = module.ecs.api_service_name
}

output "worker_service_name" {
  description = "ECS worker service name"
  value       = module.ecs.worker_service_name
}

output "api_lb_dns" {
  description = "ALB DNS name for the API"
  value       = module.ecs.api_lb_dns
}

output "api_lb_zone_id" {
  description = "ALB hosted zone ID"
  value       = module.ecs.api_lb_zone_id
}

output "s3_bucket_name" {
  description = "S3 bucket name for photo storage"
  value       = module.s3_cloudfront.bucket_name
}

output "s3_bucket_arn" {
  description = "S3 bucket ARN"
  value       = module.s3_cloudfront.bucket_arn
}

output "cloudfront_domain" {
  description = "CloudFront distribution domain name"
  value       = module.s3_cloudfront.cloudfront_domain
}

output "cloudfront_distribution_id" {
  description = "CloudFront distribution ID"
  value       = module.s3_cloudfront.cloudfront_distribution_id
}

output "ecr_repository_urls" {
  description = "Map of ECR repository URLs"
  value = {
    api    = module.ecr.api_repository_url
    worker = module.ecr.worker_repository_url
  }
}

output "vpc_id" {
  description = "VPC ID"
  value       = module.vpc.vpc_id
}

output "private_subnet_ids" {
  description = "Private subnet IDs"
  value       = module.vpc.private_subnet_ids
}

output "public_subnet_ids" {
  description = "Public subnet IDs"
  value       = module.vpc.public_subnet_ids
}

output "ecs_security_group_id" {
  description = "ECS tasks security group ID"
  value       = module.vpc.ecs_security_group_id
}

output "database_security_group_id" {
  description = "Database security group ID"
  value       = module.vpc.database_security_group_id
}

output "resource_prefix" {
  description = "Resource prefix used for naming"
  value       = "${var.project_name}-${var.environment}"
}

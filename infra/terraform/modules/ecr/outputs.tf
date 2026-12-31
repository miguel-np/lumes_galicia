output "api_repository_url" {
  description = "ECR API repository URL"
  value       = aws_ecr_repository.api.repository_url
}

output "worker_repository_url" {
  description = "ECR worker repository URL"
  value       = aws_ecr_repository.worker.repository_url
}

output "api_repository_arn" {
  description = "ECR API repository ARN"
  value       = aws_ecr_repository.api.arn
}

output "worker_repository_arn" {
  description = "ECR worker repository ARN"
  value       = aws_ecr_repository.worker.arn
}

output "api_repository_name" {
  description = "ECR API repository name"
  value       = aws_ecr_repository.api.name
}

output "worker_repository_name" {
  description = "ECR worker repository name"
  value       = aws_ecr_repository.worker.name
}

output "nginx_repository_url" {
  description = "ECR nginx repository URL"
  value       = aws_ecr_repository.nginx.repository_url
}

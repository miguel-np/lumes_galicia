output "cluster_name" {
  description = "ECS cluster name"
  value       = aws_ecs_cluster.main.name
}

output "cluster_arn" {
  description = "ECS cluster ARN"
  value       = aws_ecs_cluster.main.arn
}

output "api_service_name" {
  description = "ECS API service name"
  value       = aws_ecs_service.api_web.name
}

output "worker_service_name" {
  description = "ECS worker service name"
  value       = aws_ecs_service.api_worker.name
}

output "api_task_definition_arn" {
  description = "API task definition ARN"
  value       = aws_ecs_task_definition.api_web.arn
}

output "worker_task_definition_arn" {
  description = "Worker task definition ARN"
  value       = aws_ecs_task_definition.api_worker.arn
}

output "api_lb_dns" {
  description = "ALB DNS name"
  value       = aws_lb.api.dns_name
}

output "api_lb_zone_id" {
  description = "ALB hosted zone ID"
  value       = aws_lb.api.zone_id
}

output "api_lb_arn" {
  description = "ALB ARN"
  value       = aws_lb.api.arn
}

output "api_target_group_arn" {
  description = "API target group ARN"
  value       = aws_lb_target_group.api_web.arn
}

output "service_discovery_namespace_arn" {
  description = "Service discovery namespace ARN"
  value       = aws_service_discovery_http_namespace.main.arn
}

output "service_discovery_namespace_id" {
  description = "Service discovery namespace ID"
  value       = aws_service_discovery_http_namespace.main.id
}

output "alb_security_group_id" {
  description = "ALB security group ID"
  value       = aws_security_group.alb.id
}

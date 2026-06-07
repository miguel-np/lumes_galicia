output "db_password_secret_arn" {
  description = "ARN of the database password secret"
  value       = aws_secretsmanager_secret.db_password.arn
}

output "google_vision_api_key_arn" {
  description = "ARN of the Google Vision API key secret"
  value       = aws_secretsmanager_secret.google_vision_api_key.arn
}

output "hive_moderation_key_arn" {
  description = "ARN of the Hive Moderation API key secret"
  value       = aws_secretsmanager_secret.hive_moderation_api_key.arn
}

output "jwt_secret_arn" {
  description = "ARN of the JWT secret"
  value       = aws_secretsmanager_secret.jwt_secret.arn
}

output "db_password_secret_name" {
  description = "Name of the database password secret"
  value       = aws_secretsmanager_secret.db_password.name
}

output "jwt_secret_name" {
  description = "Name of the JWT secret"
  value       = aws_secretsmanager_secret.jwt_secret.name
}

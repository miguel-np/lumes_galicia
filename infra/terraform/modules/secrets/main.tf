locals {
  name_prefix = "${var.project_name}-${var.environment}"
}

resource "random_password" "db_password" {
  length  = 32
  special = true
  override_special = "!#$%&*()-_=+[]{}<>:?"
}

resource "aws_secretsmanager_secret" "db_password" {
  name        = "/${local.name_prefix}/database/password"
  description = "PostgreSQL master password for ${local.name_prefix}"

  tags = {
    Name = "${local.name_prefix}-db-password"
  }
}

resource "aws_secretsmanager_secret_version" "db_password" {
  secret_id     = aws_secretsmanager_secret.db_password.id
  secret_string = random_password.db_password.result
}

resource "aws_secretsmanager_secret" "google_vision_api_key" {
  name        = "/${local.name_prefix}/google-vision/api-key"
  description = "Google Cloud Vision API key"

  tags = {
    Name = "${local.name_prefix}-google-vision-key"
  }
}

resource "aws_secretsmanager_secret_version" "google_vision_api_key" {
  secret_id     = aws_secretsmanager_secret.google_vision_api_key.id
  secret_string = var.google_vision_api_key != "" ? var.google_vision_api_key : "REPLACE_ME"
}

resource "aws_secretsmanager_secret" "hive_moderation_api_key" {
  name        = "/${local.name_prefix}/hive-moderation/api-key"
  description = "Hive Moderation API key"

  tags = {
    Name = "${local.name_prefix}-hive-key"
  }
}

resource "aws_secretsmanager_secret_version" "hive_moderation_api_key" {
  secret_id     = aws_secretsmanager_secret.hive_moderation_api_key.id
  secret_string = var.hive_moderation_api_key != "" ? var.hive_moderation_api_key : "REPLACE_ME"
}

resource "aws_secretsmanager_secret" "jwt_secret" {
  name        = "/${local.name_prefix}/api/jwt-secret"
  description = "JWT secret key for API authentication"

  tags = {
    Name = "${local.name_prefix}-jwt-secret"
  }
}

resource "aws_secretsmanager_secret_version" "jwt_secret" {
  secret_id     = aws_secretsmanager_secret.jwt_secret.id
  secret_string = var.app_secret != "" ? var.app_secret : random_password.jwt_fallback.result
}

resource "random_password" "jwt_fallback" {
  length  = 64
  special = false
  override_special = "!#$%&*()-_=+[]{}<>:?"
}

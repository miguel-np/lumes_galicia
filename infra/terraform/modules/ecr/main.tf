locals {
  name_prefix = "${var.project_name}-${var.environment}"
}

resource "aws_ecr_repository" "api" {
  name = "${local.name_prefix}-api"

  image_scanning_configuration {
    scan_on_push = true
  }

  force_delete = var.environment != "prod"

  tags = {
    Name = "${local.name_prefix}-api-ecr"
  }
}

resource "aws_ecr_repository" "worker" {
  name = "${local.name_prefix}-worker"

  image_scanning_configuration {
    scan_on_push = true
  }

  force_delete = var.environment != "prod"

  tags = {
    Name = "${local.name_prefix}-worker-ecr"
  }
}

resource "aws_ecr_lifecycle_policy" "api" {
  repository = aws_ecr_repository.api.name

  policy = jsonencode({
    rules = [
      {
        rulePriority = 1
        description  = "Keep last 10 images"
        selection = {
          tagStatus   = "any"
          countType   = "imageCountMoreThan"
          countNumber = 10
        }
        action = {
          type = "expire"
        }
      }
    ]
  })
}

resource "aws_ecr_lifecycle_policy" "worker" {
  repository = aws_ecr_repository.worker.name

  policy = jsonencode({
    rules = [
      {
        rulePriority = 1
        description  = "Keep last 10 images"
        selection = {
          tagStatus   = "any"
          countType   = "imageCountMoreThan"
          countNumber = 10
        }
        action = {
          type = "expire"
        }
      }
    ]
  })
}

resource "aws_ecr_repository" "nginx" {
  name = "${local.name_prefix}-nginx"

  image_scanning_configuration { scan_on_push = true }
  force_delete = var.environment != "prod"

  tags = { Name = "${local.name_prefix}-nginx-ecr" }
}

resource "aws_ecr_lifecycle_policy" "nginx" {
  repository = aws_ecr_repository.nginx.name
  policy = jsonencode({ rules = [{
    rulePriority = 1
    description = "Keep last 10 images"
    selection = { tagStatus = "any", countType = "imageCountMoreThan", countNumber = 10 }
    action = { type = "expire" }
  }] })
}

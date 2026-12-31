terraform {
  required_version = ">= 1.7.0"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 5.40"
    }
    random = {
      source  = "hashicorp/random"
      version = "~> 3.6"
    }
  }

  backend "s3" {
    bucket         = "lume-galicia-terraform-state"
    key            = "terraform.tfstate"
    region         = "eu-west-1"
    encrypt        = true
    dynamodb_table = "lume-galicia-terraform-locks"
  }
}

provider "aws" {
  region = var.aws_region

  default_tags {
    tags = {
      Project     = var.project_name
      Environment = var.environment
      ManagedBy   = "Terraform"
    }
  }
}

provider "aws" {
  alias  = "us-east-1"
  region = "us-east-1"

  default_tags {
    tags = {
      Project     = var.project_name
      Environment = var.environment
      ManagedBy   = "Terraform"
    }
  }
}

data "aws_caller_identity" "current" {}
data "aws_region" "current" {}

# VPC
module "vpc" {
  source = "./modules/vpc"

  project_name = var.project_name
  environment  = var.environment
  aws_region   = var.aws_region
  vpc_cidr     = "10.0.0.0/16"
}

# Secrets Manager
module "secrets" {
  source = "./modules/secrets"

  project_name = var.project_name
  environment  = var.environment

  db_username             = var.db_username
  google_vision_api_key   = var.google_vision_api_key
  hive_moderation_api_key = var.hive_moderation_api_key
  app_secret              = var.app_secret
  aws_rekognition_region  = var.aws_rekognition_region

  depends_on = [module.vpc]
}

# RDS
module "rds" {
  source = "./modules/rds"

  project_name        = var.project_name
  environment         = var.environment
  vpc_id              = module.vpc.vpc_id
  private_subnet_ids  = module.vpc.private_subnet_ids
  database_security_group_id = module.vpc.database_security_group_id
  db_instance_class   = var.db_instance_class
  db_name             = var.db_name
  db_username         = var.db_username
  db_password_arn     = module.secrets.db_password_secret_arn
  multi_az            = var.environment != "dev"
  backup_retention_days = var.environment == "prod" ? 30 : 7
  deletion_protection = var.environment == "prod"
  storage_encrypted   = true

  depends_on = [module.secrets]
}

# ElastiCache
module "elasticache" {
  source = "./modules/elasticache"

  project_name         = var.project_name
  environment          = var.environment
  vpc_id               = module.vpc.vpc_id
  private_subnet_ids   = module.vpc.private_subnet_ids
  cache_security_group_id = module.vpc.cache_security_group_id
  node_type            = var.redis_node_type
  automatic_failover   = var.environment != "dev"

  depends_on = [module.vpc]
}

# ECR
module "ecr" {
  source = "./modules/ecr"

  project_name = var.project_name
  environment  = var.environment
}

# S3 + CloudFront
module "s3_cloudfront" {
  source = "./modules/s3-cloudfront"

  project_name     = var.project_name
  environment      = var.environment
  bucket_name      = var.s3_photo_bucket_name
  cloudfront_price_class = var.environment == "prod" ? "PriceClass_100" : "PriceClass_200"

  providers = {
    aws.us-east-1 = aws.us-east-1
  }

  depends_on = [module.vpc]
}

# ECS
module "ecs" {
  source = "./modules/ecs"

  project_name        = var.project_name
  environment         = var.environment
  aws_region          = var.aws_region
  vpc_id              = module.vpc.vpc_id
  private_subnet_ids  = module.vpc.private_subnet_ids
  public_subnet_ids   = module.vpc.public_subnet_ids
  ecs_security_group_id = module.vpc.ecs_security_group_id

  ecs_task_cpu           = var.ecs_task_cpu
  ecs_task_memory        = var.ecs_task_memory
  ecs_service_count      = var.ecs_service_count
  worker_task_cpu        = var.worker_task_cpu
  worker_task_memory     = var.worker_task_memory

  nginx_ecr_repository_url = module.ecr.nginx_repository_url
  api_ecr_repository_url = module.ecr.api_repository_url
  worker_ecr_repository_url = module.ecr.worker_repository_url

  db_endpoint            = module.rds.db_endpoint
  db_name                = var.db_name
  db_username            = var.db_username
  db_password_arn        = module.secrets.db_password_secret_arn
  redis_endpoint         = module.elasticache.redis_endpoint

  jwt_secret_arn         = module.secrets.jwt_secret_arn
  google_vision_key_arn  = module.secrets.google_vision_api_key_arn
  hive_moderation_key_arn = module.secrets.hive_moderation_key_arn

  domain_name            = var.domain_name
  s3_bucket_name         = module.s3_cloudfront.bucket_name

  depends_on = [module.rds, module.elasticache, module.secrets, module.ecr]
}

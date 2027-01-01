mock_provider "aws" {
  mock_data "aws_caller_identity" {
    defaults = {
      account_id = "123456789012"
    }
  }

  mock_data "aws_partition" {
    defaults = {
      partition = "aws"
    }
  }

  mock_resource "aws_s3_bucket" {
    defaults = {
      arn = "arn:aws:s3:::lume-retention-test"
    }
  }

  mock_resource "aws_cloudfront_distribution" {
    defaults = {
      arn = "arn:aws:cloudfront::123456789012:distribution/SYNTHETIC"
    }
  }
}

run "scope_cdn_and_expire_private_originals" {
  # All AWS resources use the mock provider. Applying this run only evaluates policies in test state.
  command = apply

  variables {
    project_name = "lume"
    environment  = "prod"
    bucket_name  = "lume-retention-test"
  }

  assert {
    condition = length([
      for rule in aws_s3_bucket_lifecycle_configuration.photos.rule : rule.id
      if rule.status == "Enabled" && one(rule.filter).prefix == "private/originals/" &&
      try(one(rule.expiration).days, 0) == 3 &&
      try(one(rule.noncurrent_version_expiration).noncurrent_days, 0) == 1 &&
      try(one(rule.abort_incomplete_multipart_upload).days_after_initiation, 0) == 1
    ]) == 1
    error_message = "Private originals and their older versions must have an expiration rule."
  }

  assert {
    condition = alltrue([
      for statement in jsondecode(aws_s3_bucket_policy.photos.policy).Statement :
      statement.Resource == "arn:aws:s3:::lume-retention-test/public/*"
    ]) && length(jsondecode(aws_s3_bucket_policy.photos.policy).Statement) == 1
    error_message = "The CloudFront bucket policy must only grant access to the public prefix."
  }

  assert {
    condition = length([
      for statement in jsondecode(aws_kms_key_policy.photos.policy).Statement : statement.Sid
      if try(statement.Principal.Service, "") == "cloudfront.amazonaws.com" &&
      statement.Action == "kms:Decrypt" &&
      try(statement.Condition.StringEquals["AWS:SourceArn"], "") == "arn:aws:cloudfront::123456789012:distribution/SYNTHETIC"
    ]) == 1
    error_message = "The key policy must scope CloudFront decryption to this distribution."
  }
}


# IAM role assumed by the EC2 instance
resource "aws_iam_role" "app" {
  name = "${var.project_name}-${var.environment}-ec2-role"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect = "Allow"
      Principal = {
        Service = "ec2.amazonaws.com"
      }
      Action = "sts:AssumeRole"
    }]
  })
}

# Allow the application server to upload backups to its S3 bucket
resource "aws_iam_role_policy" "backup_access" {
  name = "${var.project_name}-${var.environment}-backup-policy"
  role = aws_iam_role.app.id

  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Effect = "Allow"
      Action = [
        "s3:PutObject"
      ]
      Resource = "${aws_s3_bucket.backups.arn}/*"
    }]
  })
}

# Instance profile attached to EC2
resource "aws_iam_instance_profile" "app" {
  name = "${var.project_name}-${var.environment}-instance-profile"
  role = aws_iam_role.app.name
}

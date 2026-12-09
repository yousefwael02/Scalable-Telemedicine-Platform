
output "instance_id" {
  description = "Production EC2 instance ID"
  value       = aws_instance.app.id
}

output "public_ip" {
  description = "Public IP for SSH and application access"
  value       = aws_instance.app.public_ip
}

output "private_ip" {
  description = "Private IP for internal communication"
  value       = aws_instance.app.private_ip
}

output "backup_bucket_name" {
  description = "S3 bucket used for backups"
  value       = aws_s3_bucket.backups.id
}

output "availability_zone" {
  description = "EC2 instance availability zone"
  value       = aws_instance.app.availability_zone
}

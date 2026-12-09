
output "instance_id" {
  description = "Production EC2 instance ID"
  value       = aws_instance.app.id
}

output "public_ip" {
  description = "Elastic IP for SSH, DNS records and application access (stays the same across stop/start)"
  value       = aws_eip.app.public_ip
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

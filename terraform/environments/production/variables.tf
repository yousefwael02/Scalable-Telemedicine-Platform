
variable "aws_region" {
  description = "AWS region - CONFIRM WITH TEAM"
  type        = string
}

variable "project_name" {
  description = "Project name"
  type        = string
  default     = "telemedicine"
}

variable "environment" {
  description = "Deployment environment"
  type        = string
  default     = "production"
}

variable "vpc_cidr" {
  description = "VPC CIDR - CONFIRM WITH TEAM"
  type        = string
}

variable "public_subnet_cidr" {
  description = "Public subnet CIDR - CONFIRM WITH TEAM"
  type        = string
}

variable "instance_type" {
  description = "EC2 instance type - CONFIRM WITH TEAM"
  type        = string
}

variable "ssh_allowed_cidr" {
  description = "SSH allowed CIDR - CONFIRM WITH TEAM (e.g. YOUR_PUBLIC_IP/32)"
  type        = string
}

variable "key_pair_name" {
  description = "Existing EC2 key pair name - CONFIRM WITH TEAM"
  type        = string
}

variable "root_volume_size" {
  description = "EC2 root disk size in GB - CONFIRM WITH TEAM"
  type        = number
}

variable "backup_bucket_name" {
  description = "Globally unique S3 backup bucket name - CONFIRM WITH TEAM"
  type        = string
}
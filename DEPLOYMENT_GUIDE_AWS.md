# Pix on AWS: Deployment Guide (High Level)

This guide outlines how to deploy Pix (forked from Pixelfed) on AWS using managed services. Adjust to your org’s security and networking standards.

## 1) Architecture
- EC2: Laravel app (API + Web), queue workers (Horizon), optional Nginx + PHP-FPM on same instance or ASG behind ALB
- RDS (MySQL): primary database
- ElastiCache (Redis): cache, sessions, queues
- S3: store originals, HLS outputs, posters
- CloudFront: CDN in front of S3 for media delivery
- SQS: main queue + MediaConvert notifications
- MediaConvert: HLS transcoding jobs
- CloudWatch: logs and alarms
- Secrets Manager: optional for secret storage

## 2) Prerequisites
- Route53 / domain DNS (optional)
- VPC with public/private subnets
- Security Groups for EC2, RDS, ElastiCache, ALB
- IAM roles/policies for EC2 instance profile and MediaConvert jobs

## 3) Buckets and CloudFront
- Create S3 bucket (e.g., s3://pix-media)
- Enable versioning (optional), encryption, lifecycle policies
- Create CloudFront distribution pointing to S3 origin
  - Use Origin Access Control (OAC) or OAI to restrict direct S3 access
  - Set caching and CORS as needed
- Set CLOUDFRONT_URL in .env to CloudFront domain

## 4) MediaConvert
- In the MediaConvert console, create/identify an endpoint (note the endpoint URL)
- Create a Job Template (e.g., PixShortsHLS) for HLS outputs (720x1280 ladder, AAC audio)
- Output S3 path: s3://pix-media/shorts/{id}/
- Grant MediaConvert Role permissions to read the input bucket and write to output

## 5) SQS
- Create SQS queue (e.g., pix-jobs) for Laravel queues
- Create SQS queue (e.g., pix-transcode-events) for MediaConvert completion events
- Configure EventBridge rule to send MediaConvert Job State Change to the events queue

## 6) RDS and ElastiCache
- Create RDS MySQL instance (db.t3.medium or as needed). Enable backups, Multi-AZ if required
- Create ElastiCache Redis cluster. Note the primary endpoint for .env

## 7) EC2/App Setup
- Launch EC2 (Amazon Linux 2023 / Ubuntu 22.04)
- Install system packages: nginx, php8.2-fpm and extensions, git, supervisor, ffmpeg (optional local)
- Clone repo. Checkout branch pix-end
- Copy .env from template and fill values
- composer install --no-dev --optimize-autoloader
- php artisan key:generate
- php artisan migrate --force
- php artisan storage:link
- php artisan horizon
- Configure Supervisor to manage Horizon and queue workers

## 8) Queue + Horizon
- In .env: QUEUE_CONNECTION=sqs and SQS_* variables set
- In config/queue.php, ensure sqs driver is configured (default Laravel)
- Start Horizon via Supervisor:
  - program:horizon command=php artisan horizon
- Optionally add a separate worker for the MediaConvert notification queue consumer

## 9) Logging and Monitoring
- Install/enable CloudWatch Agent for system logs
- Send Laravel logs to CloudWatch (via cw agent tail or a custom log driver)
- Add alarms for queue depth, HTTP 5xx on ALB, RDS CPU, etc.

## 10) Security
- Apply least privilege IAM policies
- Restrict SG inbound rules
- Use Secrets Manager/SSM Parameter Store for credentials if possible

## 11) Zero-Downtime Strategy
- Use blue/green with ASG + ALB, or rolling updates
- Cache bust CloudFront on UI deploys if static asset changes

## 12) Post-Deploy Validation
- Upload a short video (15–60s) to /api/pix/v1/shorts/upload
- Observe MediaConvert job creation and S3 outputs
- Verify status endpoint returns completed and HLS URL resolves over CloudFront
- Check feed endpoint returns items and videos play in the UI

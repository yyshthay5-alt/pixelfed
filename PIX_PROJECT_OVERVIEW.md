# Pix Project Overview

This document summarizes what was changed to rebrand Pixelfed to Pix, the new short-videos feature groundwork, what remains to be done, and how we will integrate AWS services for a production deployment.

## 1) Rebranding to Pix
- Application name updated to "Pix" (config/app.php, .env.example APP_NAME)
- UI references updated to show Pix logo and name in Navbar, Sidebar and Profile footer
- New logo asset: public/img/pix-logo.svg
- Descriptions and product text adjusted where visible
- Note: Backward-compatible config keys like config('pixelfed.*') are preserved to avoid regressions

Remaining for rebrand
- Search and replace remaining visible strings "Pixelfed" across Blade/Vue and resources/lang/*
- Update landing pages and any static images referring to Pixelfed

## 2) Short Videos: groundwork implemented
Backend
- Database migration adds fields to media table:
  width, height, duration_seconds, transcoding_status, storage_disk, s3_key, poster_path
  (hls_path, hls_transcoded_at already exist from prior migrations)
- API routes under /api/pix/v1/shorts (auth:api):
  POST shorts/upload — upload short video
  GET shorts/{id}/status — check processing status + HLS URL
  GET shorts/feed — paginated feed for HLS-ready shorts
- Controller: App/Http/Controllers/Api/Pix/ShortVideoController.php
  Validates MIME types; stores original to cloud disk; creates Media record; if HLS enabled, dispatches processing job; returns status payload
- Enabled video MIME types by default in config/pixelfed.php (MEDIA_TYPES env remains override)

To be enforced next
- Duration constraint 15–60s using ffprobe/mediainfo during upload
- Portrait-first checks and auto-rotate if needed
- Policies/rate limits and size caps
- Transformers for consistent API responses

## 3) HLS processing
- Existing job: app/Jobs/VideoPipeline/VideoHlsPipeline.php using ffmpeg to generate HLS and set hls_path/hls_transcoded_at
- Toggle via MEDIA_HLS_ENABLED in config/media.php

Next
- Add AWS MediaConvert path and SQS callback consumer to update transcoding_status and hls_path

## 4) AWS Integration Plan
Services
- EC2: Web + API (Laravel), Horizon/queues via Supervisor; ALB optional
- RDS: MySQL/PostgreSQL for the app database
- ElastiCache: Redis for cache/queues/sessions
- S3: Store originals/transcodes/posters; use Storage::disk('s3')
- CloudFront: CDN for S3 media delivery; rewrite URLs accordingly
- MediaConvert: HLS transcodes; send jobs; output to S3 prefix shorts/{id}/
- SQS: Queue for async processing and MediaConvert job-complete notifications
- CloudWatch: Logs/metrics and alarms
- Secrets Manager: Manage application secrets and rotate when needed

Wiring
- Composer require aws/aws-sdk-php
- Config for S3 already present; add CloudFront base URL env: CLOUDFRONT_URL
- Add queue driver SQS and credentials; configure Horizon
- Implement MediaConvertJobService to submit transcode jobs
- Implement SQS controller/consumer to handle job-complete callbacks; update Media.transcoding_status, hls_path, poster_path
- Update URL generation to prefer CloudFront (CLOUDFRONT_URL + S3 key)

## 5) Frontend: Shorts Feed
- Vertical, muted autoplay, tap to toggle sound, swipe/scroll to next
- Use HLS.js for playback; use poster image
- Interactions reuse Like/Comment/Bookmark endpoints

## 6) Deployment Guide (high level)
- Provision AWS: VPC/ALB (optional)/EC2, RDS, ElastiCache, S3, CloudFront, SQS, MediaConvert, IAM roles/policies
- On EC2: install PHP-FPM, Nginx, Redis client, Supervisor, ffmpeg (optional local), queue worker
- Configure .env (see template below)
- Run composer install, php artisan key:generate, php artisan migrate, php artisan horizon
- Ensure S3 bucket policies and CloudFront OAC/permissions set

## 7) .env template (AWS)

APP_NAME="Pix"
APP_URL=https://your-domain
APP_ENV=production
APP_DEBUG=false

# Database (RDS)
DB_CONNECTION=mysql
DB_HOST=your-rds-endpoint
DB_PORT=3306
DB_DATABASE=pix
DB_USERNAME=pix
DB_PASSWORD=secure-password

# Redis (ElastiCache)
REDIS_HOST=your-elasticache-endpoint
REDIS_PASSWORD=null
REDIS_PORT=6379

# Queue (SQS)
QUEUE_CONNECTION=sqs
SQS_PREFIX=https://sqs.your-region.amazonaws.com/your-account-id
SQS_QUEUE=pix-jobs
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1

# Storage (S3 + CloudFront)
FILESYSTEM_DISK=s3
AWS_BUCKET=your-s3-bucket
AWS_URL=https://your-cloudfront-domain.cloudfront.net
CLOUDFRONT_URL=https://your-cloudfront-domain.cloudfront.net
PF_ENABLE_CLOUD=true
MEDIA_DELETE_LOCAL_AFTER_CLOUD=true

# Media + HLS
MEDIA_HLS_ENABLED=true
MEDIA_HLS_BITRATE=1000
MEDIA_TYPES=image/jpeg,image/jpg,image/png,image/gif,video/mp4,video/webm,video/quicktime

# MediaConvert
MEDIACONVERT_ROLE_ARN=arn:aws:iam::ACCOUNT_ID:role/MediaConvertRole
MEDIACONVERT_ENDPOINT=https://abcd.mediaconvert.YOUR-REGION.amazonaws.com
MEDIACONVERT_QUEUE_ARN=arn:aws:mediaconvert:YOUR-REGION:ACCOUNT_ID:queues/Default
MEDIACONVERT_JOB_TEMPLATE=PixShortsHLS
MEDIACONVERT_OUTPUT_BUCKET=your-s3-bucket

# Secrets Manager (optional)
AWS_SECRETS_MANAGER_ENABLED=false
AWS_SECRETS_MANAGER_SECRET_ID=

## 8) What’s missing vs. added
Added
- Pix rebrand (app name, UI logo/strings)
- Short videos groundwork (DB fields, API endpoints, video MIME types)
- FFmpeg-based HLS pipeline switch (existing) can be toggled on

Missing / Next
- MediaConvert + SQS integration and SQS consumer
- Strict validation (duration 15–60s, portrait preference, size limits)
- CloudFront URL rewriting and poster generation
- Frontend vertical shorts feed UI
- Horizon/Supervisor configs and production deployment guide details
- Tests (upload validation, HLS manifest exposure, feed pagination)

## 9) Next Steps (execution order)
1. Add aws/aws-sdk-php and implement MediaConvertJobService + SQS consumer
2. Finalize ShortVideoController validations (duration/portrait)
3. Wire CloudFront URL builder and poster extraction
4. Implement frontend Shorts feed UI with HLS.js
5. Configure SQS in queue.php and Horizon; add Supervisor configs
6. Draft detailed EC2 deployment guide and validate end-to-end

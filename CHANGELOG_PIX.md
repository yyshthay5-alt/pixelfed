# CHANGELOG (Pix fork)

## [Unreleased]
- Rebrand Pixelfed to Pix (name, UI logo references, descriptions)
- Short videos groundwork
  - Migration: media table fields for video metadata and transcoding
  - API: /api/pix/v1/shorts/upload, /api/pix/v1/shorts/{id}/status, /api/pix/v1/shorts/feed
  - Config: allow video MIME types by default
  - HLS: ffmpeg-based job toggleable via MEDIA_HLS_ENABLED
- AWS plan: S3/CloudFront, MediaConvert + SQS, EC2, RDS, ElastiCache, CloudWatch, Secrets Manager

## Next
- Wire MediaConvert and SQS consumer for job completion updates
- Strict upload validation (duration, orientation)
- Frontend vertical shorts feed with interactions
- Deployment scripts/configs for Horizon/Supervisor
- Test coverage for upload, feed, and processing flows

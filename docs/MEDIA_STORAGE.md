# Persistent media storage

## Supabase Storage

Create a bucket in Storage, then generate S3 access keys in the project's
Storage configuration. Copy the endpoint and region from its S3 configuration.
Set these variables in the deployed app:

```dotenv
FILESYSTEM_DISK=s3
MEDIA_DISK=s3
S3_ENDPOINT=https://PROJECT_REF.storage.supabase.co/storage/v1/s3
S3_REGION=PROJECT_REGION
S3_BUCKET=your-bucket-name
S3_ACCESS_KEY_ID=your-s3-access-key-id
S3_SECRET_ACCESS_KEY=your-s3-secret-access-key
```

Use the generated S3 key pair. Keep the bucket private and the keys on the
server. Redeploy, then run the persistence check described below.

## Cloudflare R2

Create an R2 bucket and an R2 API token with read/write access to that bucket.
Set the following variables in the deployed application's environment:

```dotenv
FILESYSTEM_DISK=s3
MEDIA_DISK=s3
R2_ENDPOINT=https://ACCOUNT_ID.r2.cloudflarestorage.com
R2_BUCKET=your-bucket-name
R2_REGION=auto
R2_ACCESS_KEY_ID=your-access-key-id
R2_SECRET_ACCESS_KEY=your-secret-access-key
```

Redeploy and run the persistence check below before uploading the 29 photos.
The bucket can stay private. The app serves listing images through its API.
Keep the token in deployment environment variables and out of Git.

## Other S3-compatible storage

EthioDeploy app containers have ephemeral disks. Enable the Object Storage addon
in the project’s Addons tab on Pro or Business, then redeploy. EthioDeploy
injects `S3_ENDPOINT`, `S3_BUCKET`, `S3_REGION`, `S3_ACCESS_KEY_ID` and
`S3_SECRET_ACCESS_KEY`. The app selects the S3 media disk automatically when
`S3_BUCKET` is present. For another S3-compatible provider, supply the same
variables and set `MEDIA_DISK=s3`. AWS-style variable names are also supported.
Keep credentials in the deployment environment.

Listing images are served through the application from the selected disk, so
the bucket can remain private. Identity documents use a separate prefix on the
same disk. Local development defaults to the public disk for images and the
local disk for documents.

After enabling storage, run `php artisan media:check --keep` in the deployed
environment. Save the printed key, redeploy, then run
`php artisan media:check --verify=media-check/KEY.txt` with that key. This checks
that the object survived a deployment. Run `php artisan media:check` for a
temporary write/read check.

Existing local files are not copied automatically. Copy any surviving files
to the bucket using their existing `listings/` or `identity-docs/` keys before
discarding the old disk. Files already lost from the container must be uploaded
again. Existing listing URLs are normalized to the application’s image route
when they contain a local `storage/listings/` path.

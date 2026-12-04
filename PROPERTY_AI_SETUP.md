# Property AI verification setup

Laravel now sends stay submissions to the existing n8n **Property AI Verification** webhook. The workflow responds immediately; its later approved/rejected report is applied through `PATCH /api/properties/{listing}/review`.

## Laravel environment

Set these values in the deployment environment (never commit secrets):

- `PROPERTY_AI_WEBHOOK_URL`: the existing workflow's production POST webhook URL.
- `PROPERTY_AI_CALLBACK_SECRET`: a long random secret shared with the n8n webhook and callback credential.
- `PROPERTY_AI_TIMEOUT`: optional request timeout in seconds (default 30).
- `APP_URL`: the publicly reachable HTTPS backend base URL. Uploaded image URLs must also be reachable by n8n/Anthropic.

## Existing n8n workflow configuration

Keep and configure the existing workflow; do not create a replacement. Set its Anthropic Header Auth credential (`x-api-key`), and configure a backend Header Auth credential using header `X-Property-AI-Key` and the exact `PROPERTY_AI_CALLBACK_SECRET` value. Apply that backend credential to the webhook authentication and both callback nodes. Set each backend node URL to `https://<backend-host>/api/properties/{{$json.property.property_id}}/review`. Configure SMTP only if host email notifications are desired.

The webhook expects a JSON body with `property_id`, `request_id` (a UUID), `host_email`, `title`, `description`, `city`, `address`, `price`, `bedrooms`, `bathrooms`, `area_m2`, `property_type`, `amenities`, and an `images` array (at least five publicly reachable images). Configure the existing workflow to echo that exact `request_id` in its callback JSON alongside `status` and `report`. Laravel accepts a callback only while that ID is the listing's current pending request, then consumes the ID so duplicate and delayed callbacks cannot change the decision. Laravel keeps stays in draft until the signed callback has a valid report. Rejected/error reports are returned to the owning host and content edits resubmit the listing.

## Database

Apply the additive migration with `php artisan migrate` after confirming the deployment's database credentials/target. It adds property details and verification status/report fields and does not rewrite existing rows. Existing stays without an approved AI report remain stored but are excluded from public results.

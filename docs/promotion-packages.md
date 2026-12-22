# Promotion packages

Hosts can open a product in the host dashboard and select Promotion packages. A weekly package sends once. A four-week package sends on the selected weekday each week. Days use Africa/Cairo time. Packages start on the next selected day after an administrator approves a verified payment. If approval happens on the selected day, sending can begin that day.

Customers opt in under Settings by selecting product categories. Only matching opted-in accounts receive messages. Each email includes an unsubscribe link. The host does not receive their own promotion. A missed weekday is skipped, and failed deliveries can be retried during the selected day. The delivery log prevents resending completed deliveries on normal retries.

## Deployment

Run `php artisan migrate --force` after deploying. Set `APP_URL` to the public backend URL and `FRONTEND_URL` to the public frontend URL so email links work.

Configure a real Laravel mail transport with `MAIL_MAILER`, its corresponding credentials and a valid `MAIL_FROM_ADDRESS`. Log and array mailers cannot deliver promotions. Set `PROMOTION_AI_API_KEY` for the configured OpenAI-compatible chat completions endpoint. Optionally change `PROMOTION_AI_MODEL` and `PROMOTION_AI_URL`.

Run `php artisan schedule:run` every minute on a single scheduler instance, or run `php artisan schedule:work` as a supervised process. The promotion task runs hourly and retries failures on the same day. Use a shared cache for scheduler locks if running multiple instances. Verify that your hosting platform supports a scheduled or continuously running process.

The default prices are 500 EGP for one week and 1,500 EGP for four weeks. Change them with `PROMOTION_WEEKLY_PRICE` and `PROMOTION_MONTHLY_PRICE` before accepting payments. Existing requests retain their original price. Refresh Laravel's configuration cache after changing environment variables.

# Gym management

A single-gym Laravel application for memberships, payment records, renewals and reminders. It uses Blade and first-party CSS and JavaScript served from the public directory.

## Local setup

Use PHP 8.2 or newer, Composer, and SQLite or MySQL with the matching PDO extension. The existing XAMPP setup can use `C:\xampp\php\php.exe` in place of `php`.

1. Run `composer install`. Create `.env` from `.env.example` for a new installation, then run `php artisan key:generate` if the application has no key.
2. Set `APP_URL` and database settings in `.env`. For MySQL, create an empty database and set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. For SQLite, point `DB_DATABASE` to an existing SQLite file.
3. Run `php artisan migrate` and `php artisan storage:link`.
4. Run `php artisan gym:admin owner@example.com` and enter the requested password, or seed a development database using the instructions below.
5. Run `php artisan serve` and open http://127.0.0.1:8000. With Apache, use the Laravel `public` directory as the document root.

The application styles and scripts are ready to serve. The Laravel starter’s optional Vite pipeline remains available with `npm install` and `npm run build`.

### Development data

Set `APP_ENV=local` and supply a development-only `GYM_DEMO_PASSWORD` of at least 12 characters. Run `php artisan db:seed` and sign in as `owner@example.test` with that password. The seeder creates 36 synthetic members, sample payments and reminders, and four plans. It does not send messages. Use `php artisan test` to run PHPUnit against in-memory SQLite.

## Messaging

Set the preferred channel and schedule in Settings. Use country codes with member numbers for international messaging. Local ten-digit numbers without a plus sign use India’s country code. Positive reminder offsets are days before expiry, zero is the expiry date, and negative offsets are after expiry.

- **Manual WhatsApp.** Open the draft from the member profile or renewals table, then send it in WhatsApp. The draft remains pending in the application.
- **WhatsApp Cloud API.** Set `WHATSAPP_API_VERSION`, `WHATSAPP_PHONE_ID`, `WHATSAPP_TOKEN`, `WHATSAPP_APP_SECRET`, and `WHATSAPP_VERIFY_TOKEN`. Approve a template whose seven positional body parameters are member, gym, plan, expiry date, days remaining, amount and gym contact. Enter the approved template name and language in Settings. Subscribe the Meta app to the WhatsApp messages webhook at `https://your-host/webhooks/whatsapp`. The endpoint validates the verification token and signed callback body before updating delivery. [Meta WhatsApp Cloud API](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/)
- **Twilio SMS.** Set `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` and `TWILIO_FROM`. The application records acceptance from the Messages API. [Twilio Messages API](https://www.twilio.com/docs/messaging/api/message-resource)
- **Development mock.** Available in local and testing environments. Simulated acceptance creates a mock ID and does not contact a provider.

Set `QUEUE_CONNECTION=database` and supervise `php artisan queue:work --timeout=30`. Run `php artisan schedule:work` locally. In production run `php artisan schedule:run` every minute from the scheduler. `php artisan gym:reminders` runs one check. Rate-limited sends are retried with a delay. Check interrupted sends or reminders stuck in Processing against the provider before resending.

## Deployment

Set `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS application URL, and `SESSION_SECURE_COOKIE=true`. Keep environment credentials outside the document root and scope the database user to the application database. Configure SMTP and verify password reset email delivery. Back up the database and uploads before applying migrations. Run `php artisan migrate --force`, `php artisan optimize`, and `php artisan queue:restart` during deployment. Verify the scheduler and worker are running, and test provider acceptance and delivery using an opted-in recipient before enabling automated reminders.

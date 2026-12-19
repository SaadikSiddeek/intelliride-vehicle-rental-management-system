# IntelliRide customer communications

## Architecture

IntelliRide uses Laravel 13, Sanctum workspace accounts, React 19, MySQL, and Dompdf. The existing booking flow supports staff-created Draft / Confirmed bookings; there is no customer self-registration or booking request approval workflow. Customer identity records and workspace user accounts are separate.

CustomerCommunicationData reads authoritative booking, rental, return, payment and invoice records. CustomerCommunications registers an after-commit callback and records a unique event snapshot. DeliverCustomerCommunication runs on the communications queue. CustomerTransactionMail produces branded HTML and text email with the applicable PDF attachment. StaffPasswordResetMail and DeliverPasswordReset use the existing Laravel password broker for active workspace users.

No live SMS or email delivery is required for document generation or testing. Delivery is disabled by default.

## Lifecycle matrix

| Event key | Existing trigger | Required business state | Recipient | Document / QR |
| --- | --- | --- | --- | --- |
| booking_confirmed | BookingController::sendConfirmationSmsAfterCommit, called by saveBooking/changeStatus | Confirmed | Stored booking customer email | Booking confirmation PDF and QR |
| booking_cancelled | BookingController::changeStatus | Cancelled | Stored booking customer email | Email with verification link |
| rental_activated | RentalController::saveHandover | Active rental | Stored booking customer email | Active rental statement and QR |
| advance_received | BookingController::saveBooking | Advance actually inserted | Stored booking customer email | Advance receipt and QR |
| payment_received | FinanceController::savePayment | Approved invoice receipt inserted | Stored booking customer email | Receipt and QR |
| rental_completed | ReturnController::finalizeReturn | Completed rental and issued invoice | Stored booking customer email | Completion/final invoice and QR; outstanding balance shown |
| invoice_paid | ReturnController::finalizeReturn or FinanceController::savePayment | FinanceService reports Paid | Stored booking customer email | Final paid invoice and QR |
| refund_recorded | FinanceController::saveRefund | Authorized refund recorded | Stored booking customer email | Deposit refund receipt and QR |
| pickup_reminder | QueueCustomerReminders::handle | Confirmed, future pickup inside configured window | Stored booking customer email | Email, secure link |
| return_reminder | QueueCustomerReminders::handle | Active rental and future return inside configured window | Stored booking customer email | Email, secure link |
| overdue_reminder | QueueCustomerReminders::handle | Active rental and overdue | Stored booking customer email | Email, secure link |
| Workspace password reset | PasswordResetController::requestLink | Active workspace account, broker throttle | Account's recorded email | Short-lived password reset link |

Draft bookings are internal records, not customer requests. Creating a customer record does not establish an account and does not send a welcome email. The existing signup endpoint remains disabled. Booking cancellation does not assert or initiate a refund.

Record creation is after commit. Event keys are unique per business record and event type. Reminder occurrence is the relevant date and overdue time slot; maximum overdue count defaults to three. Delivery checks eligibility again at processing time. The application records accepted responses, not confirmed inbox delivery. Preparation-only failures can be retried up to three times; ambiguous transport failures or interrupted processing are marked uncertain and are not automatically resent. Staff may send a new private access link, subject to a ten-minute per-document cooldown, without resending the original transaction email.

## Documents and verification

- Document snapshots are encrypted with the Laravel application key. They contain the relevant financial amounts, customer and vehicle details, captured branding and a bounded local photo. No raw NIC/licence scans are attached.
- CustomerDocumentService generates portrait A4 PDFs with Dompdf and Endroid's PNG QR writer. Remote PDF resources and PDF PHP/JavaScript execution are disabled.
- The first issued PDF is saved privately and its checksum and encrypted original bytes are retained in MySQL. A web or worker instance can reconstruct the identical PDF if its local cached copy is absent. Keep the same APP_KEY, database and configuration on the web and queue services.
- Each public verification URL contains a 256-bit random token. Its SHA-256 digest is used for lookup. The token expires after COMMUNICATIONS_VERIFICATION_DAYS (365 default). Public details contain only the reference, document title, issue date, vehicle name and status.
- A separate one-hour private access bearer token is sent to the recorded customer email. The link puts the secret in the URL fragment; React removes it from the address bar and submits it in an authorization header. The server checks the token, expiry, active customer and booking ownership on every private request. A new link can be requested for an active verification URL. Staff can revoke the public and private token together.
- Customer PDF downloads are scoped to the booking and customer. Identity documents are downloaded directly from the existing private customer_documents disk after matching their customer ID, never through the public QR.
- The staff history is accessible to administrators with booking, invoice and customer view permissions in the existing branch scope. It supports document downloads, public link copying, audited access-link requests, retry of safe preparation failures and revocation.
- The staff generation form can reconstruct available documents from a selected booking's existing records without emailing anyone; historical documents that were never captured use the current authoritative records. Existing issued snapshots are retained, and a canceled or converted booking is not reconstructed as a newly confirmed booking.
- The existing landscape staff invoice output remains available and unchanged.

The new customer_communications_tb table stores event ID, encrypted recipient/snapshot/token/PDF bytes, booking/customer references, unique idempotency and verification indexes, expiry/revocation, delivery state and sanitized reason. No old notification history is replaced. PDF files are maintained as a private cache under storage/app/private/customer-communications; database backups retain exact PDF bytes. Back up the application key separately and protect it.

## Environment and deployment

Example production environment, using Resend's HTTPS transport:

    APP_ENV=production
    COMMUNICATIONS_EMAIL_ENABLED=true
    COMMUNICATIONS_FRONTEND_URL=https://your-frontend-domain
    COMMUNICATIONS_VERIFICATION_DAYS=365
    COMMUNICATIONS_PICKUP_HOURS=24
    COMMUNICATIONS_RETURN_HOURS=24
    COMMUNICATIONS_OVERDUE_HOURS=24
    COMMUNICATIONS_MAX_OVERDUE_REMINDERS=3
    QUEUE_CONNECTION=database
    DB_QUEUE_RETRY_AFTER=120
    CACHE_STORE=database
    MAIL_MAILER=resend
    RESEND_API_KEY=<secret>
    MAIL_FROM_ADDRESS=<verified sender>
    MAIL_FROM_NAME=IntelliRide

For Gmail, Brevo or Resend SMTP, use MAIL_MAILER=smtp, the provider's SMTP host/port/login/password, MAIL_SCHEME=smtp for STARTTLS or smtps for implicit TLS, MAIL_REQUIRE_TLS=true and MAIL_TIMEOUT=20. Brevo uses smtp-relay.brevo.com and SMTP credentials. Resend HTTPS needs RESEND_API_KEY and the installed resend/resend-php package. On Render free, Gmail SMTP on port 587 or 465 is unavailable; use an HTTPS provider. Standard SMTP ports are blocked by the communication readiness check on Render unless COMMUNICATIONS_RESTRICT_SMTP=false is explicitly set for compatible paid infrastructure. Missing provider configuration leaves opted-in new events pending with mail_configuration_pending, and the scheduler can process them after credentials are supplied. The application does not alter your current mail credentials. Verify the provider's sender/domain before enabling delivery.

- [Railway outbound email restrictions](https://docs.railway.com/networking/outbound-networking) (SMTP requires Pro; use HTTPS on lower plans).
- [Render outbound ports](https://render.com/docs/outbound-connections) (free web services restrict standard SMTP ports).
- [Brevo SMTP configuration](https://help.brevo.com/hc/en-us/articles/7924908994450-Send-transactional-emails-using-Brevo-SMTP).
- [Resend SMTP configuration](https://resend.com/changelog/smtp-service).

### Commands

From backend-api:

    composer install --no-interaction
    php artisan migrate
    php artisan config:clear
    php artisan queue:work database --queue=communications --timeout=90 --tries=3 --memory=256
    php artisan schedule:work

The Render Docker image starts Apache, a supervised communications queue worker (when enabled), and the scheduler after migrations. Leave Render Docker Command empty to use the image startup. Importantly, the processes share the free web instance and stop when it sleeps. For reliable reminders and queue processing outside web traffic, use an always-on worker and scheduler. Keep the same database, APP_KEY, URL and mail settings on each service. A shared database cache is required for scheduler overlap protection. If other application jobs exist on the default queue, supervise their worker separately. Configure persistent web storage for the existing vehicle and identity documents. The communication PDFs have encrypted MySQL backing, so their cached copies need not share a volume with the worker. For a production Docker deploy, the image includes GD, PHP's PDF memory allowance and Composer packages. Build and deploy the React frontend with npm run build and SPA route rewrites.

For safe local tests leave COMMUNICATIONS_EMAIL_ENABLED=false and SMS_ENABLED=false. The test base disables delivery, sets the mailer to array and installs a Mail fake. Run:

    php -d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=512M vendor/bin/pest --do-not-cache-result

The SQLite extension flags are for this Windows environment; omit them where SQLite is already loaded. The dedicated suite is tests/Feature/CustomerCommunicationsTest.php. For browser QA, use only an isolated MySQL schema, disabled outbound delivery and the existing frontend/tests/e2e/customer-communications.mjs test.

## Operational limits

Provider acceptance is not inbox delivery. No provider webhook for delivery or bounce tracking has been configured; real delivery depends on the configured provider and worker. An SMTP/API timeout is an uncertain outcome and requires operator review before any new send. A process crash between commit and the after-commit registration can leave a historical event missing; the staff generation action can recover eligible documents without a retroactive email. Existing customer account self-registration and public booking requests are unavailable under current business rules. Customer-specific access is email possession-based, not a separate customer login account.

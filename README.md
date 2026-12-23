# Ambo University — Student-to-Teacher Complaint Management System (Ambo CMS)

![HTML5](https://img.shields.io/badge/-HTML5-E34F26?style=for-the-badge&logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/-CSS3-1572B6?style=for-the-badge&logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/-JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)
![PHP](https://img.shields.io/badge/-PHP%208-777BB4?style=for-the-badge&logo=php&logoColor=white)
![Supabase](https://img.shields.io/badge/-Supabase%20%28PostgreSQL%29-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)
![Vercel](https://img.shields.io/badge/-Vercel-000000?style=for-the-badge&logo=vercel&logoColor=white)
![Ambo University](https://img.shields.io/badge/-Ambo%20University-10B981?style=for-the-badge)

A full-stack **Student-to-Teacher Complaint Management System** built for **Ambo University** to submit, route, track, and resolve academic and disciplinary complaints with role-based access control, SLA monitoring, tamper-evident audit logging, and multi-channel notifications.

---

## Key Features

### Dual-Track Institutional Workflow
* **Academic Track**: Covers grading, assessment, attendance, communication, teaching quality, and lab resources. Handled by the **Head of Department (HoD)** and routed to the named **Teacher** after triage. If a complaint names the department's own HoD, it is automatically routed to the **VPAA** to prevent conflicts of interest.
* **Disciplinary Track**: Routes serious misconduct complaints directly to the **Disciplinary Committee (DC)**, with **Gender Office** read-only visibility on gender-related cases, council resolution recording, and **President** decree endorsement.
* **Random Case References**: New cases receive unguessable Crockford Base32 references (e.g., `AMB-7K3Q-X9PD`) so students can track status without exposing sequential IDs.
* **Related Case Linking**: Staff can link companion cases to a primary case and propagate eligible workflow actions across them.
* **Tamper-Evident Audit Trail**: Every state change is recorded with SHA-256 hash chaining (`config/Crypto.php`, `src/Security/AuditLogger.php`).

### User Roles & Portals
* **Student** (`student_dashboard.html`, `submit_complaint.html`, `my_complaints.html`): Submit complaints with automatic department selection and evidence uploads, edit while pending, track live progress, appeal decisions, and view submission guidelines.
* **Teacher** (`teacher_dashboard.html`, `teacher_respond.html`): View assigned academic cases once forwarded by the HoD, submit formal responses, and view redacted summaries of decided disciplinary decrees that name them.
* **Head of Department (HoD)** (`admin_dashboard.html`, `admin_all_complaints.html`, `admin_assign.html`, `admin_confirm.html`, `admin_escalate.html`): Triage academic complaints, assign teachers, endorse/decline outcomes, request revisions, mark false complaints, and refer severe cases to the Disciplinary Committee.
* **VPAA**: Academic authority handling institution-wide academic cases and complaints that name a department's HoD.
* **Disciplinary Committee (DC)** (`committee_dashboard.html`, `committee_complaint_details.html`, `committee_decision.html`, `council_resolution.html`): Manage escalated dossiers, schedule hearings, record recommendations, and log council resolutions.
* **Gender Office**: Read-only oversight for disciplinary cases flagged as gender-related.
* **President**: Institution-wide oversight to endorse decrees, remand cases for a new hearing, and adjudicate appeals.
* **System Administrator** (`sysadmin_dashboard.html`, `roster.html`, `student_conduct.html`): Manage user accounts, activation codes/temporary passwords, role requests, system settings, course rosters, and student conduct warnings.

### Authentication & Notifications
* **Self-Service Account Security**: Account activation, forced first-login password change, change password, forgot/reset password tokens, and profile email preferences (`endpoints/auth/*`).
* **Email Notifications (Gmail SMTP)**: Sends submission confirmations, status updates, and final decisions via SMTP (`src/Mail/SmtpMailer.php`, `src/Notifications/EmailChannel.php`). Supports `MAIL_DRIVER=log` for dry runs.
* **Telegram Bot Notifications**: Integrates with `@AmboCMSBot` via webhook (`endpoints/telegram/webhook.php`) or local polling (`scripts/telegram_poll.php`).
* **Evidence Storage**: Signed upload and download URLs backed by Supabase Storage (`complaint-evidence` bucket, 5 MB max for PDF, JPEG, PNG, DOC, DOCX).
* **PWA Support**: Includes `manifest.json` and `sw.js` for installable offline-capable access.

---

## Project Structure

```text
CMS_PHP/
├── api/
│   └── index.php                        # Single API entry point (routed via vercel.json)
├── endpoints/
│   ├── health.php                       # API health check
│   ├── admin/                           # Accounts, bootstrap, audit logs, role requests, settings
│   ├── attachments/                     # Signed upload/download URL endpoints
│   ├── auth/                            # Login, refresh, activate, password reset/change
│   ├── complaints/                      # Create, list, update, track, transition, appeal, link, teacher decisions
│   ├── conduct/                         # Student conduct & warnings API
│   ├── cron/                            # Daily maintenance & SLA dispatch jobs
│   ├── notifications/                   # User notification preferences
│   ├── roster/                          # Course/faculty roster management
│   └── telegram/                        # Account linking & bot webhook
├── src/
│   ├── Admin/                           # Admin logs, role manager, settings
│   ├── Auth/                            # Account activation, directory, Supabase Auth admin
│   ├── Config/                          # Environment loader
│   ├── Database/                        # SupabaseDb (TLS PDO PostgreSQL connection)
│   ├── Discipline/                      # Student conduct & warnings services
│   ├── Http/                            # HTTP client, endpoint helper, JSON responses
│   ├── Mail/                            # SMTP connection & mailer
│   ├── Notifications/                   # Dispatcher, renderer, Email & Telegram channels
│   ├── Roster/                          # Roster repository
│   ├── Security/                        # AccessPolicy, AuditLogger, AuthMiddleware, ClientAddress, JWT
│   ├── Storage/                         # Supabase Storage client
│   └── Workflow/                        # ComplaintStateMachine, ComplaintRepository, CouncilResolution
├── config/
│   ├── constants.php                    # System constants, statuses, SLA hours, upload limits
│   └── Crypto.php                       # Hashing & tamper-evident audit chain helpers
├── supabase/
│   ├── migrations/                      # PostgreSQL migrations (001–020)
│   └── seed.sql                         # Canonical seed dataset
├── scripts/
│   ├── local_router.php                 # Local PHP dev server router (mirrors vercel.json)
│   ├── telegram_poll.php                # Local Telegram bot long-polling helper
│   ├── send_test_email.php              # SMTP verification script
│   └── build_auth_email_templates.php   # Generates auth email templates
├── tests/
│   └── run_tests.php                    # Automated PHP backend test suite
├── assets/                              # Stylesheets, JS app logic, icons, images
├── docs/                                # Policy, milestone reports, email templates, workflow docs
├── *.html                               # Role portals, landing page, login, tracking, dashboards
├── manifest.json                        # PWA manifest
├── sw.js                                # Service worker
├── vercel.json                          # Vercel PHP runtime, static builds, routes, and cron config
└── .env.example                         # Environment variable template
```

---

## Local Development

### Full Stack (PHP API + Static Frontend)
Run PHP's built-in server with the local router (mirrors `vercel.json` and blocks direct access to internal folders such as `src/`, `endpoints/`, `config/`, and `.env`):

```bash
php -S localhost:8000 scripts/local_router.php
```

### Static Preview Only
```bash
python -m http.server 8055 --bind 127.0.0.1
```

---

## Deployment (Vercel + Supabase)

1. **Database & Storage (Supabase)**:
   * Apply migrations `001_initial_schema.sql` through `020_password_reset_tokens.sql` in `supabase/migrations/` in order, then load `supabase/seed.sql`.
   * Set the following environment variables in `.env` (local) or **Vercel → Settings → Environment Variables** (production) — see `.env.example` for the full template:
     * `APP_ENV`, `APP_URL`, `CRON_SECRET`, `DEMO_AUTH_SECRET`
     * `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_SERVICE_ROLE_KEY`, `SUPABASE_DB_URL` (Session Pooler DSN), `SUPABASE_JWT_SECRET`, `SUPABASE_STORAGE_BUCKET`
2. **Email (Gmail SMTP)**:
   * Set `MAIL_DRIVER=gmail`, `MAIL_FROM_NAME`, `SMTP_USERNAME`, and `SMTP_PASSWORD` (16-character Google App Password).
   * For local testing without sending real emails, set `MAIL_DRIVER=log`.
3. **Telegram (`@AmboCMSBot`)**:
   * Create a bot with `@BotFather`, set `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, and `TELEGRAM_WEBHOOK_SECRET`, and register `https://<your-app>.vercel.app/api/telegram/webhook.php`.
   * For local development without a public HTTPS URL, run `php scripts/telegram_poll.php`.
4. **Scheduled Jobs**:
   * `vercel.json` configures a daily maintenance cron at `/api/cron/daily_maintenance.php` (`0 6 * * *`), protected by `CRON_SECRET`.

---

## Running Tests

```bash
php tests/run_tests.php
```

---

## License & Acknowledgments

Developed for **Ambo University** Institute of Technology (IoT) academic coursework and project implementation.

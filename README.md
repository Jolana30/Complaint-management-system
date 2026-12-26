<div align="center">

<img src="assets/images/logo.png" alt="Ambo University Logo" width="110" />

# Ambo University CMS

**Student-to-Teacher Complaint Management System**

A full-stack academic & disciplinary grievance platform built for **Ambo University** — featuring dual-track routing, tamper-evident SHA-256 audit logging, role-based access control, SLA tracking, and real-time Email & Telegram notifications.

<br />

[![Live Demo](https://img.shields.io/badge/LIVE-ambo--cms.vercel.app-10B981?style=for-the-badge&logo=vercel&logoColor=white)](https://ambo-cms.vercel.app)
[![PHP 8](https://img.shields.io/badge/PHP-8.x-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![Supabase](https://img.shields.io/badge/Supabase-PostgreSQL-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)](https://supabase.com/)
[![PWA Ready](https://img.shields.io/badge/PWA-Ready-5A0FC8?style=for-the-badge&logo=pwa&logoColor=white)](#-highlights)

![HTML5](https://img.shields.io/badge/HTML5-E34F26?style=flat-square&logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?style=flat-square&logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=flat-square&logo=javascript&logoColor=black)
![Telegram Bot](https://img.shields.io/badge/Telegram-%40AmboCMSBot-26A5E4?style=flat-square&logo=telegram&logoColor=white)
![Gmail SMTP](https://img.shields.io/badge/Email-Gmail%20SMTP-EA4335?style=flat-square&logo=gmail&logoColor=white)

<br />

[Highlights](#-highlights) • [Workflow](#-dual-track-workflow) • [Roles](#-roles--portals) • [Security](#-security--engineering) • [Quick Start](#-quick-start) • [Deploy](#-deployment)

</div>

---

## ✨ Highlights

<table>
  <tr>
    <td width="50%">
      <h3>⚖️ Dual-Track Routing</h3>
      Separates <b>Academic</b> issues (grading, attendance, teaching) from <b>Disciplinary</b> misconduct cases so sensitive complaints go straight to the Disciplinary Committee — never the accused instructor.
    </td>
    <td width="50%">
      <h3>🔗 Tamper-Evident Audit Chain</h3>
      Every status change is sealed with a <b>SHA-256 hash chain</b> (<code>config/Crypto.php</code>, <code>AuditLogger.php</code>), turning the case timeline into an auditable institutional record.
    </td>
  </tr>
  <tr>
    <td width="50%">
      <h3>🎟️ Unguessable Case Tracking</h3>
      New cases receive random Crockford Base32 references like <code>AMB-7K3Q-X9PD</code> (~1.1 trillion combinations) — students can check live progress without exposing sequential IDs.
    </td>
    <td width="50%">
      <h3>🔔 Multi-Channel Notifications</h3>
      Dispatches submission confirmations, status updates, and final decisions over <b>Gmail SMTP</b> and <b>Telegram</b> (<code>@AmboCMSBot</code>), with a dry-run <code>MAIL_DRIVER=log</code> mode for local dev.
    </td>
  </tr>
  <tr>
    <td width="50%">
      <h3>🛡️ Conflict-of-Interest Guard</h3>
      Nobody handles a complaint about themselves. If a student names a department's own <b>HoD</b>, routing automatically shifts to the <b>VPAA</b> for independent review.
    </td>
    <td width="50%">
      <h3>📎 Secure Evidence & PWA</h3>
      Evidence files (PDF, JPG, PNG, DOC/DOCX up to 5 MB) use <b>signed Supabase Storage URLs</b>. Includes <code>manifest.json</code> and <code>sw.js</code> for installable, offline-capable access.
    </td>
  </tr>
</table>

---

## 🧭 Dual-Track Workflow

```mermaid
flowchart LR
    S(["🎓 Student Submits<br/>Case (AMB-XXXX-XXXX)"])

    S -->|Academic| CHECK{"Names the HoD?"}
    CHECK -->|No| HOD["🏛️ Head of Department<br/>Triage & Assign"]
    CHECK -->|Yes| VPAA["🎓 VPAA<br/>Independent Review"]
    HOD --> T["👨‍🏫 Assigned Teacher<br/>Formal Response"]
    VPAA --> T
    T --> CONFIRM["✅ Endorse / Request Revision<br/>or Appeal"]
    HOD -.->|Severe misconduct| DC

    S -->|Disciplinary| DC["⚖️ Disciplinary Committee<br/>Intake & Hearing"]
    DC -.->|If gender-related| GEN["👁️ Gender Office<br/>Read-Only Oversight"]
    DC --> COUNCIL["📜 Council Resolution"]
    COUNCIL --> PRES["👑 President<br/>Promulgate Decree / Remand"]
```

> **Bonus:** Staff can also **link related companion cases** to a primary case and propagate eligible workflow actions across them in one step.

---

## 👥 Roles & Portals

Every API read and transition is enforced centrally by [`src/Security/AccessPolicy.php`](src/Security/AccessPolicy.php).

| Role | Scope | Primary Portal | Key Capabilities |
| :--- | :--- | :--- | :--- |
| **Student** | Own cases | `student_dashboard.html`<br/>`submit_complaint.html` | Submit with auto-selected dept & evidence, edit while pending, track live status, appeal |
| **Teacher** | Assigned academic cases | `teacher_dashboard.html`<br/>`teacher_respond.html` | Respond after HoD handoff; view redacted summaries of decided disciplinary decrees naming them |
| **Head of Department** | Dept academic track | `admin_dashboard.html`<br/>`admin_assign.html` | Triage, assign teachers, endorse/decline, request revisions, mark false complaints, escalate to DC |
| **VPAA** | Institution academic track | `admin_dashboard.html` | Oversee academic cases and independently handle complaints naming a department's HoD |
| **Disciplinary Committee** | Disciplinary track | `committee_dashboard.html`<br/>`council_resolution.html` | Manage confidential dossiers, schedule hearings, recommend sanctions, record council resolutions |
| **Gender Office** | Gender-related cases | `committee_dashboard.html` | Read-only oversight on disciplinary complaints flagged as gender-related |
| **President** | Institution-wide | `council_resolution.html` | Endorse decrees, remand cases for a new hearing, adjudicate final appeals |
| **System Admin** | Platform & accounts | `sysadmin_dashboard.html`<br/>`roster.html` | Manage accounts, activation codes, temp passwords, role requests, rosters & student conduct |

---

## 🔐 Security & Engineering

- **Centralized RBAC** — `AccessPolicy::canView()` governs every complaint list, detail view, attachment, tracking call, and transition.
- **Self-Service Auth Lifecycle** — Account activation codes, forced first-login password change, password reset tokens, and email preferences (`endpoints/auth/*`).
- **Private Internal Paths** — `scripts/local_router.php` mirrors `vercel.json` and blocks direct static access to `.env`, `src/`, `endpoints/`, `config/`, `supabase/`, `scripts/`, and `tests/`.
- **Constant-Time Comparisons** — `hash_equals()` checks prevent empty/null identity collisions.
- **Automated Cron Protection** — Daily maintenance endpoint (`/api/cron/daily_maintenance.php`, `0 6 * * *`) is guarded by `CRON_SECRET`.
- **SLA Thresholds** — Critical **36h** · High **72h** · Medium **120h** · Low **240h** (defined in [`config/constants.php`](config/constants.php)).

---

## ⚡ Quick Start

### 1. Run Full Stack Locally (PHP API + Frontend)
```bash
git clone https://github.com/Jolana30/Complaint-management-system.git
cd Complaint-management-system
cp .env.example .env

php -S localhost:8000 scripts/local_router.php
```
Open **`http://localhost:8000`** — API routes are served automatically under `/api/*`.

### 2. Static UI Preview Only
```bash
python -m http.server 8055 --bind 127.0.0.1
```

### 3. Run Backend Tests
```bash
php tests/run_tests.php
```

---

## 🚀 Deployment

Configured out of the box for **Vercel (`vercel-php@0.8.0`) + Supabase (PostgreSQL)**.

<details>
<summary><b>1. Database & Storage (Supabase)</b></summary>
<br />

Apply migrations **`001_initial_schema.sql`** through **`020_password_reset_tokens.sql`** in `supabase/migrations/` in order, then load `supabase/seed.sql`.

Copy your **Session Pooler** DSN and keys into `.env` (local) or **Vercel → Settings → Environment Variables** (production):

| Variable | Purpose |
| :--- | :--- |
| `APP_ENV`, `APP_URL`, `CRON_SECRET`, `DEMO_AUTH_SECRET` | App mode, public URL, cron & auth secrets |
| `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_SERVICE_ROLE_KEY` | Supabase project API keys |
| `SUPABASE_DB_URL` | PostgreSQL **Session Pooler** DSN |
| `SUPABASE_JWT_SECRET` | JWT verification secret |
| `SUPABASE_STORAGE_BUCKET` | Evidence bucket (default: `complaint-evidence`) |

</details>

<details>
<summary><b>2. Email Notifications (Gmail SMTP)</b></summary>
<br />

```env
MAIL_DRIVER=gmail
MAIL_FROM_NAME="Ambo University Complaints"
SMTP_USERNAME=your-account@gmail.com
SMTP_PASSWORD=your-16-char-app-password
```
> Use `MAIL_DRIVER=log` locally to record emails without sending them. Test SMTP delivery anytime with `php scripts/send_test_email.php`.

</details>

<details>
<summary><b>3. Telegram Bot (@AmboCMSBot)</b></summary>
<br />

1. Create a bot with `@BotFather` and set `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, and `TELEGRAM_WEBHOOK_SECRET`.
2. Register your webhook: `https://<your-app>.vercel.app/api/telegram/webhook.php`.
3. For local dev without HTTPS, run:
   ```bash
   php scripts/telegram_poll.php
   ```

</details>

<details>
<summary><b>4. Project Structure</b></summary>
<br />

```text
CMS_PHP/
├── api/index.php                   # Single API entry point (vercel.json target)
├── endpoints/
│   ├── health.php                  # Health check
│   ├── admin/                      # Accounts, bootstrap, audit logs, role requests, settings
│   ├── attachments/                # Signed upload/download URLs
│   ├── auth/                       # Login, refresh, activate, change/forgot/reset password
│   ├── complaints/                 # Create, list, update, track, transition, appeal, link, teacher decisions
│   ├── conduct/                    # Student conduct & warnings API
│   ├── cron/                       # Daily maintenance & SLA dispatch jobs
│   ├── notifications/              # Notification preferences
│   ├── roster/                     # Course & faculty roster management
│   └── telegram/                   # Account linking & bot webhook
├── src/
│   ├── Admin/                      # Admin logs, role manager, settings
│   ├── Auth/                       # Activation, directory, Supabase Auth admin
│   ├── Config/                     # Env loader
│   ├── Database/                   # SupabaseDb (TLS PDO PostgreSQL)
│   ├── Discipline/                 # Student conduct & warnings
│   ├── Http/                       # HTTP client, endpoint helper, JSON responses
│   ├── Mail/                       # SMTP connection & mailer
│   ├── Notifications/              # Dispatcher, renderer, Email & Telegram channels
│   ├── Roster/                     # Roster repository
│   ├── Security/                   # AccessPolicy, AuditLogger, AuthMiddleware, JWT
│   ├── Storage/                    # Supabase Storage client
│   └── Workflow/                   # ComplaintStateMachine, Repository, CouncilResolution
├── config/
│   ├── constants.php               # Roles, statuses, SLA hours, upload limits
│   └── Crypto.php                  # Hashing & tamper-evident audit chain
├── supabase/
│   ├── migrations/                 # PostgreSQL migrations (001–020)
│   └── seed.sql                    # Canonical seed dataset
├── scripts/                        # local_router.php, telegram_poll.php, email test & templates
├── tests/run_tests.php             # Automated PHP backend test suite
├── assets/                         # CSS, vanilla JS, images, PWA icons
├── docs/                           # Institutional policy, reports & email templates
├── *.html                          # Role portals, landing page, login & live tracking UI
├── manifest.json & sw.js           # PWA manifest & service worker
├── vercel.json                     # Vercel PHP runtime, static builds, routes & cron
└── .env.example                    # Environment variable template
```

</details>

---

<div align="center">

Built for **Ambo University** — Institute of Technology (IoT)

*Structured accountability. Transparent resolution.*

</div>

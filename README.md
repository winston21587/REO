<p align="center">
  <img src="public/images/reoc-nobg.png" alt="WMSU Research Ethics Office Logo" width="140">
</p>

<h1 align="center">WMSU Research Ethics Office (REO) Portal</h1>

<p align="center">
  A unified ethics review and protocol management portal for <strong>Western Mindanao State University</strong> — covering offline-resilient submission, intake triage, SOP 4.3 blind peer review, delta revisions, formal recommendation letters, and clearance certification.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Tailwind_CSS-4.x-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4">
  <img src="https://img.shields.io/badge/Alpine.js-3.x-8BC0D0?style=flat-square&logo=alpine.js&logoColor=black" alt="Alpine.js">
  <img src="https://img.shields.io/badge/Vite-7.x-646CFF?style=flat-square&logo=vite&logoColor=white" alt="Vite 7">
  <img src="https://img.shields.io/badge/Storage-Cloudflare_R2_%7C_Private_Disk-F38020?style=flat-square&logo=cloudflare&logoColor=white" alt="Cloudflare R2">
  <img src="https://img.shields.io/badge/Tests-29%20Passing-047857?style=flat-square" alt="Tests 29 Passing">
</p>

---

## Overview

The **WMSU REO Portal** replaces paper-heavy submissions and scattered email threads with a structured, auditable digital workflow aligned with Philippine Health Research Ethics Board (PHREB) standards and ISO 9001:2015 practices.

### Key Highlights
- **5-Role Governance with Separation of Duties** — `researcher`, `reviewer`, `admin` (REO Secretariat), `chair` (REO Chair / Signatory), and `super_admin`, enforced server-side via Laravel Policies.
- **Offline-Resilient & Auto-Batch Submissions** — Drafts and raw `File`/`Blob` payloads persist in IndexedDB (`reo_offline_v1`), resume automatically after reconnect with CSRF refresh, and support **Quick Batch Auto-Match Upload** (aligning `FR.002`, `FR.004`, `FR.005`, `FR.006`, Protocol, CV, OR, and Supplementary filenames to their slots).
- **Immutable Delta Revisions** — Every file update appends a new `protocol_documents` version (`supersedes_document_id`, `is_current`) without deleting prior rows or breaking reviewer remarks.
- **Private Storage (Cloudflare R2 + Local Fallback)** — Zero confidential files in `public/`. Uses presigned direct uploads and 5-minute signed URLs on Cloudflare R2 (`league/flysystem-aws-s3-v3`), with zero-config `storage/app/private` fallback for local dev.
- **Built-in Offline Document Viewer** — Bundled **PDF.js** HiDPI `<canvas>` viewer (plain `.js` worker synced to `public/vendor/pdfjs/pdf.worker.min.js`), **docx-preview** Word renderer with bare-`&` XML sanitization fallback, and zoomable image preview with unobstructed fullscreen mode.
- **Authentic Template PDF Generation** — Uses `setasign/fpdi` + `tecnickcom/tcpdf` with precompiled read-only fonts (`resources/fonts/tcpdf/`) to generate Result-of-Review Recommendation Letters (Times New Roman matched to template), Cover Letters, and Exemption/Expedited/Full Board Clearance Certificates.
- **SOP 4.3 Blind Evaluation & Office-Claiming Policy** — Researchers only ever see `Reviewer 1 / Reviewer 2` (never reviewer PII or confidential evaluation sheets); blind reviewers cannot view researcher identity or restricted OR/CV docs; final Clearance Certificates and Cover Letters are restricted to Secretariat/Chair for printing while researchers receive an **Office Claiming Notice**.
- **Built-in Crash Reporting & Editable Weekly Schedule** — One-click error reporting (`ERR-YYYY-NNNN`) with sanitized server exception snapshots routed to the Super Admin Debug Inspector, plus a live homepage submission/revision schedule editable by Secretariat and Super Admin.
- **Hostinger Shared Hosting Ready** — Zero closure routes (`route:cache`, `config:cache`, `view:cache` clean), prebuilt Vite assets in `public/build/`, hardened `.htaccess`, and deployment guide in [`HOSTINGER_DEPLOY.md`](HOSTINGER_DEPLOY.md).

---

## Roles & Portals

| Role | Account Key | Responsibilities | Landing Route |
|---|---|---|---|
| **Researcher** | `researcher` | Offline-safe submission wizard, batch auto-match uploads, OR/CV corrections, delta revisions, anonymized reviewer feedback, office-claim notices | `/researcher/dashboard` |
| **REO Secretariat** | `admin` | Intake screening (requires **both** verified OR & CV before approval), hardcopy logging, additive reviewer dispatch with searchable picker, revision pre-check, pre-revision recommendation letters, meetings, analytics (CSV & `.docx`), weekly schedule | `/secretariat/intake` |
| **REO Chair** | `chair` | Review track classification (`Exempt` / `Expedited` / `Full Board`), side-by-side reviewer evaluations, editable synthesis notes, final ethical verdicts, recommendation letters (max 1 per round), Clearance Certificate & Cover Letter issuance | `/chair/desk` |
| **Reviewer** | `reviewer` | SOP 4.3 blind evaluation workspace, per-document auto-saving remarks, confidential evaluation sheet uploads, individual completion lock | `/reviewer/dashboard` |
| **Super Admin** | `super_admin` | Account provisioning, fee categories, document requirements, academic hierarchy, CMS & legal pages, audit logs, crash report inspector | `/super-admin/accounts` |

---

## Protocol Assessment Workflow

```mermaid
flowchart LR
    A["1. Researcher<br/>Online Submission"] --> B["2. Secretariat<br/>Intake, OR & CV Check"]
    B -->|Incomplete / Flagged| A2["Researcher Updates<br/>& Resubmits"]
    A2 --> B
    B -->|Complete & Hardcopy Logged| C["3. REO Chair<br/>Classify Track"]
    C -->|Exempt| E["4. Chair Verdict"]
    C -->|Expedited / Full Board| D["Peer Review<br/>(SOP 4.3 Blind)"]
    D --> E
    E -->|Modifications Required| R["Recommendation Letter<br/>→ Delta Revision → Pre-Check"]
    R -->|Re-Evaluate| D
    R -->|Fast-Track Minor| E
    E -->|Disapproved| X["Disapproved<br/>(Feedback Logged)"]
    E -->|Approved| F["5. Ethics Clearance<br/>(Claim at REO Office)"]
```

*(Note: After reviewers finish evaluating, the protocol moves to `Ready for Chair Decision`. Unanimous reviewer approvals proceed directly to Chair approval and the Clearance Certificate Studio without requiring a Recommendation Letter. When modifications are needed, Secretariat or Chair issues one Recommendation Letter for that review round before the researcher begins revisions.)*

---

## Technology Stack

| Layer | Technologies |
|---|---|
| **Backend** | PHP 8.2–8.4, Laravel 12, Eloquent ORM, Laravel Policies & FormRequests, Queued Mailables (`ShouldQueue`) |
| **Database** | MySQL 8 / MariaDB (production on Hostinger) · SQLite with WAL mode (local dev & tests) |
| **File Storage** | Cloudflare R2 (`league/flysystem-aws-s3-v3`) with presigned PUT/GET · Local private disk (`storage/app/private`) |
| **Frontend** | Blade Components, Tailwind CSS v4, Vite 7, Alpine.js 3 (`@alpinejs/collapse`), Chart.js 4 |
| **Document Viewing** | `pdfjs-dist` (bundled `.js` worker), `docx-preview`, `jszip` (bare-`&` XML sanitizer) |
| **Document Generation** | `setasign/fpdi`, `tecnickcom/tcpdf`, `phpoffice/phpword` (output escaping enabled) |
| **Optional AI Assist** | OpenRouter / Groq via Laravel `Http` client (`config('services.ai.*')`), locked to `admin` & `chair` |

---

## Project Structure

```text
app/
├── Enums/               # UserRole, ProtocolStatus, ReviewType, RevisionStatus, DocumentScope, OrStatus
├── Http/
│   ├── Controllers/     # Auth, Public, Uploads, Researcher, Reviewer, Secretariat, Chair, SuperAdmin
│   ├── Middleware/      # RoleMiddleware, EnsurePasswordChanged, RateLimitSubmissions, SecurityHeaders
│   └── Requests/        # Domain-specific FormRequest validation classes
├── Jobs/                # Queued workflow notification email job
├── Mail/                # OtpVerificationMail, AccountProvisionedMail, WorkflowStatusMail
├── Models/              # 27 PSR-4 models (Protocol, ProtocolRevision, ProtocolDocument, ErrorReport, OfficeSchedule, ...)
├── Policies/            # ProtocolPolicy, ProtocolDocumentPolicy, MeetingPolicy, UserManagementPolicy
└── Services/            # ProtocolStorageService, ResumableUploadService, ProtocolWorkflowService,
                         # DocumentGeneratorService, AiAssistantService, NotificationDispatcher
config/
├── reo.php              # Unified upload limits (25 MB/file, 150 MB total, 20 files), MIME maps, REO code prefix
├── filesystems.php      # private + r2 disks (no public_uploads)
└── services.php         # OpenRouter / Groq AI config
resources/
├── css/app.css          # Tailwind v4 design tokens & quiet tonal UI components
├── js/                  # app.js, offline-submission-engine.js, document-viewer-engine.js
├── fonts/tcpdf/         # Precompiled read-only TCPDF fonts
├── templates/           # Official PDF & DOCX templates
└── views/               # components/, public/, auth/, researcher/, reviewer/, secretariat/, chair/, super_admin/, errors/, emails/
routes/                  # web.php (requires auth, uploads, researcher, reviewer, secretariat, chair, super_admin — 0 closures)
```

---

## Local Setup

### Prerequisites
- PHP 8.2+ (with `pdo_mysql` or `pdo_sqlite`, `fileinfo`, `gd`, `mbstring`, `openssl`, `xml`, `zip`, `zlib`)
- Composer
- Node.js 22 LTS & npm (prebuilt assets are also committed in `public/build/`)

### Quick Start

```bash
git clone https://github.com/winston21587/REO.git
cd REO

composer install
npm install

cp .env.example .env
php artisan key:generate
php artisan storage:link

# Run migrations and seed sample accounts, academic hierarchy, categories, requirements, CMS & schedule
php artisan migrate:fresh --seed

# Build Vite assets (also syncs public/vendor/pdfjs/pdf.worker.min.js)
npm run build

# Start development server (or open http://reo.test if using Laravel Herd)
php artisan serve
```

> **Local Zero-Config Tip:** Set `DB_CONNECTION=sqlite`, `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=log`, and `FILESYSTEM_PROTOCOL_DISK=private` in `.env` to test every feature locally without MySQL, SMTP, or Cloudflare R2 (emails/OTPs print to `storage/logs/laravel.log`).

### Seeded Test Accounts (`Password123!`)

| Role | Email |
|---|---|
| **Researcher** | `researcher@reo.wmsu.edu.ph` |
| **REO Secretariat (`admin`)** | `secretariat@reo.wmsu.edu.ph` |
| **REO Chair (`chair`)** | `chair@reo.wmsu.edu.ph` |
| **Reviewer 1** | `reviewer1@reo.wmsu.edu.ph` |
| **Reviewer 2** | `reviewer2@reo.wmsu.edu.ph` |
| **Super Admin** | `superadmin@reo.wmsu.edu.ph` |

---

## Testing & Production Checks

```bash
# Run full PHPUnit feature suite (uses isolated in-memory SQLite)
php artisan test

# Verify Hostinger production caching parity
php artisan route:cache
php artisan config:cache
php artisan view:cache
php artisan optimize:clear
```

---

## Documentation

- **Hostinger Shared Hosting Deployment:** [`HOSTINGER_DEPLOY.md`](HOSTINGER_DEPLOY.md)
- **Android APK Porting Roadmap (Capacitor 7):** [`MOBILE_APK_PLAN.md`](MOBILE_APK_PLAN.md)
- **Environment Template:** [`.env.example`](.env.example)

---

## License

This project is licensed under the [MIT License](LICENSE).

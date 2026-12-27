# WMSU Research Ethics Office (REO) — Android APK Port Plan

> **Document Status**: Implementation-Ready Architectural Blueprint (Next Phase)
> **Target Product**: **WMSU REO Mobile** (`ph.edu.wmsu.reo`) — Official Android Companion & Full-Workflow APK for the Western Mindanao State University **Research Ethics Office (REO)**
> **Grounded Stack**: Laravel 12 (PHP 8.2–8.4 on Hostinger Shared/Business Hosting, MySQL 8 / MariaDB, Cron-only Queue/Scheduler) · Cloudflare R2 Private Storage + Local Private Disk Fallback · Tailwind CSS v4 + Vite 7 + Alpine.js · IndexedDB `reo_offline_v1` Resumable Upload Engine · 5-Role Governance (`researcher`, `reviewer`, `admin` Secretariat, `chair`, `super_admin`)

---

## Executive Summary & Mobile Feasibility Assessment

The modernized REO web portal already solves the hardest engineering problems of mobile academic workflows: a responsive **Academic Oversight Ledger** design system (`resources/css/app.css`), an IndexedDB-backed offline draft and resumable upload engine (`resources/js/offline-submission-engine.js`), idempotent `<2 KB` protocol commits (`Idempotency-Key`), Cloudflare R2 presigned uploads with 2 MB local chunk fallback (`routes/uploads.php`), and strict role-scoped policies.

Rather than rewriting five complex role portals and duplicating state-machine validation into a separate mobile codebase, the optimal strategy is **Option A: Capacitor 7 Native Android Wrapper + Mobile-First Web Portal + Targeted Laravel Sanctum & Native Plugin Bridges**. This approach achieves **90%+ code reuse**, ships a genuine signed `.apk` (installable via university sideload or Google Play), adds native camera capture for Official Receipts, self-hosted PDF.js + native document viewers, Firebase Cloud Messaging (FCM) push notifications, deep linking, and survives Android WebView edge cases cleanly on Hostinger Shared Hosting.

### Mobile Feasibility & Risk Index (MFRI)

| Dimension | Score (1–5) | REO Grounding |
| :--- | :---: | :--- |
| **Platform Clarity** | `5` | Android-only initial APK (`minSdk 24` / `compileSdk 35` / `targetSdk 35`), targeting Android 12–15 devices used by WMSU researchers and faculty. |
| **Accessibility Readiness** | `4` | Existing `44px` touch floor and focus rings in `resources/css/app.css`; upgraded to Android `48dp` minimum touch targets, `8dp` target spacing, and `200%` font-scale validation. |
| **Interaction Complexity** | `2` | Primarily linear wizards, ledgers, evaluation drawers, and document previews — zero complex canvas games or custom multi-touch physics. |
| **Performance Risk** | `2` | Server-rendered Blade + Alpine.js + paginated ledgers; primary hotspot is 25 MB PDF preview rendering (mitigated via lazy-paged PDF.js canvas + memory cleanup). |
| **Offline Dependence** | `2` | Draft metadata and binary file Blobs already persist in IndexedDB (`reo_offline_v1`) with exponential-backoff health probes (`GET /health`). |

```text
MFRI = (Platform Clarity [5] + Accessibility Readiness [4])
       − (Interaction Complexity [2] + Performance Risk [2] + Offline Dependence [2])
     = +3  (Moderate — Proceed with targeted performance, offline, & Android WebView UX validation)
```

### Mobile Design Commitment (Android-First Discipline)

1. **Default AI patterns explicitly rejected**: No full React Native/Flutter REST rewrite (unjustified maintenance tax for a 5-role academic portal), no `<iframe src="...pdf">` assumption inside Android WebView, no storing auth tokens in `localStorage`, and no gesture-only hidden actions without visible buttons.
2. **Context-specific focus**: Campus connectivity at WMSU fluctuates between Wi-Fi dead zones and 4G cellular; students commonly use 4 GB RAM mid-range Android phones (Xiaomi, Samsung Galaxy A-series, Realme, Oppo, Infinix, Tecno). Every screen must tolerate mid-upload drops, aggressive OEM dark-mode forcing, and sudden OS backgrounding.
3. **Android platform fidelity**: Mandatory Android 15 edge-to-edge safe-area insets, hardware/gesture Back-button stack navigation (including Android 14+ predictive back), Material touch-target floor (`48dp × 48dp`), contextual Android 13+ `POST_NOTIFICATIONS` permission prompts, native camera + SAF document pickers, and Android Share Sheet / native file handoff.
4. **Primary performance target**: Keep WebView heap under `250 MB` during multi-page 25 MB PDF inspection and prevent JS-thread stalls during Official Receipt photo compression and SHA-256 hashing.
5. **Unique REO architectural challenge**: Enforcing strict **SOP 4.3 Blind Evaluation** and `DocumentRequirement.is_downloadable_for_reviewer` locks inside Android (preventing confidential PDFs from leaking into `/Downloads` or push notification previews).

---

## 1. Strategy Recommendation & Trade-off Matrix

### Candidate Architectures

- **Option A (Recommended): Capacitor 7 Native Android Wrapper + Mobile-First REO Web App + Targeted Sanctum/Native Bridges**
  - Wraps the existing Laravel 12 + Tailwind v4 + Alpine.js portal inside an official Android Gradle project powered by **Capacitor 7** (`@capacitor/android`), loading the live HTTPS portal (`https://reo.wmsu.edu.ph`) with a Service Worker app-shell cache, local offline fallback (`offline.html`), bundled **PDF.js**, and a thin Vite-compiled native bridge (`resources/js/capacitor-bridge.js`) invoking native Kotlin/Capacitor plugins (Camera, Filesystem, File Opener, Push Notifications, Network, Secure Preferences, Status Bar, Keyboard, App lifecycle).
- **Option B: Separate Flutter or React Native Client + Full REST API**
  - Requires building a brand-new standalone REST API covering all 5 roles, 14 protocol statuses, blind evaluation filters, revision delta uploads, intake drawers, Chair synthesis/classification, plus duplicating all form validation, UI layouts, and offline upload orchestration in Dart/TypeScript.
- **Option C: Trusted Web Activity (TWA / Bubblewrap)**
  - Thin Chrome Custom Tab launcher packaged as an Android app that displays the PWA full-screen in the user's installed Chrome browser.

### Architecture Trade-off Matrix

| Evaluation Criterion | Option A: Capacitor 7 Hybrid Native APK *(Recommended)* | Option B: Flutter / React Native + Full REST API | Option C: Trusted Web Activity (TWA / Bubblewrap) |
| :--- | :--- | :--- | :--- |
| **Code Reuse of REO Portal** | **90%+** (reuses Blade views, Alpine components, `offline-submission-engine.js`, Policies, FormRequests, 14-state machine) | **~15%** (reuses DB/services only; must rebuild entire UI + complete REST API surface) | **98%** (pure web wrapper, zero native bridge) |
| **IndexedDB `reo_offline_v1` & Resumable Upload Engine Reuse** | **Direct reuse** (`reoSubmissionWizard`, `reoRevisionUploader`, R2 presigned PUT + 2 MB chunked fallback work intact) | **Full rewrite** required in SQLite/MMKV + Dio/background uploader | Direct reuse inside Chrome |
| **5-Role Maintenance Cost** | **Single codebase** — backend/Blade updates deploy instantly to Web + APK via Hostinger without rebuilding APK | **2×–3× cost** — every workflow or requirement matrix tweak requires backend API + mobile binary release | Single codebase |
| **Native Android Capabilities** | **Full native access**: CameraX/Camera, Filesystem, native `.docx`/`.pdf` File Opener, FCM Push, Keystore Encrypted Token Storage, Foreground Upload Service, Haptics, Back Stack | **Full native access** (highest UI control and 60/120fps native rendering) | **Severely limited**: Web Push only (unreliable on MIUI/ColorOS), no native File Opener, no Keystore token bridge, no foreground upload service |
| **PDF & `.docx` Viewing in App** | **Solved cleanly**: Bundled PDF.js `<canvas>` + `@capacitor-community/file-opener` respecting `can_download` policy | Native PDF viewer + native intent opener | Depends entirely on installed Chrome version (Chrome Android still downloads PDFs instead of inline `<iframe src>`) |
| **University Sideload APK Distribution** | **Native first-class `.apk`** — works offline/standalone on any Android 8–15 phone regardless of default browser | Native `.apk` | **Fragile for sideloading**: requires Chrome installed as default browser AND exact `assetlinks.json` SHA-256 match or shows an ugly browser URL bar |
| **Hostinger Shared Hosting Compatibility** | **100% compatible** — adds only 6 lightweight JSON endpoints + 1 cron-drained FCM job | Compatible, but increases PHP worker load with chatty SPA JSON requests | 100% compatible |
| **Estimated Time to Production APK** | **3–5 weeks** (Phases M1–M5) | **4–6 months** (API design + 5-role client + offline engine rewrite) | 1–2 weeks (but fails key UX/PDF/push/sideload requirements) |

### Why Option A Wins for REO

1. **Preserves REO's Hardest Engineering Asset**: `resources/js/offline-submission-engine.js` (2,356 lines) already implements IndexedDB `reo_offline_v1`, file extension/MIME validation synced with `config/reo.php`, SHA-256 verification, 2 MB chunk slicing, Cloudflare R2 presigned PUT, 419 CSRF auto-recovery, and idempotent submission commits. Option A reuses 100% of this battle-tested engine directly inside the APK.
2. **Instant Institutional Governance Updates**: Whenever Super Admin edits `DocumentRequirement` slots, `ResearchCategory` fees, or `ProtocolWorkflowService` rules on Hostinger, every installed APK immediately reflects the changes on next load—zero Play Store review delays or stale client schema drift.
3. **Real Native Capabilities Where Mobile Users Actually Feel Them**: Researchers snap crisp Official Receipt photos directly inside the submission/workspace flow (`@capacitor/camera`), receive reliable native FCM push alerts even when the app is killed, open `.docx` protocols in WPS/Word/Docs via native Android intents, and navigate naturally with Android's hardware back button and edge-to-edge layout.
4. **Zero Chrome Dependency for Campus Sideloading**: Many Philippine university students use Samsung Internet, Opera, or Mi Browser as their default browser; TWA breaks or degrades to an address-bar tab on those devices. Capacitor 7 ships a self-contained Android WebView shell with consistent behavior across OEMs.

### When Option B (Flutter / React Native) Would Make Sense Later

Re-evaluate a dedicated Flutter or React Native client **only if** REO's scope fundamentally expands in a future v3.0 roadmap to include:
- **Multi-day offline-first field ethics auditing** where reviewers evaluate 50+ protocols completely offline with bidirectional SQLite conflict resolution (CRDT/delta sync).
- **In-app PDF stylus markup / handwritten annotation** directly onto protocol manuscripts with sub-16ms gesture tracking.
- **Dedicated mobile engineering headcount** capable of maintaining separate Laravel API contracts, mobile release cycles, and iOS + Android App Store binaries concurrently.

> **Smart Future-Proofing**: Because Phase M2–M4 introduces versioned Laravel Sanctum mobile endpoints (`/api/mobile/*`) and clean `device_tokens` + `app-config` contracts, any future Option B client can adopt the exact same auth, push, and upload APIs (`routes/uploads.php`) without throwing away backend work.

---

## 2. Real-World Android WebView Gotchas Specific to REO (and Concrete Fixes)

Every gotcha below was identified directly against REO's current codebase (`resources/views/components/ui/document-viewer.blade.php`, `resources/js/app.js`, `resources/js/offline-submission-engine.js`, `app/Http/Middleware/SecurityHeaders.php`, `public/.htaccess`, `config/session.php`, and `app/Http/Controllers/Uploads/DocumentServeController.php`).

---

### Gotcha 1: PDF & Office Document Rendering in Android System WebView

**The Failure Mode in REO Today**:
`resources/views/components/ui/document-viewer.blade.php` (line 262) and `reoDocumentViewer()` in `resources/js/app.js` render PDFs inside `<iframe :src="iframeSrc">`. Unlike Desktop Chrome, **Android System WebView does NOT bundle Chrome's built-in PDF viewer plugin**. Pointing an `<iframe>` at `/documents/{document}/serve` (local stream) or a 5-minute Cloudflare R2 presigned GET URL renders a **blank white frame** or fires an unhandled download intent that fails silently. Furthermore, Reviewer documents with `DocumentRequirement.is_downloadable_for_reviewer = false` (`can_download === false`) must **never** be exported to the device's public Downloads folder.

**Concrete Fix (2-Tier In-App + Native Viewer Architecture)**:

1. **Tier 1 — Self-Hosted, Vite-Bundled PDF.js Canvas Viewer (All PDFs in APK & Mobile Web)**
   - Install `pdfjs-dist` (`^4.10+`) and copy `pdf.worker.min.mjs` into `public/vendor/pdfjs/` during `npm run build` (zero external CDN requests; works inside strict campus firewalls and offline).
   - Detect Android WebView / mobile touch browsers via `window.Capacitor?.isNativePlatform() || /Android/i.test(navigator.userAgent)`.
   - In `reoDocumentViewer()` (`resources/js/app.js`), when `previewKind === 'pdf'` on Android/APK, switch `previewKind` to `'pdfjs_canvas'` instead of rendering `<iframe>`:
     - Fetch `GET /documents/{document}/serve?meta=1` (`DocumentServeController::serve()` **already returns** `{ url, office_embed_url, preview_mode, is_signed_public_url, can_download }`!).
     - Pass `{ url: meta.url, withCredentials: !meta.is_signed_public_url, disableRange: false, disableStream: false }` to `pdfjsLib.getDocument(...)`.
     - Render **only the visible page + 1 adjacent page** onto `<canvas>` scaled to `Math.min(window.devicePixelRatio, 2)` (caps RAM under `120 MB` even on 25 MB manuscripts!).
     - Provide thumb-accessible `48dp` bottom toolbar controls: `Prev / Page X of N / Next`, `Fit Width`, `Zoom − / +`, and `Open Externally` (shown **strictly when `can_download === true`**).
     - **SOP 4.3 View-Only Protection**: When `can_download === false` (Reviewer view-only requirement), hide both `Download` and `Open Externally`, keep bytes exclusively in transient WebView memory, and optionally invoke Android `WindowManager.LayoutParams.FLAG_SECURE` via a lightweight Capacitor privacy plugin while viewing confidential blind-review dossiers.

2. **Tier 2 — Native Android Viewer Handoff for `.doc`/`.docx` & Downloadable PDFs/Certificates**
   - In R2 mode, `.docx` files can continue using `office_embed_url` (`view.officeapps.live.com`) when online, **with an instant fallback button "Open in Word / Docs"**.
   - In local private disk mode (`FILESYSTEM_PROTOCOL_DISK=private`)—where Microsoft Office Online cannot reach private authenticated streams—and for downloading official Clearance Certificates / Recommendation Letters:
     - Download binary bytes via authenticated `fetch(downloadUrl, { credentials: 'include' })` (or presigned R2 URL), convert to Base64 chunks (or use `@capacitor/filesystem` `Filesystem.downloadFile()` directly from the R2 presigned URL to avoid JS memory spikes on 25 MB files!), write to app-private `Directory.Cache` (`reo_docs/{document_id}_{safe_filename}`), and invoke:
       ```ts
       import { FileOpener } from '@capacitor-community/file-opener';

       await FileOpener.open({
           filePath: cachedFileUri,
           contentType: doc.mime_type, // e.g., application/vnd.openxmlformats-officedocument.wordprocessingml.document
           openWithDefault: true,
       });
       ```
     - Purge `Directory.Cache/reo_docs/` automatically on `App.addListener('appStateChange')` / logout so sensitive ethics manuscripts do not linger on shared devices.
     - For Researcher-owned Clearance Certificates & Recommendation Letters, also expose `@capacitor/share` (`Share.share({ title, files: [cachedFileUri] })`) so researchers can save to Google Drive or send to their adviser directly from Android's native Share Sheet.

---

### Gotcha 2: Authentication, Cookies, Origin Model & CSRF Resilience in APK

**The Failure Mode in REO Today**:
- `config/session.php` sets `lifetime = 120` minutes and `same_site = 'lax'`. In a mobile APK, researchers expect to stay signed in across days—getting logged out after 2 hours breaks push-notification deep links and mid-draft sessions.
- Android WebView flushes cookies to SQLite asynchronously (~30 seconds). If a user logs in and swipes the app away immediately, Android discards the `laravel-session` cookie.
- When an APK suspends in background for >2 hours and resumes, the DOM's `<meta name="csrf-token">` is stale, triggering `419 Page Expired` on Blade `<form>` submits and AJAX calls.
- If any bundled local Capacitor asset (`https://localhost` via `androidScheme: 'https'`) calls `https://reo.wmsu.edu.ph`, default `SameSite=Lax` strips cookies on cross-origin `POST`/`PUT` requests.

**Concrete Fix (Hybrid Origin + Sanctum Silent Session Bridge + CSRF Auto-Refresh)**:

1. **Canonical Capacitor Origin Strategy**:
   - Configure `capacitor.config.ts` with:
     ```ts
     server: {
         url: 'https://reo.wmsu.edu.ph',
         androidScheme: 'https',
         errorPath: 'offline.html',
         allowNavigation: ['reo.wmsu.edu.ph'],
     }
     ```
   - **Why `androidScheme: 'https'` (never `http` or custom non-standard schemes)**:
     - On Android, `androidScheme: 'https'` assigns bundled local assets the secure origin `https://localhost`, unlocking `crypto.subtle.digest('SHA-256', ...)` (used by `computeFileSha256()` in `offline-submission-engine.js`), Service Workers, and IndexedDB without mixed-content blocks.
     - Because live portal pages load from `https://reo.wmsu.edu.ph`, all Blade forms, `reo_offline_v1` IndexedDB storage, and `DocumentServeController` streams run **same-origin**.
     - Also whitelist `https://localhost` and `capacitor://localhost` (future iOS readiness) in CORS and Sanctum so local shell screens (such as `offline.html` diagnostics or a future local-first wizard bundle) authenticate seamlessly.

2. **Session & Cookie Hardening (Hostinger `.env` + `MainActivity.java`)**:
   - Update production Hostinger `.env`:
     ```dotenv
     SESSION_DRIVER=database
     SESSION_LIFETIME=43200          # 30 days sliding idle timeout for mobile ergonomics (web sessions remain DB-revocable)
     SESSION_EXPIRE_ON_CLOSE=false
     SESSION_SECURE_COOKIE=true
     SESSION_HTTP_ONLY=true
     SESSION_SAME_SITE=none          # Required if any https://localhost -> https://reo.wmsu.edu.ph credentialed call runs; secure-only
     SESSION_PARTITIONED_COOKIE=false
     SANCTUM_STATEFUL_DOMAINS=reo.wmsu.edu.ph,localhost
     ```
   - In `mobile/android/app/src/main/java/ph/edu/wmsu/reo/MainActivity.java`, flush WebView cookies deterministically on lifecycle pause/stop:
     ```java
     @Override
     public void onPause() {
         super.onPause();
         CookieManager.getInstance().flush();
     }
     ```

3. **Targeted Laravel Sanctum Persistent Auth Bridge (Encrypted Keystore Storage)**:
   - Install `laravel/sanctum` and expose 4 thin mobile-only endpoints under `/api/mobile/auth/*`:
     - `POST /api/mobile/auth/token` (authenticated session exchanges active web login for a device-scoped Sanctum Personal Access Token named `android:{device_uuid}` with ability `mobile:session-restore`, only after `email_verified_at !== null`, `is_active === true`, and `require_password_change === false`).
     - `POST /api/mobile/auth/session-restore` (accepts `Authorization: Bearer <token>` + `X-Device-ID`, verifies user is still `is_active` and verified, calls `Auth::login($user, remember: true)` + `$request->session()->regenerate()`, and returns `{ ok: true, csrf_token, dashboard_url, role }`).
     - `POST /api/mobile/auth/logout` (revokes current device's Sanctum token + deactivates its `device_tokens` FCM record + invalidates web session).
   - Store the Sanctum token **strictly in Android Keystore / EncryptedSharedPreferences** via `@capawesome/capacitor-secure-preferences` (**never** `localStorage` or unencrypted `SharedPreferences`).
   - Whenever the APK cold-starts or hits a `401`/`login` redirect while holding a valid encrypted device token, `capacitor-bridge.js` silently invokes `/api/mobile/auth/session-restore` before showing the login form. If Super Admin deactivates an account or forces a password reset (`require_password_change = true`), session restore rejects with `403` and wipes the local device token immediately.
   - Note: `public/.htaccess` **already** forwards `Authorization` headers (`RewriteCond %{HTTP:Authorization} .` → `HTTP_AUTHORIZATION`), so Sanctum Bearer auth works out-of-the-box on Hostinger Apache/LiteSpeed!

4. **Zero-Friction 419 CSRF Recovery on App Resume**:
   - `resources/js/offline-submission-engine.js` already ships `refreshCsrfToken('/api/csrf-token')` and `fetchJsonWithCsrf()` (auto-retrying on `419`).
   - Wire `@capacitor/app`'s `resume` listener in `capacitor-bridge.js`:
     ```js
     App.addListener('resume', async () => {
         await refreshCsrfToken('/api/csrf-token'); // Updates <meta name="csrf-token">, window.axios, AND every input[name="_token"]!
         connectionMonitor.probeNow();
     });
     ```
   - Additionally, attach a global `submit` capture listener on standard Blade `<form method="POST">` elements when running inside APK: if the page has been idle for `> 30` minutes, call `await refreshCsrfToken()` before submitting so standard Chair/Secretariat/Reviewer Blade forms never throw `419 Page Expired`.

---

### Gotcha 3: Cloudflare R2, Hostinger CORS & Security Headers

**The Failure Mode in REO Today**:
1. `HOSTINGER_DEPLOY.md` Section 4 currently allows only `["https://reo.wmsu.edu.ph"]` on the Cloudflare R2 bucket and omits Range headers required by PDF.js streaming. Any request from Capacitor's local origin (`https://localhost`) or PDF.js HTTP range requests fails with CORS errors (`status: 0`).
2. Both `app/Http/Middleware/SecurityHeaders.php` (line 19) AND `public/.htaccess` (line 9) send `Permissions-Policy: camera=(), microphone=(), geolocation=()`, which blocks WebView `<input type="file" accept="image/*" capture="environment">` fallback camera access.
3. `public/.htaccess` (line 14) blocks ALL dot-prefixed paths with `(^\.` inside `<FilesMatch>`, which causes `https://reo.wmsu.edu.ph/.well-known/assetlinks.json` to return **`403 Forbidden`**, breaking Android App Links verification!
4. Laravel 12 does not publish `config/cors.php` by default unless configured.

**Concrete Fixes**:

1. **Cloudflare R2 Bucket CORS Policy (Production)**:
   ```json
   [
     {
       "AllowedOrigins": [
         "https://reo.wmsu.edu.ph",
         "https://localhost",
         "capacitor://localhost"
       ],
       "AllowedMethods": ["GET", "PUT", "HEAD"],
       "AllowedHeaders": [
         "Content-Type",
         "Content-MD5",
         "Range",
         "If-None-Match",
         "x-amz-*"
       ],
       "ExposeHeaders": [
         "ETag",
         "Content-Length",
         "Content-Range",
         "Accept-Ranges"
       ],
       "MaxAgeSeconds": 3600
     }
   ]
   ```

2. **Laravel `config/cors.php` (Hostinger Backend)**:
   ```php
   return [
       'paths' => [
           'health',
           'api/csrf-token',
           'api/uploads/*',
           'api/mobile/*',
           'documents/*/serve',
       ],
       'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
       'allowed_origins' => array_filter([
           rtrim((string) env('APP_URL', 'https://reo.wmsu.edu.ph'), '/'),
           'https://localhost',
           'capacitor://localhost',
       ]),
       'allowed_headers' => [
           'Accept',
           'Authorization',
           'Content-Type',
           'Idempotency-Key',
           'X-CSRF-TOKEN',
           'X-Requested-With',
           'X-Chunk-Index',
           'X-Total-Chunks',
           'X-App-Version',
           'X-Platform',
           'X-Device-ID',
       ],
       'exposed_headers' => ['ETag', 'Retry-After'],
       'max_age' => 3600,
       'supports_credentials' => true,
   ];
   ```

3. **SecurityHeaders & `.htaccess` Adjustments**:
   - Update `Permissions-Policy` in both `app/Http/Middleware/SecurityHeaders.php` and `public/.htaccess`:
     ```http
     Permissions-Policy: camera=(self), microphone=(), geolocation=()
     ```
   - Add an explicit `.well-known` allow rule in `public/.htaccess` so `/.well-known/assetlinks.json` serves `200 OK` (`application/json`) while `.env`, `.git`, `.htaccess`, and `.md` stay strictly `403 Forbidden`:
     ```apache
     # Block hidden dotfiles EXCEPT /.well-known/assetlinks.json (Android App Links)
     <FilesMatch "(^\.(?!well-known)|composer\.(json|lock)$|package(-lock)?\.json$|phpunit\.xml$|\.(env|git|sql|sqlite|db|log|bak|old|ini|sh|md)$)">
         <IfModule mod_authz_core.c>
             Require all denied
         </IfModule>
     </FilesMatch>

     <Files "assetlinks.json">
         <IfModule mod_authz_core.c>
             Require all granted
         </IfModule>
         ForceType application/json
     </Files>
     ```

---

### Gotcha 4: Android 13–15 Edge-to-Edge, Safe Areas, Keyboard & Hardware Back Button

**The Failure Mode in REO Today**:
- Android 15 (API 35) enforces **mandatory edge-to-edge rendering** for all apps targeting `targetSdk 35`. Both `resources/views/components/layouts/app.blade.php` and `guest.blade.php` currently declare `<meta name="viewport" content="width=device-width, initial-scale=1">` (missing `viewport-fit=cover`) and `.reo-topbar` sticks to `top: 0` without top inset padding—causing the top bar and notification bell to collide with Android's status bar clock/camera cutout and bottom buttons to collide with Android's gesture navigation bar.
- By default in Capacitor WebView, pressing Android's system Back button/edge-swipe exits the entire app immediately if unhandled—destroying unsaved evaluation remarks or kicking users out of a slide-over drawer.
- Opening the soft keyboard on Reviewer remarks or Chair synthesis notes can obscure the active `<textarea>` or push fixed headers offscreen.

**Concrete Fixes**:

1. **Edge-to-Edge & Safe-Area Insets (Android 13–15)**:
   - Update viewport meta in `layouts/app.blade.php` and `layouts/guest.blade.php`:
     ```html
     <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
     ```
   - Install `@capacitor/status-bar` + `@capawesome/capacitor-android-edge-to-edge-support` (which bridges WindowInsets cleanly on Android 12–15 when WebView's native `env(safe-area-inset-*)` reports `0px` on certain Android 15 OEM builds).
   - Set status bar style on boot to match REO's authority chrome: `#1a0505` (Obsidian Crimson) with light icons (`Style.Dark` in Capacitor StatusBar = white text/icons) or translucent parchment with dark icons (`Style.Light`) on light screens, and apply safe-area tokens in `resources/css/app.css`:
     ```css
     :root {
         --reo-safe-top: env(safe-area-inset-top, 0px);
         --reo-safe-bottom: env(safe-area-inset-bottom, 0px);
     }
     .reo-apk .reo-topbar {
         padding-top: var(--reo-safe-top);
         height: calc(60px + var(--reo-safe-top));
     }
     .reo-apk .reo-sidebar {
         padding-top: var(--reo-safe-top);
         padding-bottom: var(--reo-safe-bottom);
     }
     .reo-apk .reo-bottom-nav {
         padding-bottom: var(--reo-safe-bottom);
     }
     ```
   - Add body class `.reo-apk` immediately inside `capacitor-bridge.js` when `Capacitor.isNativePlatform()` is true so desktop browsers remain visually untouched.

2. **Keyboard Resize & Input Scroll Protection**:
   - Configure `@capacitor/keyboard` (`resize: KeyboardResize.Body`, `resizeOnFullScreen: true`) and set `android:windowSoftInputMode="adjustResize"` on `MainActivity` in `AndroidManifest.xml`.
   - Hide the mobile bottom navigation bar automatically while the soft keyboard is visible (`Keyboard.addListener('keyboardWillShow', ...)` toggles `.reo-keyboard-open`) and call `document.activeElement?.scrollIntoView({ block: 'center', behavior: 'smooth' })` so Save/Submit actions remain reachable.

3. **Deterministic Hardware Back-Button & Predictive Back Stack (`@capacitor/app`)**:
   - Enable `android:enableOnBackInvokedCallback="true"` in `AndroidManifest.xml` for Android 14+ Predictive Back compliance.
   - Register a single prioritized `App.addListener('backButton', ({ canGoBack }) => ...)` dispatcher in `capacitor-bridge.js`:
     1. If `Alpine.store('confirm')?.open` → call `Alpine.store('confirm').cancel()`.
     2. Else if `Alpine.store('drawers')?.active` → call `Alpine.store('drawers').close()`.
     3. Else if Secretariat intake triage drawer or mobile sidebar (`mobileSidebarOpen`) is open → dispatch `window.dispatchEvent(new CustomEvent('reo:native-back-dismiss'))` to close it cleanly.
     4. Else if in-app PDF.js fullscreen overlay is open → exit fullscreen.
     5. Else if on Submission Wizard (`/researcher/protocols/create`) at Step 2 or Step 3 → call `prevStep()` instead of leaving the wizard!
     6. Else if `canGoBack` and current path is NOT a role root dashboard (`/researcher/dashboard`, `/reviewer/dashboard`, `/secretariat/intake`, `/chair/desk`, `/super-admin/accounts`, `/login`) → `window.history.back()`.
     7. Else (at role dashboard root) → require a **double-press within 2 seconds**: first press shows `reoToast('info', 'Press back again to exit', 'Your local drafts remain safely saved.', { durationMs: 2000 })`; second press calls `App.exitApp()`.

---

### Gotcha 5: Offline File Uploads, Scoped Storage, Official Receipt Camera Capture & OS Backgrounding

**The Failure Mode in REO Today**:
- Android 11–15 Scoped Storage forbids arbitrary filesystem path access; raw `file://` URIs fail security checks.
- Students photographing an Official Receipt (OR) on modern 48 MP / 64 MP Android phones produce `8–14 MB` JPEGs—slow over campus 4G and eating up the `150 MB` submission quota unnecessarily.
- When a researcher locks their screen or switches to Messenger while uploading a `25 MB` protocol PDF, Android Doze/App Standby suspends WebView JS timers and drops the underlying XHR TCP socket within 10–30 seconds.
- On Cloudflare R2 single-PUT uploads (`presigned_put` mode), a network drop at 85% of a `25 MB` file restarts the PUT from 0%.

**Concrete Fixes**:

1. **Scoped Storage & Storage Access Framework (SAF)**:
   - Capacitor 7's `BridgeWebChromeClient` already routes `<input type="file" accept=".pdf,.doc,.docx,...">` to Android's native SAF `Intent.ACTION_OPEN_DOCUMENT` picker with **zero** `READ_EXTERNAL_STORAGE` legacy permissions needed (fully compliant with Android 13–15 Play Store photo/file permission policies!).
   - Keep `acceptStringForRequirement()` in `offline-submission-engine.js` emitting MIME types alongside extensions on Android (`application/pdf,.pdf`) because some Android OEM SAF pickers grey out PDFs when only `.pdf` is specified without `application/pdf`.

2. **Native Official Receipt Camera Capture (`@capacitor/camera`)**:
   - On any document slot whose slug/name identifies an **Official Receipt** (matching `offline-submission-engine.js` line 1603: `roleScope === 'official_receipt'`, plus the OR re-upload panel in `researcher/protocol_workspace.blade.php`), render an APK-enhanced primary action **"Scan / Snap Official Receipt"** alongside "Choose File":
     ```js
     import { Camera, CameraResultType, CameraSource } from '@capacitor/camera';

     async function captureOfficialReceiptFile() {
         const photo = await Camera.getPhoto({
             source: CameraSource.Prompt,       // Lets user choose Camera or Photo Library
             resultType: CameraResultType.Uri,  // Avoids Base64 OOM on low-RAM Android phones!
             quality: 82,                       // Sharp readable OR text at ~450-850 KB instead of 10 MB
             width: 1800,
             correctOrientation: true,
         });
         const response = await fetch(photo.webPath);
         const blob = await response.blob();
         const filename = `official_receipt_${Date.now()}.${photo.format || 'jpg'}`;
         return new File([blob], filename, { type: blob.type || 'image/jpeg' });
     }
     ```
   - Pass the returned `File` straight into `addFilesToSlot(requirement, [file])` or `_stageRevisionFile(file, requirement)`—automatically inheriting validation against `config/reo.php`, SHA-256 hashing, `reo_offline_v1` IndexedDB offline persistence, and automatic resumable upload!

3. **IndexedDB Quota Persistence & Memory Hygiene**:
   - On APK startup, call `await navigator.storage?.persist?.()` so Android WebView protects `reo_offline_v1` Blobs from cache eviction.
   - Check `navigator.storage.estimate()` before storing large files; warn cleanly if device free space drops below `200 MB`.
   - Use `CameraResultType.Uri` (never `Base64` / `DataUrl`) so camera images never double RAM allocation in WebView.

4. **Surviving OS Backgrounding & Network Drops During 25 MB Uploads**:
   - **Native Network & Lifecycle Wiring into `ConnectionMonitor`**:
     - Subscribe `@capacitor/network` (`Network.addListener('networkStatusChange', status => ...)`) and `@capacitor/app` (`App.addListener('appStateChange', ({ isActive }) => ...)`) inside `capacitor-bridge.js`.
     - Because `navigator.onLine` is notoriously sluggish on Android when switching from campus Wi-Fi to 4G, `Network.addListener` triggers `connectionMonitor.reportOffline()` or `connectionMonitor.probeNow()` instantaneously.
     - When `isActive === false` while chunks are uploading in local chunked mode (`PUT /api/uploads/{token}/chunk/{index}`), in-flight chunks fail cleanly into `paused_offline` without losing already-committed `uploadedChunks` in IndexedDB; the moment `isActive === true`, `reoSubmissionWizard._resumePendingUploads()` / `reoRevisionUploader._resumePending()` picks up at the next missing 2 MB chunk!
   - **Android Foreground Service for Active Large Uploads (Phase M3)**:
     - Register a dedicated `dataSync` foreground service (`FOREGROUND_SERVICE` + `FOREGROUND_SERVICE_DATA_SYNC`, Android 14–15 compliant) via `@capawesome-team/capacitor-android-foreground-service` whenever queued/active uploads exceed `5 MB`.
     - Displays a low-priority persistent notification (*"WMSU REO: Uploading protocol documents (2 of 4)..."*) so Android does not freeze the WebView socket when the screen turns off; stops the foreground service automatically once `pendingCount === 0` or uploads pause offline.
   - **R2 Multipart Upgrade for Unstable Mobile Cellular (Phase M3)**:
     - REO's `staged_uploads` table **already includes** a `multipart_upload_id` column! For files `> 6 MB` in `FILESYSTEM_PROTOCOL_DISK=r2` mode, extend `ResumableUploadService` to initiate S3/R2 Multipart Upload (`5 MB` parts, presigned per-part `UploadPart` PUT URLs, completed via `CompleteMultipartUpload`), so even a `25 MB` R2 upload over spotty cellular resumes at the exact `5 MB` boundary instead of restarting from byte 0.

---

### Gotcha 6: OEM Force-Dark Distortion & Offline Typography

**The Failure Mode in REO Today**:
`resources/css/app.css` only sets `color-scheme: light` on `input[type='date']`, not globally. On Xiaomi (MIUI/HyperOS), Samsung (One UI), and Oppo/Realme (ColorOS) phones with system Dark Mode enabled, Android WebView's **Algorithmic Darkening** forcibly inverts `#faf8f8` Parchment and `#ffffff` cards into muddy grays and washes out WMSU Crimson `#8B0000` semantic status badges. Additionally, `app.blade.php` loads `Inter` and `Montserrat` from `fonts.googleapis.com`, which fails offline.

**Concrete 3-Layer Lock**:
1. **HTML Meta** (`layouts/app.blade.php` & `layouts/guest.blade.php`):
   ```html
   <meta name="color-scheme" content="light only">
   <meta name="theme-color" content="#1a0505">
   ```
2. **Global CSS** (`resources/css/app.css` `@layer base`):
   ```css
   :root, html {
       color-scheme: light only;
   }
   ```
3. **Native Android Lock** (`mobile/android/app/src/main/res/values/styles.xml` + `MainActivity.java`):
   - In `styles.xml`: `<item name="android:forceDarkAllowed">false</item>`.
   - In `MainActivity.java`:
     ```java
     AppCompatDelegate.setDefaultNightMode(AppCompatDelegate.MODE_NIGHT_NO);
     if (WebViewFeature.isFeatureSupported(WebViewFeature.ALGORITHMIC_DARKENING)) {
         WebSettingsCompat.setAlgorithmicDarkeningAllowed(getBridge().getWebView().getSettings(), false);
     }
     ```
4. **Offline Bundled Typography**: Install `@fontsource/inter` and `@fontsource/montserrat` in Vite so font `.woff2` files ship in `public/build/assets/` and are cached by the Service Worker—zero external Google Fonts latency or offline fallback flash.

---

## 3. Role-Scoped Mobile Experience

Mobile is **not** a shrunken desktop. Every role in REO has distinct thumb-zone priorities and task durations. All 5 roles remain accessible in the APK (zero dead links or blocked accounts), while ergonomics are deliberately tuned per workflow tier.

### Role & Workflow Suitability Matrix

| REO Role | Tier 1: Shines in APK (Mobile-First Workflows) | Tier 2: Companion / Desktop-Preferred Flows | Mobile Ergonomics & Graceful Handling |
| :--- | :--- | :--- | :--- |
| **`researcher`** *(Primary Mobile Persona — ~75% of APK installs)* | • Protocol status ledger & 4-stage progress tracker (`Intake → Review → Revisions → Clearance`)<br>• Real-time FCM push alerts (OR verified/rejected, revisions requested, clearance issued)<br>• **Official Receipt photo capture** via `@capacitor/camera`<br>• **3-step Offline Submission Wizard** (`reo_offline_v1`)<br>• **Delta Revision Studio** (anonymized `Reviewer 1`/`Reviewer 2` checklist + file replacement)<br>• Viewing & sharing Clearance Certificates / Recommendation Letters | • Initial multi-document dossier assembly of 10+ Word/PDF files (supported on APK via SAF, faster on desktop) | Sticky 4-tab APK Bottom Nav (`Protocols`, `Submit`, `Alerts`, `Account`); `48dp` thumb-zone "Next Action" & "Snap OR Photo" CTAs; persistent offline sync strip; Share Sheet export for issued certificates. |
| **`reviewer`** *(High-Value Mobile Persona)* | • Pending Review Queue with badges<br>• Committee Meeting schedule & 1-tap RSVP<br>• **Blind Evaluation Workspace** (already features sticky 3-tab mobile switcher `Viewer \| Documents \| My Evaluation` in `reviewer/protocol_workspace.blade.php`)<br>• Reading manuscripts via PDF.js canvas + auto-saving per-document remarks<br>• Submitting locked round evaluation | • Uploading heavy annotated `.docx` evaluation sheets (supported via SAF picker; comfortable on tablet/desktop) | Sticky 4-tab APK Bottom Nav (`Queue`, `Meetings`, `Alerts`, `Account`); PDF.js canvas with fit-width zoom; strict SOP 4.3 blind badge & view-only `can_download=false` lock enforced in-app; haptic feedback on evaluation lock confirmation. |
| **`chair`** *(Executive / On-the-Go Signatory)* | • Signatory Desk queues (`Classification Queue`, `Ready for Verdict`)<br>• AI Review Type recommendation + 1-tap classification (`Exempt` / `Expedited` / `Full Board`)<br>• Deliberation view reading stacked anonymized reviewer summaries<br>• Authoring Chair Synthesis Notes (AJAX auto-save)<br>• Issuing Final Ethical Verdicts (`Approved` / `Modifications Required` / `Disapproved`)<br>• Board Meetings RSVP | • **Recommendation Letter Studio** (19-item protocol/consent checklist + PDF generation)<br>• **Clearance Certificate Issuance Studio** (Exempt / Expedited / Full Board PDF sealing & proofing) | Sticky 4-tab APK Bottom Nav (`Desk`, `Classify`, `Verdict`, `Meetings`); on `< 768px`, Recommendation Letter & Certificate Studios remain fully usable in stacked accordions with a non-blocking banner: *"Tip: Tablet or Desktop recommended for final PDF proofing & sealing — [Continue Here] [Copy Desktop Link]"*. |
| **`admin`** *(REO Secretariat)* | • Intake Ledger triage cards (quick OR photo zoom verification & CV status checks)<br>• Hardcopy drop-off check-in & appointment logging at the office counter<br>• Revision Pre-Check screening (dispatch to reviewers or fast-track minor revisions to Chair)<br>• Pipeline status lookup & quick reviewer assignment | • High-density 20-row multi-column ledger comparison<br>• Analytics `.docx` / `.csv` institutional report generation<br>• Bulk Researcher Directory edits | Sticky 4-tab APK Bottom Nav (`Intake`, `Pipeline`, `Revisions`, `More`); full-screen mobile triage sheet replaces side drawer on `< 640px`; `.docx`/`.csv` exports hand off cleanly via `@capacitor/share` / File Opener. |
| **`super_admin`** *(Governance & System Ops)* | • Read-only Audit Logs & Governance KPIs monitoring<br>• Urgent account activation / deactivation / password reset<br>• Quick fee/requirement status checks | • **CMS Content & Resource Editor** (`super_admin/cms.blade.php`)<br>• Multi-level Academic Structure (Colleges → Departments → Programs)<br>• Bulk Requirements Matrix editing | Uses collapsible Obsidian sidebar drawer (no cluttered 7-tab bottom bar); displays subtle *"Desktop workspace recommended for bulk CMS and configuration editing"* callout on CMS/Academics views while keeping every form functional. |

### APK Mobile Navigation & Touch-Target Upgrade Rules

- **Thumb-Zone Bottom Navigation (APK-Only Enhancement on `< 1024px`)**: When `.reo-apk` is active, replace hamburger-only primary navigation for `researcher`, `reviewer`, `chair`, and `admin` with a **4-item fixed Bottom Navigation Bar** (`height: 64px + var(--reo-safe-bottom)`, `min-height: 48dp` per tab, visible text labels for TalkBack/accessibility, filled active icon + WMSU Crimson `#8B0000` indicator pill, unread notification badge). Keep the Obsidian Crimson slide-over drawer accessible via a `More` / menu button for secondary destinations (`Account Settings`, `Directory`, `Analytics`, `Sign Out`).
- **48dp Touch Floor & 8dp Spacing**: Under `.reo-apk`, bump `.reo-btn`, `.reo-btn-sm`, `.reo-btn-icon`, `.reo-tab`, and `.reo-doc-item` minimum dimensions to `48px × 48px` with `>= 8px` gap between adjacent buttons (preventing accidental destructive taps like `Reject OR` vs `Verify OR` or `Disapprove` vs `Approve`).
- **Haptic Confirmation (`@capacitor/haptics`)**: Trigger subtle native haptics (`ImpactStyle.Light` on tab/step switches, `NotificationType.Success` on protocol submitted / verdict sealed, `NotificationType.Warning` on offline transition or destructive confirm modal).

---

## 4. Push Notifications & Deep Linking

### End-to-End Architecture (Zero Persistent Daemons — 100% Hostinger Cron Compatible)

```mermaid
flowchart TD
    A["REO Workflow Event (ProtocolWorkflowService)"] --> B["NotificationDispatcher::notifyUser()"]
    B --> C["Insert user_notifications (In-App Bell + Badge)"]
    B --> D["Queue SendWorkflowNotificationEmail (MySQL jobs)"]
    B --> E["Queue SendPushNotificationJob (MySQL jobs)"]
    E --> F["Hostinger 1-Min Cron (queue:work --stop-when-empty)"]
    F --> G["FcmService HTTP v1 API (OAuth2 JWT cached 50m)"]
    G --> H["Firebase Cloud Messaging"]
    H --> I["Android Device (Capacitor PushNotifications)"]
    I --> J["Tap Alert (App Link or reo://protocols/id)"]
    J --> K["Role-Aware Resolver (/protocols/id/open -> Role Workspace)"]
```

### 1. MySQL Schema (`device_tokens` Table)

Add a single lightweight migration on Hostinger MySQL 8 (`database/migrations/xxxx_create_device_tokens_table.php`):

| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `bigint unsigned` | Primary key |
| `user_id` | `bigint unsigned` | FK → `users.id` (`cascadeOnDelete`) |
| `device_uuid` | `varchar(64)` | Persistent app-generated UUID per installation |
| `platform` | `varchar(16)` | `android` (or `ios` future) |
| `fcm_token` | `varchar(255)` | `UNIQUE` — rotated automatically by FCM SDK |
| `app_version` | `varchar(24)` | e.g., `1.0.0` (useful for crash/delivery telemetry) |
| `device_model` | `varchar(100)` | Nullable (e.g., `Samsung SM-A556E`) |
| `is_active` | `boolean` | Default `true` |
| `last_seen_at` | `timestamp` | Updated on token sync / app resume |
| `created_at` / `updated_at` | `timestamps` | Standard Eloquent timestamps |

- **Composite Indexes**: `INDEX idx_device_tokens_user_active (user_id, is_active)`, `UNIQUE uq_device_tokens_user_device (user_id, device_uuid)`.
- **API Endpoints** (protected by `auth` or `auth:sanctum`):
  - `POST /api/mobile/device-tokens` — upserts `(user_id, device_uuid)` with fresh `fcm_token`, `app_version`, `device_model`, `is_active = true`.
  - `DELETE /api/mobile/device-tokens/{deviceUuid}` — deactivates/deletes token on logout.

### 2. Pure-PHP FCM HTTP v1 Dispatch (Hostinger Shared Friendly)

- **Zero Node / Zero Long-Running Workers**: Authenticate directly against Google's **FCM HTTP v1 REST API** (`https://fcm.googleapis.com/v1/projects/{project_id}/messages:send`) using PHP's built-in `openssl_sign()` (RS256 JWT assertion signed with Firebase Service Account JSON stored privately at `storage/app/private/firebase/service-account.json`, path configured via `config('services.fcm.credentials_path')` — never in `public/` and never hardcoded).
- Cache the short-lived Google OAuth2 access token for `50 minutes` in Laravel's existing `database` cache store (`Cache::remember('fcm_oauth_token', 3000, ...)`).
- Wire `SendPushNotificationJob` (implementing `ShouldQueue`, `$tries = 3`, `$backoff = [15, 60, 180]`) inside `NotificationDispatcher::notifyUser()` right alongside `SendWorkflowNotificationEmail` inside `DB::afterCommit(...)`.
- Existing Hostinger cron (`* * * * * php artisan queue:work database --stop-when-empty --max-time=50`) drains both email and push jobs within 60 seconds with zero extra server setup!
- **Automatic Token Hygiene**: When FCM returns HTTP `404` (`UNREGISTERED`) or `400` (`INVALID_ARGUMENT`), immediately delete that `device_tokens` row so future dispatches stay fast and clean.

### 3. Push Notification Privacy, Channels & Event Mapping

> **Strict SOP 4.3 & Data Privacy Rule**: Push payloads pass through Google FCM servers and appear on device lock screens. **NEVER** embed study titles, reviewer real names, researcher PII (for blind reviewers), or confidential remarks inside push notification titles/bodies. Send neutral actionable summaries and let the authenticated app fetch full details upon tap.

| Android Notification Channel | Importance | Triggering REO Workflow Events | Lock-Screen Safe Copy Example | Deep Link Target |
| :--- | :---: | :--- | :--- | :--- |
| `reo_action_required` | **High** (heads-up + sound) | Intake flagged incomplete; OR rejected; Modifications Required + Letter issued; Assigned to blind review; Protocol ready for Chair classification / verdict | *"Action Required · REO-2026-014 — Updates requested on your protocol. Tap to view checklist."* | `/protocols/{id}/open` |
| `reo_status_updates` | **Default** | Intake approved & hardcopy scheduled; Hardcopy logged; Revision dispatched; Clearance Certificate issued; Meeting scheduled | *"Ethics Clearance Issued · REO-2026-014 — Your Clearance Certificate is ready in REO."* | `/protocols/{id}/open` |
| `reo_uploads` | **Low** (silent, ongoing) | Local Android foreground upload progress (generated locally on-device, not via FCM) | *"Uploading protocol documents (3 of 5)..."* | Current submission screen |

- **Android 13+ Contextual Permission Prompt**: Never ask for `POST_NOTIFICATIONS` on cold-start login screen. Prompt immediately after the user's first successful sign-in using a branded pre-prompt dialog (*"Enable REO alerts to know instantly when your Official Receipt is verified, revisions are requested, or Clearance Certificates are ready"*), then call `PushNotifications.requestPermissions()` + `PushNotifications.register()`.

### 4. Deep Linking: Android App Links + `reo://` Custom Scheme

1. **Primary — Verified Android App Links (`https://reo.wmsu.edu.ph/...`)**:
   - Publish `public/.well-known/assetlinks.json` (enabled by the `.htaccess` carve-out in Section 2, Gotcha 3):
     ```json
     [
       {
         "relation": ["delegate_permission/common.handle_all_urls"],
         "target": {
           "namespace": "android_app",
           "package_name": "ph.edu.wmsu.reo",
           "sha256_cert_fingerprints": [
             "<RELEASE_KEYSTORE_SHA256_FINGERPRINT>"
           ]
         }
       }
     ]
     ```
   - Clicking an email button in `WorkflowStatusMail` (`https://reo.wmsu.edu.ph/researcher/protocols/42`) opens directly inside the REO APK without a browser chooser dialog!

2. **Secondary — Custom URL Scheme (`reo://`)**:
   - Register `<intent-filter>` in `AndroidManifest.xml` for `reo://protocols/{id}`, `reo://notifications`, and `reo://submit`.
   - Attach `App.addListener('appUrlOpen', ({ url }) => ...)` and `PushNotifications.addListener('pushNotificationActionPerformed', (action) => ...)` in `capacitor-bridge.js`.

3. **Role-Aware Protocol Resolver (`GET /protocols/{protocol}/open`)**:
   - Add one clean authenticated controller action in `routes/auth.php` (zero closure, route-cacheable) that maps `reo://protocols/{id}` or FCM `data.protocol_id` to the exact authorized route for `auth()->user()->role`:
     - `researcher` → `route('researcher.protocols.show', $protocol)`
     - `reviewer` → `route('reviewer.protocols.show', $protocol)`
     - `admin` → `route('secretariat.protocols.show', $protocol)`
     - `chair` → `route('chair.protocols.show', $protocol)`
     - `super_admin` → `route('super_admin.audit_logs.index', ['protocol_id' => $protocol->id])`
   - Ensures every deep link respects `ProtocolPolicy` authorization and redirects cleanly even after cold-start Sanctum session restore!

---

## 5. Phased Implementation Roadmap (Phase M1–M5)

### Repository Layout (Zero Pollution of Hostinger PHP Webroot)

Keep the Capacitor native wrapper in an isolated `mobile/` workspace directory so Hostinger deployments never upload `mobile/android/`, Gradle caches, or APK binaries:

```text
REO/
├── app/
│   ├── Http/Controllers/Mobile/
│   │   ├── MobileAuthController.php        # Sanctum token mint, silent session-restore, logout
│   │   ├── MobileConfigController.php      # GET /api/mobile/app-config (version check + feature flags)
│   │   ├── DeviceTokenController.php       # POST/DELETE /api/mobile/device-tokens
│   │   └── ProtocolDeepLinkController.php  # GET /protocols/{protocol}/open role router
│   ├── Jobs/SendPushNotificationJob.php    # Queued FCM HTTP v1 dispatcher (Hostinger cron)
│   ├── Models/DeviceToken.php
│   └── Services/FcmService.php             # Pure-PHP RS256 OAuth2 + FCM HTTP v1 client
├── config/cors.php
├── public/.well-known/assetlinks.json      # Verified Android App Links manifest
├── resources/js/
│   ├── capacitor-bridge.js                 # Native hooks (Back stack, Camera OR, FileOpener, Push, Network)
│   └── pdf-canvas-viewer.js                # Self-hosted PDF.js Alpine controller
├── routes/mobile.php                       # Modular mobile endpoints (included in routes/web.php & bootstrap/app.php)
└── mobile/                                 # Isolated Capacitor 7 project (excluded from Hostinger deploy)
    ├── package.json
    ├── capacitor.config.ts
    ├── www/
    │   └── offline.html                    # Branded fallback if cold-started offline before SW cache
    └── android/                            # Generated Android Gradle project (JDK 21, AGP 8.7+, SDK 35)
```

---

### Phase M1: WebView Readiness, CORS, Safe Areas & PDF.js Foundation *(Week 1)*

**Goal**: Make the modernized REO web app 100% Android WebView-safe while immediately improving mobile browser UX.

1. **Install Web Dependencies**:
   ```powershell
   composer require laravel/sanctum
   php artisan install:api --without-migration-prompt
   npm install pdfjs-dist @fontsource/inter @fontsource/montserrat
   ```
2. **Backend & Hostinger Hardening**:
   - Create `config/cors.php` with `https://reo.wmsu.edu.ph`, `https://localhost`, and `capacitor://localhost`.
   - Update `app/Http/Middleware/SecurityHeaders.php` and `public/.htaccess`: `Permissions-Policy: camera=(self), microphone=(), geolocation=()` and `.well-known/assetlinks.json` allow rule.
   - Update Cloudflare R2 Bucket CORS JSON with `Range`, `Accept-Ranges`, `Content-Range`, `Content-Length`, and `https://localhost`.
   - Add `GET /api/mobile/app-config` returning `{ minimum_version, latest_version, force_update, apk_download_url, apk_sha256, release_notes, maintenance }`.
   - Update Hostinger `.env` (`SESSION_LIFETIME=43200`, `SESSION_SAME_SITE=none`, `SESSION_SECURE_COOKIE=true`, `SANCTUM_STATEFUL_DOMAINS=reo.wmsu.edu.ph,localhost`).
3. **Frontend & PDF.js Implementation**:
   - Add `<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">` and `<meta name="color-scheme" content="light only">` to `layouts/app.blade.php` and `layouts/guest.blade.php`.
   - Add `:root, html { color-scheme: light only; }` and `--reo-safe-top` / `--reo-safe-bottom` CSS rules to `resources/css/app.css`, plus import `@fontsource/inter` and `@fontsource/montserrat`.
   - Build `resources/js/pdf-canvas-viewer.js` using `pdfjs-dist` (self-hosted worker under `public/vendor/pdfjs/pdf.worker.min.mjs`), wired into `document-viewer.blade.php` + `reoDocumentViewer()` consuming `GET /documents/{document}/serve?meta=1`.
   - Add a lightweight Service Worker (`public/sw.js`) caching `/build/*`, `/vendor/pdfjs/*`, and `NetworkFirst` shell caching for `/researcher/dashboard` and `/researcher/protocols/create`.

**Exit Gate**: On Chrome Android & Android Studio WebView emulator, every PDF renders smoothly onto `<canvas>`, `can_download = false` hides downloads, dark-mode system toggle never inverts `#faf8f8` / `#8B0000`, and `curl -I https://reo.wmsu.edu.ph/.well-known/assetlinks.json` returns `200 application/json`.

---

### Phase M2: Capacitor 7 Android Scaffold & Core Native Bridges *(Week 2)*

**Goal**: Stand up the installable debug APK with native edge-to-edge layout, Back-button stack, Camera OR capture, and File Opener.

1. **Initialize Isolated Capacitor 7 Project (`mobile/`)**:
   ```powershell
   mkdir mobile
   cd mobile
   npm init -y
   npm install @capacitor/core@^7.0.0 @capacitor/android@^7.0.0 @capacitor/app@^7.0.0 @capacitor/camera@^7.0.0 @capacitor/filesystem@^7.0.0 @capacitor/haptics@^7.0.0 @capacitor/keyboard@^7.0.0 @capacitor/network@^7.0.0 @capacitor/push-notifications@^7.0.0 @capacitor/share@^7.0.0 @capacitor/splash-screen@^7.0.0 @capacitor/status-bar@^7.0.0 @capacitor-community/file-opener @capawesome/capacitor-secure-preferences @capawesome/capacitor-android-edge-to-edge-support
   npm install -D @capacitor/cli@^7.0.0 @capacitor/assets
   npx cap init "WMSU REO" "ph.edu.wmsu.reo" --web-dir www
   npx cap add android
   ```
2. **Configure `mobile/capacitor.config.ts`**:
   ```ts
   import type { CapacitorConfig } from '@capacitor/cli';

   const config: CapacitorConfig = {
     appId: 'ph.edu.wmsu.reo',
     appName: 'WMSU REO',
     webDir: 'www',
     server: {
       url: process.env.REO_APP_URL || 'https://reo.wmsu.edu.ph',
       androidScheme: 'https',
       errorPath: 'offline.html',
       allowNavigation: ['reo.wmsu.edu.ph'],
     },
     android: {
       allowMixedContent: false,
       captureInput: true,
       webContentsDebuggingEnabled: process.env.NODE_ENV !== 'production',
       backgroundColor: '#1a0505',
     },
     plugins: {
       SplashScreen: {
         launchAutoHide: true,
         launchShowDuration: 1200,
         backgroundColor: '#1a0505',
         showSpinner: false,
       },
       StatusBar: {
         overlaysWebView: false,
         style: 'DARK',
         backgroundColor: '#1a0505',
       },
       Keyboard: {
         resize: 'body',
         resizeOnFullScreen: true,
       },
       PushNotifications: {
         presentationOptions: ['badge', 'sound', 'alert'],
       },
     },
   };

   export default config;
   ```
3. **Native Android Hardening (`mobile/android/`)**:
   - Set `compileSdkVersion = 35`, `targetSdkVersion = 35`, `minSdkVersion = 24` in `mobile/android/variables.gradle`.
   - Harden `MainActivity.java`: disable WebView algorithmic darkening (`WebSettingsCompat.setAlgorithmicDarkeningAllowed(..., false)`), lock `MODE_NIGHT_NO`, flush `CookieManager` on `onPause()`, and enable `android:enableOnBackInvokedCallback="true"` in `AndroidManifest.xml`.
   - Generate WMSU REO adaptive launcher icons + splash screens from official REO seal using `npx capacitor-assets generate --android --iconBackgroundColor '#1a0505' --splashBackgroundColor '#1a0505'`.
4. **Build `resources/js/capacitor-bridge.js`** (imported conditionally in `resources/js/app.js` only when `window.Capacitor?.isNativePlatform()` is true):
   - Injects `.reo-apk` class + safe-area CSS vars + request headers (`X-Platform: android`, `X-App-Version`, `X-Device-ID`).
   - Registers prioritized `backButton` stack (confirm → drawer → sidebar → PDF fullscreen → wizard step → history → double-tap exit).
   - Wires `captureOfficialReceiptFile()` into Official Receipt slots (`submit.blade.php` & `protocol_workspace.blade.php`).
   - Wires `@capacitor-community/file-opener` + `@capacitor/share` for downloadable `.docx`/`.pdf` documents and Clearance Certificates.

**Exit Gate**: `npx cap sync android` + `./gradlew assembleDebug` builds cleanly; debug APK installs on physical Android 12–15 device with proper status-bar insets, working Back stack, OR photo capture flowing into `reo_offline_v1`, and `.docx` opening in native Android Docs/WPS.

---

### Phase M3: Sanctum Session Bridge, Upload Resilience & Role Ergonomics *(Week 3)*

**Goal**: Eliminate session drops, survive OS backgrounding during 25 MB uploads, and polish thumb-zone ergonomics.

1. **Sanctum Persistent Session Bridge**:
   - Implement `MobileAuthController` (`POST /api/mobile/auth/token`, `/session-restore`, `/logout`) enforcing `is_active`, `email_verified_at`, and `require_password_change`.
   - Store token exclusively in Android Keystore via `@capawesome/capacitor-secure-preferences`.
   - Trigger `refreshCsrfToken('/api/csrf-token')` on every `App.addListener('resume')` event.
2. **Offline Upload & Background Survival**:
   - Bridge `@capacitor/network` + `App.addListener('appStateChange')` into `ConnectionMonitor` (`resources/js/offline-submission-engine.js`).
   - Call `navigator.storage?.persist?.()` on boot.
   - Add Android `FOREGROUND_SERVICE_DATA_SYNC` upload progress notification (`@capawesome-team/capacitor-android-foreground-service`) active only while queued uploads `> 5 MB`.
   - Upgrade `ResumableUploadService` to support **Cloudflare R2 Multipart Uploads** (5 MB parts utilizing the existing `staged_uploads.multipart_upload_id` column) for files `> 6 MB` so large uploads resume seamlessly after cellular dropouts.
3. **Role-Scoped Mobile Ergonomics**:
   - Add `.reo-apk`-scoped sticky 4-tab mobile Bottom Navigation Bar (`researcher`, `reviewer`, `chair`, `admin`) with `48dp` targets and `@capacitor/haptics` confirmation taps.
   - Add non-blocking desktop-companion guidance banner on `< 768px` for Chair Recommendation Letter Studio, Chair Certificate Studio, and Super Admin CMS/Academics views.

**Exit Gate**: Passing airplane-mode 25 MB upload interruption/resume test, overnight session restore test (zero re-login prompt, zero `419` error), and `48dp` touch-target audit across all 5 roles.

---

### Phase M4: Firebase Cloud Messaging (FCM) & Verified Deep Linking *(Week 4)*

**Goal**: Deliver real-time lock-screen alerts via Hostinger's existing 1-minute cron queue and deep-link directly to the authorized protocol workspace.

1. **Firebase Project & Android Configuration**:
   - Create Firebase project `wmsu-reo-prod`, register Android app `ph.edu.wmsu.reo`, download `google-services.json` into `mobile/android/app/google-services.json` (gitignored, injected via CI secret).
   - Generate Firebase Admin Service Account JSON and upload privately to Hostinger at `storage/app/private/firebase/service-account.json` (`chmod 600`), referencing it via `FCM_PROJECT_ID` and `FCM_CREDENTIALS_PATH` in `.env` → `config/services.php`.
2. **Laravel Push Pipeline**:
   - Run `device_tokens` migration (`php artisan migrate --force`).
   - Implement `FcmService` (RS256 OAuth2 JWT + FCM HTTP v1 + invalid token pruning) and `SendPushNotificationJob` (`ShouldQueue`).
   - Hook `SendPushNotificationJob::dispatch(...)` into `NotificationDispatcher::notifyUser()` inside `DB::afterCommit(...)` with SOP 4.3 lock-screen safe messages.
   - Add `Push Notifications` toggle in `/account/settings` (`email_preferences` / `notification_preferences` JSON).
3. **Deep Linking & App Links**:
   - Add `GET /protocols/{protocol}/open` (`ProtocolDeepLinkController`) in `routes/auth.php`.
   - Deploy `public/.well-known/assetlinks.json` with release keystore SHA-256 fingerprint.
   - Configure both HTTPS App Link (`android:autoVerify="true"`) and custom `reo://` `<intent-filter>` in `AndroidManifest.xml`, wired to `appUrlOpen` and `pushNotificationActionPerformed` listeners.
   - Run `php artisan config:cache && php artisan route:cache && php artisan view:cache` on Hostinger.

**Exit Gate**: Tapping an FCM notification while the APK is in **Foreground**, **Background**, or **Killed (Cold Start)** launches directly into the exact protocol screen with zero cross-role leaks.

---

### Phase M5: Release Signing, ProGuard/R8, CI/CD, Distribution & QA Sign-Off *(Week 5)*

#### 1. Release Keystore & Gradle Build Configuration

Generate the institutional WMSU REO signing keystore **once** on a secure admin workstation (back up encrypted copy + passwords in WMSU IT Vault — losing the keystore prevents signing future APK updates!):

```powershell
# Run in Windows PowerShell 5.1 (requires JDK 21 keytool)
keytool -genkeypair -v `
  -keystore wmsu-reo-release.jks `
  -alias wmsu-reo-upload `
  -keyalg RSA -keysize 4096 -validity 10000 `
  -dname "CN=WMSU Research Ethics Office, OU=REO, O=Western Mindanao State University, L=Zamboanga City, ST=Zamboanga del Sur, C=PH"

# Extract SHA-256 fingerprint for public/.well-known/assetlinks.json
keytool -list -v -keystore wmsu-reo-release.jks -alias wmsu-reo-upload | Select-String "SHA256"
```

Configure `mobile/android/app/build.gradle`:
```groovy
android {
    namespace "ph.edu.wmsu.reo"
    compileSdk 35

    defaultConfig {
        applicationId "ph.edu.wmsu.reo"
        minSdk 24
        targetSdk 35
        versionCode (project.findProperty('REO_VERSION_CODE') ?: 1).toInteger()
        versionName (project.findProperty('REO_VERSION_NAME') ?: "1.0.0")
    }

    signingConfigs {
        release {
            storeFile file(System.getenv("REO_KEYSTORE_PATH") ?: "release.jks")
            storePassword System.getenv("REO_KEYSTORE_PASSWORD")
            keyAlias System.getenv("REO_KEY_ALIAS")
            keyPassword System.getenv("REO_KEY_PASSWORD")
        }
    }

    buildTypes {
        release {
            signingConfig signingConfigs.release
            minifyEnabled true
            shrinkResources true
            proguardFiles getDefaultProguardFile('proguard-android-optimize.txt'), 'proguard-rules.pro'
        }
    }
}
```

Include `mobile/android/app/proguard-rules.pro` keep rules for Capacitor plugins, WebView `@JavascriptInterface`, and Firebase Messaging:
```proguard
-keep class com.getcapacitor.** { *; }
-keep class ph.edu.wmsu.reo.** { *; }
-keepattributes *Annotation*,Signature,InnerClasses,EnclosingMethod
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}
-keepclassmembers class * extends com.getcapacitor.Plugin {
    @com.getcapacitor.PluginMethod <methods>;
}
-dontwarn com.google.firebase.**
```

Local Release Build Commands (PowerShell 5.1):
```powershell
# 1. Build production Vite assets first (deployed to Hostinger)
npm ci; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
npm run build; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

# 2. Sync Capacitor & compile signed release APK (sideload) + AAB (Play Store)
cd mobile
npm ci; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
npx cap sync android; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
cd android
.\gradlew.bat clean assembleRelease bundleRelease; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

# 3. Generate SHA-256 verification checksum for university distribution
Get-FileHash .\app\build\outputs\apk\release\app-release.apk -Algorithm SHA256
```

#### 2. GitHub Actions CI/CD Release Pipeline (`.github/workflows/android-release.yml`)

Automate repeatable signed builds on tagged releases (`v1.0.0`, `v1.1.0`):

```yaml
name: Build & Sign WMSU REO Android Release

on:
  push:
    tags: ['v*.*.*']
  workflow_dispatch:

jobs:
  android-release:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - name: Setup Node 22 & Java 21
        uses: actions/setup-node@v4
        with:
          node-version: '22'
      - uses: actions/setup-java@v4
        with:
          distribution: 'temurin'
          java-version: '21'

      - name: Build REO Web Assets & Sync Capacitor
        working-directory: mobile
        env:
          NODE_ENV: production
          REO_APP_URL: https://reo.wmsu.edu.ph
        run: |
          npm ci
          npx cap sync android

      - name: Decode Signing Keystore & Firebase Config
        run: |
          echo "${{ secrets.REO_KEYSTORE_BASE64 }}" | base64 -d > mobile/android/app/release.jks
          echo "${{ secrets.REO_GOOGLE_SERVICES_JSON_BASE64 }}" | base64 -d > mobile/android/app/google-services.json

      - name: Build Signed APK & AAB (R8 Minified)
        working-directory: mobile/android
        env:
          REO_KEYSTORE_PATH: release.jks
          REO_KEYSTORE_PASSWORD: ${{ secrets.REO_KEYSTORE_PASSWORD }}
          REO_KEY_ALIAS: ${{ secrets.REO_KEY_ALIAS }}
          REO_KEY_PASSWORD: ${{ secrets.REO_KEY_PASSWORD }}
        run: |
          chmod +x gradlew
          ./gradlew assembleRelease bundleRelease \
            -PREO_VERSION_CODE=${{ github.run_number }} \
            -PREO_VERSION_NAME=${GITHUB_REF_NAME#v}

      - name: Generate SHA-256 Checksum & Rename Artifacts
        run: |
          VERSION="${GITHUB_REF_NAME#v}"
          cp mobile/android/app/build/outputs/apk/release/app-release.apk "wmsu-reo-v${VERSION}.apk"
          cp mobile/android/app/build/outputs/bundle/release/app-release.aab "wmsu-reo-v${VERSION}.aab"
          sha256sum "wmsu-reo-v${VERSION}.apk" > "wmsu-reo-v${VERSION}.apk.sha256"

      - name: Publish Release Artifacts
        uses: softprops/action-gh-release@v2
        with:
          files: |
            wmsu-reo-v*.apk
            wmsu-reo-v*.apk.sha256
            wmsu-reo-v*.aab
```

#### 3. Distribution Tracks: University Sideload vs Google Play Store

| Requirement | Track A: University Sideload Distribution *(Immediate Launch)* | Track B: Google Play Store *(Institutional Expansion)* |
| :--- | :--- | :--- |
| **Distribution Artifact** | Signed `wmsu-reo-v1.0.0.apk` hosted via Cloudflare R2 public-download release bucket (or `/app` download route — separate from private protocol bucket!) | Signed `wmsu-reo-v1.0.0.aab` (Android App Bundle) with **Play App Signing** enabled |
| **Integrity Verification** | Publish `SHA-256` checksum on `https://reo.wmsu.edu.ph/app` alongside version number, file size, release date, and 3-step Android install guide | Managed automatically by Google Play integrity signatures |
| **App Links Fingerprint** | Release keystore SHA-256 in `public/.well-known/assetlinks.json` | Add **Play App Signing** SHA-256 fingerprint alongside upload key in `assetlinks.json` |
| **Update Mechanism** | **In-App Version Check** on boot calling `GET /api/mobile/app-config`: shows dismissible update banner when `current < latest_version`, and hard update modal when `current < minimum_version` (`force_update: true`) opening the verified HTTPS APK download | Managed via Play Store updates + `GET /api/mobile/app-config` force-update gate pointing to Play Store URL |
| **Account & Compliance** | Zero fees; zero review wait; immediate campus rollout | **$25 one-time** Google Play **Organization** account (requires WMSU **D-U-N-S** number — avoids the Personal-account 12-tester/14-day closed testing bottleneck!), Target API 35, Privacy Policy (`https://reo.wmsu.edu.ph/privacy`), Data Safety form (academic email, uploaded files, FCM device token, zero ads/tracking), and compliant in-app/web account deletion request path |

---

## 6. Concrete Android QA Matrix (Release Sign-Off Gates)

Every release candidate MUST pass all checks on **physical Android devices** (emulators alone hide WebView memory pressure, OEM Force-Dark bugs, SAF picker quirks, and real 4G upload drops).

### A. Device, Viewport & OS Matrix

| Device Profile | Viewport (CSS px) | Android OS / API | OEM Skin Focus | Target Checks |
| :--- | :---: | :---: | :--- | :--- |
| **Budget Student Phone** (e.g., Galaxy A05 / Redmi A3, 4 GB RAM) | `360 × 800` | Android 12–13 (API 31–33) | MIUI / HyperOS / One UI Core | Zero horizontal overflow, 48dp touch targets, PDF.js RAM `< 250 MB`, runtime `POST_NOTIFICATIONS` prompt, Force-Dark prevention |
| **Mainstream Mid-Range** (e.g., Redmi Note / Realme / Pixel) | `393 × 851` | Android 14 (API 34) | HyperOS / ColorOS / AOSP | Predictive Back animation, Foreground Service `dataSync` notification, Camera OR capture, SAF PDF/DOCX picker |
| **Large Display Flagship** (e.g., Galaxy A55 / S24+) | `412 × 915` to `430 × 932` | Android 15 (API 35) | One UI / Stock Android 15 | **Mandatory edge-to-edge** safe-area insets (top punch-hole + bottom gesture pill), thumb-zone bottom bar reachability |
| **Faculty Tablet** (Chair / Reviewer 8"–10") | `768 × 1024` | Android 13–15 | One UI / Stock | Chair Deliberation + Recommendation Letter / Certificate Studio layout, side-by-side PDF.js + evaluation drawer |

### B. Functional, Offline, Security & Chaos QA Checklist

| ID | Category | Test Scenario | Pass Criteria |
| :---: | :--- | :--- | :--- |
| **QA-01** | **Offline Upload Chaos** | Start uploading a `15 MB` PDF + `8 MB` DOCX + `1 MB` OR photo in Submission Wizard → toggle **Airplane Mode ON** at ~45% progress → background app for 2 min → restore **4G/Wi-Fi** → foreground app → click Submit. | Banner switches to `Offline: saved locally`; zero JS crash; on reconnect uploads resume from last committed chunk (local mode) or multipart boundary (R2); final `POST /researcher/protocols` succeeds with matching SHA-256 and **zero duplicate records** on double-tap (`Idempotency-Key`). |
| **QA-02** | **25 MB Boundary & Quota** | Select a `26 MB` file (over 25 MB limit), a `.exe` renamed to `.pdf`, and a valid `24.8 MB` PDF. | `26 MB` rejected immediately client-side; spoofed `.pdf` rejected by server binary `finfo` + `%PDF-` header check (`422`); valid `24.8 MB` completes cleanly under foreground upload notification. |
| **QA-03** | **OR Camera Capture** | On Researcher Step 2 and Rejected-OR workspace, tap **Snap Official Receipt** → capture photo in bright & dim lighting → repeat while offline. | Camera permission prompts cleanly; image downscaled to `< 1.2 MB` readable JPEG with correct EXIF rotation; stored in `reo_offline_v1` offline and auto-uploaded on reconnect; Secretariat zooms OR clearly in Intake Triage. |
| **QA-04** | **PDF.js & Native File Opener** | Open PDF & `.docx` documents in both R2 presigned mode and local private stream mode as Researcher and Reviewer (`is_downloadable_for_reviewer = false` vs `true`). | PDFs render crisp pages via PDF.js canvas (zero blank `<iframe>`); view-only Reviewer documents hide Download & Open Externally and write **zero** files to `/Downloads`; downloadable `.docx`/Certificates open cleanly in native Android viewer and clean `Directory.Cache` on logout. |
| **QA-05** | **Auth, Session & 419 Recovery** | Sign in → swipe app away within 5 seconds → reopen; then leave app backgrounded for `> 3 hours` (or clear PHP session row in DB) → resume & submit a form. | `CookieManager.flush()` preserves login across immediate kill; expired session silently restores via Keystore Sanctum token; `resume` refreshes CSRF token cleanly with **zero** `419 Page Expired` errors. |
| **QA-06** | **Push & Deep Linking** | Trigger Secretariat OR rejection, Reviewer assignment, and Chair approval while APK is (a) Foreground, (b) Background, (c) Force-Stopped. Tap notification and also tap email link. | Push arrives within 60s via Hostinger cron; lock-screen text contains **zero** study titles or blind-review PII; tapping opens exact authorized role workspace via App Link / `reo://protocols/{id}`. |
| **QA-07** | **Edge-to-Edge & Keyboard** | Inspect every role screen on Android 15 gesture navigation + 3-button navigation; open keyboard in Study Title, Reviewer Remarks, and Chair Synthesis Notes. | Zero overlap with status bar, notch, or bottom nav bar; active input scrolls visibly above keyboard; bottom nav hides while keyboard is active. |
| **QA-08** | **Hardware Back Button** | Press Back inside Confirm Modal → Slide-Over Drawer → Mobile Sidebar → Wizard Step 2 → Protocol Detail → Dashboard Root. | Pops layers strictly in order; never exits app accidentally from inner pages; Dashboard Root requires double-tap Back within 2s. |
| **QA-09** | **Dark Theme Prevention** | Enable Android System Dark Mode + OEM "Force Dark Apps" (MIUI/HyperOS & Samsung One UI) and inspect all 5 portals. | Canvas stays crisp `#faf8f8` Parchment, cards `#ffffff`, sidebar `#1a0505`, primary accents `#8B0000` with `>= 4.5:1` contrast (zero inverted muddy backgrounds). |
| **QA-10** | **Accessibility & Performance** | Set Android Display Font Scale to `200%`, enable TalkBack on Researcher Dashboard + Submission Wizard, measure cold start and memory on 4 GB RAM device. | Zero clipped labels or overlapping buttons at `200%` font scale; all icon buttons announce semantic `aria-label`; cold start `< 2.5s` on warm cache; WebView RSS `< 250 MB`; zero `console.log` spam in release build (`adb logcat`). |
| **QA-11** | **In-App Update Gate** | Bump `latest_version` and `minimum_version` on `/api/mobile/app-config` during QA. | `current < latest` shows dismissible update banner with SHA-256 download link; `current < minimum` displays blocking update screen until upgraded. |

---

## Summary of Immediate Next-Phase Kickoff Order

1. **Week 1 (Phase M1)**: Land `pdfjs-dist` canvas viewer, `color-scheme: light only`, `viewport-fit=cover`, `@fontsource` local fonts, Cloudflare R2 CORS update, `SecurityHeaders.php` + `.htaccess` (`.well-known/assetlinks.json` carve-out), `config/cors.php`, and `/api/mobile/app-config`.
2. **Week 2 (Phase M2)**: Scaffold isolated `mobile/` Capacitor 7 Android workspace (`ph.edu.wmsu.reo`), wire `capacitor-bridge.js` (Back stack, edge-to-edge insets, OR `@capacitor/camera`, `@capacitor-community/file-opener`), and verify on physical Android 12–15 phones.
3. **Week 3 (Phase M3)**: Add Sanctum Keystore session restore, `@capacitor/network` + foreground upload service + R2 multipart upload for files `> 6 MB`, and `.reo-apk` thumb-zone bottom navigation.
4. **Week 4 (Phase M4)**: Provision Firebase project, deploy `device_tokens` + pure-PHP `FcmService` + `SendPushNotificationJob` on Hostinger's existing 1-minute cron, and verify App Links + `reo://protocols/{id}` deep routing.
5. **Week 5 (Phase M5)**: Generate production keystore, enable R8/ProGuard + GitHub Actions release pipeline, pass all 11 Android QA gates (`QA-01`–`QA-11`), and publish signed `wmsu-reo-v1.0.0.apk` + SHA-256 checksum on `https://reo.wmsu.edu.ph/app` (with optional Play Store `.aab` follow-up).

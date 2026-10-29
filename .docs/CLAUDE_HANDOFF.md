# Claude Handoff — pmmauto-web

## Baseline

- Repository: `/Users/ucilmenangis/dev/pmmauto/pmmauto-web`
- Branch: `integration/owner-deadline-reports`
- HEAD: `2d5fe28122ae2d8774fa8908cc1f73148f682e31`
- Subject: `fix: harden password verification and document security controls`
- Commit includes backend hardening + documentation. No assistant attribution. Not pushed.
- Existing untracked user file preserved and excluded: `tests/Feature/Admin/PesananControllerTest.php`.
- Handoff changes are uncommitted documentation only. Backend hardening is already in the commit above; prior work did not run a migration, write the live DB, restart a server, or push. Future tasks may modify code or run these operations when explicitly required.

## Read first

1. `AGENTS.md`
2. `.docs/status_implementasi.md`
3. `.docs/PRD_FITUR_TERTUNDA.md`
4. `.docs/backend/konsep_api.md`
5. `API.md`

These files are canonical project context. Reconcile claims with executable code before extending behavior.

## Implemented behavior in current commit

- Slot gate uses strict business-time cutoff in WIB: combined `tanggal + jam_mulai` must be later than business now.
- Slot creation rejects past WIB dates and combined start `<=` business now. Form default/min dates use WIB.
- Elapsed slots cannot be edited or moved later.
- Owner can read the web panel; web mutations are admin-only.
- AJAX forms treat only 2xx as success. Non-2xx responses use the error path, expose validation/API messages, and preserve form/modal state. Success closes/resets only on 2xx.
- `User` password cast hashes new values. API/web login verifies bcrypt, Argon2id, and Argon2i through the shared verifier; no unsafe plaintext-login fallback.
- New/changed passwords are limited to 8–72 UTF-8 bytes.
- Legacy password backfill migration is idempotent: `database/migrations/2026_09_22_000001_hash_existing_user_passwords.php`.
- Reports use inclusive business-zone dates, defaulting from the first day of the current month through today; future dates, inverted effective ranges, and ranges over 366 inclusive days are rejected.
- Application, `.env` example, and test locale default to `id`.

## Safety caveats

- Existing plaintext accounts fail login until the backfill migration is applied.
- For an existing database: take a backup, then run `php artisan migrate`.
- NEVER run `php artisan migrate:fresh` against an existing database. It is destructive and only belongs on a fresh/demo database.
- The password migration has no safe downgrade path and is irreversible in practice.
- Legacy plaintext longer than 72 bytes is hashed with Argon2id, with Argon2i fallback.
- An already-bcrypt-hashed legacy value over 72 bytes may have a discarded suffix; the suffix cannot be recovered. Same-prefix values can become equivalent and require reset/recovery policy.
- Legacy plaintext that coincidentally looks like a recognized hash is ambiguous; migration preserves it. Do not add plaintext-login fallback or claim this rare case is fixed.

## RBAC contract

| Surface | Allowed behavior |
|---|---|
| Deadline API `GET` | Admin and pemilik read access |
| Deadline API `POST` set/reschedule | Admin only; `PesananDeadlinePolicy` rejects owner writes with `FORBIDDEN` |
| Reports API `GET` | Admin and pemilik |
| Customer mobile APIs | Customer role only, scoped to own data |
| Web panel | Owner read-only; admin performs web mutations |

## Verification evidence

Verified before handoff:

- `php artisan test`: **111 passed, 0 failed, 585 assertions**, PHPUnit SQLite `:memory:`.
- `npm run build` passed earlier after the JavaScript change; not rerun for this handoff.
- Headless Chromium exercised 422 retained form/modal/error behavior and 200 success/close/reset behavior.
- Read-only live GET checks returned: slot dates `200`, protected reports `401`, dashboard `302`, login `200`. Served revision was not confirmed, so do not treat those live responses as proof of deployed revision.
- Documentation `git diff --check` passed.
- Staged patch whitespace check passed.

Not performed for this work:

- No live DB migration or DB write.
- No server restart.
- No push.
- No commit for this handoff.

## Commit scope

Grouped paths changed by `2d5fe28122ae2d8774fa8908cc1f73148f682e31`:

- Documentation: `.docs/PRD_FITUR_TERTUNDA.md`, `.docs/backend/konsep_api.md`, `.docs/status_implementasi.md`, `API.md`.
- Environment/config/test harness: `.env.example`, `config/app.php`, `phpunit.xml`.
- Auth: `app/Http/Controllers/Api/V1/AuthController.php`, `app/Http/Controllers/Auth/LoginController.php`.
- Password validation: `app/Http/Requests/Admin/UpdateProfilAdminRequest.php`, `app/Http/Requests/Api/V1/RegisterRequest.php`, `app/Http/Requests/Api/V1/UpdateProfilRequest.php`.
- Password support: `app/Rules/MaxPasswordBytes.php`, `app/Support/PasswordVerifier.php`, `database/migrations/2026_09_22_000001_hash_existing_user_passwords.php`.
- Tests: `tests/Feature/Admin/ProfilTest.php`, `tests/Feature/Admin/SlotScheduleTest.php`, `tests/Feature/Api/V1/AuthTest.php`, `tests/Feature/Api/V1/ProfilTest.php`, `tests/Feature/Auth/LoginTest.php`.

## OMP context

A user-level OMP guidance file was created at `~/.omp/agent/AGENTS.md`. Its habits become active next OMP session. Native OMP guidance shadows Claude user context only inside OMP. It carries repository/commit discipline, verification/ambiguity/review habits, prose defaults, and editorial defaults; it excludes Claude-only Graphify/RTK guidance. No OMP checkout or commit was created.

## Next safe action

Read the five canonical files listed above, inspect the current worktree, and reconcile any new request against `HEAD`. For a real existing database deployment, back up first and run `php artisan migrate`; never substitute `migrate:fresh`. Preserve the untracked user test file unless the user explicitly asks otherwise.

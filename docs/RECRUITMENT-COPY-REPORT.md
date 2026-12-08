# Recruitment: copied feature and endpoints (report)

Status: copied into hris-backend, **not committed, not run**. hris-backend has no `vendor/` yet, so nothing has been
booted or tested. Checks done: `php -l` on every changed file, every `App\Recruitment` class reference resolves (one
docblock mention excepted), no access-key collisions with the other HRIS key files.

## 1. What was missing

The recruitment process (PTK, candidates, interviews, psychotest, MCU, offering, onboarding, C&B approval) lived only in
`api-portal-recruitment`. hris-backend reached it through a proxy, `recruitment-portal/{path}`, which forwarded HR calls to
the portal over HTTP. The proxy only allowed 25 path segments and needed the portal to be running.

The copy brings the HR side of the process into hris-backend and removes the proxy.

## 2. What was copied

| Part | Where in hris-backend | Notes |
|---|---|---|
| Controllers, models, requests, resources, enums, support classes, jobs, mail, casts, traits | `app/Recruitment/**` (355 files) | Namespace `App\Recruitment`. Audit, Console, Providers and HTTP Kernel not copied. |
| Recruitment routes (HR block) | `routes/web-hris/recruitment.php` | 240 route declarations, loaded inside the bearer-token + access group of `routes/api.php`. |
| Access keys | `config/access_routes/recruitment.php` | 322 entries (one per method + URI). |
| Config | `config/recruitment.php` | Copied unchanged. |
| Container values | `app/Recruitment/Providers/RecruitmentServiceProvider.php` | Replaces the portal's `db_*`, `app_salt` and token bindings. |
| Database connection | `config/database.php`: `talent_recruitment` | Uses `DB_*` from `.env`. |
| Middleware alias | `bootstrap/app.php`: `recruiter.owns` | Copy of the portal's `EnsureRecruiterOwns`. |
| Localhost settings | `.env` (gitignored): 16 `DB_*` lines | `root`/`root` on `127.0.0.1`, databases as on the local server. |

Removed: `recruitment-portal/{path}` route, `RecruitmentPortalController::forward()`, `RecruitmentPortal` HTTP service,
`config/hris_portal.php`, `RecruitmentPortalTest`. `recruitment-recruiters` stays.

## 3. Endpoints copied (HR side)

All paths are under `/api/`. Counts are per method (from the access map).

| Segment | Total | Methods |
|---|---|---|
| candidates | 99 | GET 41, POST 31, PUT 15, DELETE 9, PATCH 3 |
| interviews | 19 | GET 7, POST 5, PUT 4, DELETE 3 |
| offering-proposals | 17 | POST 12, GET 3, DELETE 1, PATCH 1 |
| talent-requests (PTK) | 16 | GET 7, POST 5, PUT 3, PATCH 1 |
| onboardings | 14 | GET 6, POST 7, PATCH 1 |
| psikotes | 11 | POST 6, GET 4, PATCH 1 |
| applied-candidates | 10 | POST 5, GET 3, PUT 1, DELETE 1 |
| recruitment-form-templates | 10 | GET 5, POST 3, PUT 1, DELETE 1 |
| recruitment-templates | 8 | GET 4, POST 2, PUT 1, DELETE 1 |
| mcus | 8 | POST 4, GET 2, PATCH 2 |
| talent-pools | 9 | GET 3, POST 3, PUT 1, DELETE 2 |
| shortlist | 6 | GET 4, POST 2 |
| technical-tests | 6 | GET 3, POST 2, PATCH 1 |
| document-administrations | 6 | POST 4, GET 2 |
| interview-kriteria | 6 | GET 3, POST 1, PUT 1, DELETE 1 |
| interview-template | 6 | GET 3, POST 1, PUT 1, DELETE 1 |
| alasan | 6 | GET 3, POST 1, PUT 1, DELETE 1 |
| lab | 6 | GET 3, POST 1, PUT 1, DELETE 1 |
| mcu-template | 6 | GET 3, POST 1, PUT 1, DELETE 1 |
| dokumen | 5 | GET 2, POST 1, PUT 1, DELETE 1 |
| hubungan | 5 | GET 2, POST 1, PUT 1, DELETE 1 |
| sumber-kandidat | 5 | GET 2, POST 1, PUT 1, DELETE 1 |
| recruitment-cost | 5 | GET 2, POST 1, PUT 1, DELETE 1 |
| recruitment-forms | 3 | GET 1, PUT 1, DELETE 1 |
| recruitment-dashboard | 3 | GET 3 |
| candidate-database | 3 | GET 3 |
| cnb-approvals | 4 | GET 2, POST 2 |
| offerings | 4 | GET 2, POST 2 |
| surat-perusahaan | 4 | GET 2, PUT 1, DELETE 1 |
| recruitment-sla | 2 | GET 1, PUT 1 |
| atasan, karyawan, lokasi, posisi, struktur-organisasi, tipe-karyawan, candidate-forms, contract-letters, interviewer, vacancy | 1 each | GET |

Total: **322** endpoints.

## 4. Endpoints that stay on the portal (not copied)

About 80 portal routes are not HR endpoints and were left on `api-portal-recruitment`:

- `portal/*` (49): the candidate's own site (profile, documents, CNB, offering signature, technical tests).
- `interview-form/*` (3) and `interview-review/*` (5): token links sent to interviewers.
- `apply`, `jobs`, `source-info`: public candidate pages.
- `internal/*` (5), `mss/*` (5): called by other apps with their own keys.
- `cron` (1), `sanctum` (1), `_ignition` (3): infrastructure.
- `provinsi`, `posisi` (public lookups): HRIS has its own.

## 5. Behaviour changes to know about

1. **Access rules.** The portal checked keys through its own access service. HRIS checks them with `CheckAccess` against
   `config/access_routes/recruitment.php`. A route with no key of the portal got the HRIS menu and button of its method
   (the old proxy's rule): e.g. `DELETE alasan/{alasan}` needs `hris_web.recruitment.recruitment_process.delete`.
2. **Recruiter ownership** is still enforced by `EnsureRecruiterOwns`, unchanged.
3. **Responses are plain JSON.** The portal encrypted answers for non-Postman clients; the copied base controller no
   longer does, because HRIS reads plain JSON.
4. **Client change.** The prototype called `/hris-api/recruitment-portal/...` with a session cookie
   (`prototype/server/67-hris-recruit-ptk.js`). These routes are now under `/api/...` with a bearer token, so that
   client must change.

## 6. Open items

- **Access keys** must exist in the api-users-new catalog (`hris_web.recruitment.*`). Keys were taken from the portal's
  own route rules; the menu-based keys (section 5.1) are my mapping.
- **Menu guesses.** `recruitment-templates` maps to `recruitment_process`. `recruitment-form-templates` and
  `recruitment-forms` map to `recruitment_form_template` and `recruitment_form`, the menus the local configuration
  screens use.
- **Duplicate writers.** `mst_recruitment_form_template` and related tables are now written by both the local
  configuration routes (`rds/master/{name}`) and the copied `recruitment-form-templates` routes.
- **Route patterns.** The portal's global `Route::pattern` rules (`id`, `item`, `payslip`) were not copied. Routes with
  those parameters without `whereNumber` accept any text.
- **Migrations.** None run. The localhost `talent_recruitment` database already has 79 tables, matching the portal's
  recruitment tables.
- **Tests.** The portal's test suite was not copied and not run.
- **Not yet done:** `composer install` in hris-backend, a boot check, and a run against the localhost database.

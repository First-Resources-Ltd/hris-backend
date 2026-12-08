# Access check (hris_web keys)

Every route behind `ValidateBearerToken` also runs `App\Http\Middleware\CheckAccess`. It refuses a call when the
user does not hold the access key of that route: a user whose menu or button is hidden in web-hris gets 403 from
the API too.

The keys and who holds them live in api-users-new (`docs/hris-web-access-keys.md` lists the 414 hris_web keys,
`docs/consumer-middleware.md` explains the client side). api-hris never reads the access tables.

## How it works

1. `ValidateBearerToken` checks the token and puts the caller's NIK on the request.
2. `CheckAccess` looks up `"<METHOD> <uri>"` in `config/access_routes.php`, e.g. `'DELETE agama'`,
   `'GET new_employee/{id}'`.
3. It asks api-users-new for the user's keys (`GET {USERS_API_URL}/api/access/me` with the user's own token) and
   caches them per NIK for 60 seconds (`config/access.php`, default cache store). A revoke takes effect within a
   minute.
4. The call goes through when the user holds the route's key (or one of them).

Map values:

| Value | Meaning |
|---|---|
| `'hris_web.hr_setup.agama.delete'` | needs that key |
| `['k1', 'k2']` | needs one of them: the endpoint serves several screens (dropdowns, shared forms) |
| `null` | any logged-in hris_web user (only `GET lokasi` and `GET posisi`, used by almost every screen) |
| `false` | no hris_web screen uses the route: refused |
| *(missing)* | refused, so a new route cannot go live unclassified |

Reads of an endpoint shared by several screens list the `view` key of every screen that uses it. Hiding a menu
then blocks its list, but not the dropdown of another screen the user can open. Writes always need the key of
the screen that owns the data, never a dropdown's.

## Modes: `ACCESS_CHECK` in `.env`

| Mode | Behaviour |
|---|---|
| `off` | no check at all |
| `log` (default) | never blocks. Writes `access would deny: <nik> <METHOD uri> ...` to `storage/logs/laravel.log` for every call `enforce` would refuse |
| `enforce` | 403 `{success:false, data:[], message:"Ops.. Access Denied"}`; 503 when api-users-new gives no answer and nothing is cached (it fails closed) |

Also needed: `USERS_API_URL` (api-users-new base, no trailing slash), e.g.
`USERS_API_URL=https://users-api.example.invalid/api-users-new/public`. With `php artisan config:cache`, run it again after
changing either value.

## Rollout

1. Deploy with `USERS_API_URL` set and `ACCESS_CHECK=log`. Nothing is blocked. Every hris_web account holds the
   role HRIS Full Access, so there should be no denials at all.
2. Use the app for a few days, then `grep "access would deny" storage/logs/laravel.log`. Each line is either a map
   entry to fix or a user who really lacks the key. `access check: users API ...` lines mean `USERS_API_URL` or
   api-users-new is wrong.
3. Set `ACCESS_CHECK=enforce`. Setting it back to `log` is the rollback.

Once enforced, a new hris_web account without a role or grants gets 403 everywhere. Give it a role when the account
is created.

## Adding or changing a route

1. The screen's key must exist in the access catalog (api-users-new). A new screen or button needs a new key
   registered first.
2. Add `'<METHOD> <uri>' => '<key>'` to `config/access_routes.php`, in the section of `routes/api.php` it belongs
   to. uri is written as in `routes/api.php`, without the leading slash and with `{param}` placeholders. The
   upload preview (`*_return`), templates and lists take the screen's `view` key. Writes take the button's key
   (`create`, `edit`, `delete`, `approve`, `import`, ...).
3. `php artisan test --filter=CheckAccessTest` fails while a token route has no map entry.

## Running the live checks

`php artisan test --filter=CheckAccessTest` checks the middleware against a faked users API, and that every token
route is in the map. It needs no database and no servers.

Before deploying, confirm the middleware against real servers. Use herd php82 (`php82` below); php84 breaks Carbon.
Paste only the last line (`N passed, M failed`) and any `FAIL` lines.

1. **api-users-new** (terminal 1): `cd api-users-new`, then `php82 artisan serve --port=8125`. Its `.env` already
   points at the dummy DB.
2. **api-hris** (terminal 2). Put this in `.env`:

   ```
   USERS_API_URL=http://127.0.0.1:8125
   ACCESS_CHECK=log
   ```

   Then run `php82 artisan config:clear` and `php82 artisan serve --port=8126`.
3. **Smoke test** (terminal 3, api-hris folder): `E2E_PASSWORD=... php82 tests/e2e/access_check.php smoke`.
   - It logs in as `E2E_NIK` (default 9900000001) and calls 11 read endpoints.
   - Expected: every call passes and there are no new `access would deny` lines.
   - It is read only.
4. **Enforce test:**
   1. Set `ACCESS_CHECK=enforce`, run `php82 artisan config:clear` and restart terminal 2.
   2. Run `E2E_PASSWORD=... E2E_TEST_NIK=<another hris_web user> E2E_TEST_PASSWORD=... php82
      tests/e2e/access_check.php enforce`.

   What it does:
   - It narrows the test user to `hris_web.hr_setup.agama.view` and `hris_web.payroll_setup.pph_template.create`.
   - It expects `/agama` 200, `/bank` 403, `DELETE /agama` 403 (sent with a nonexistent kode, so nothing is
     deleted), `/lokasi` 200 (a shared lookup) and `/approved_so/0` 403.
   - For the routes added at the web-hris paths it expects 403 on `DELETE /trn_posisi` `{id: 0}`,
     `PUT /pph_template` `{}`, `POST /npp_bpjs_kesehatan` `{}` and `POST /tingkat_pelanggaran` `{}`.
   - `POST /pph_template` `{}` must answer 400 "Nama is required!": the call got past the check and reached the
     handler.
   - It then restores the user's grants in a `finally`.

   Writes go to `trn_user_action`/`trn_user_role` in the access database; the API calls use invalid ids or empty
   bodies, so no HR data changes. The test user must not be the admin (`E2E_NIK`). api-hris caches a user's keys
   for 60 s, so don't run it for a user who called api-hris in the last minute. Afterwards set
   `ACCESS_CHECK=log` back, run `config:clear` and restart terminal 2.
5. **Reading failures:**
   - `access check: users API ...` in the log means `USERS_API_URL` is wrong or api-users-new is down.
   - A 403 on a smoke call means the map entry is wrong for a screen that uses it.

## Known gaps (2026-10-26)

- **Closed routes (`false`), no screen calls them:**
  - `users` (CRUD; accounts are managed in api-users-new)
  - `terminasi` writes
  - the allowance masters (`grup_tunjangan`, `komponen_tunjangan`, `kriteria_tunjangan`, `tunjangan`,
    `tunjangan_prestasi`)

  If another client needs one of them, add a key and a map entry.
- **Resolved 2026-11-18: Upload Attendance.** `GET attendance_template` needs `hris_web.ess.upload_attendance.view`.
  `POST upload_attendance` needs `hris_web.ess.upload_attendance.upload` or `.import`. The `upload` action is seeded
  by api-users-new `database/sql/2026-11-18-seed-hris-web-upload-attendance-upload.sql`: run it before deploying
  api-hris, or users holding only `upload` get 403.
- **Resolved: borrowed keys and SO approval.** The keys `payroll_setup.komponen_gaji.delete`,
  `payroll_setup.ptkp.delete`, `hr_setup.detail_perusahaan.delete`, `organization.so_setup.approve` and
  `.reject` are seeded (api-users-new `database/sql/2026-10-26-seed-hris-web-missing-keys.sql`, 419 actions) and
  the map uses them for `DELETE komponen_gaji`, `DELETE tipe_ptkp`, `DELETE trn_detail_perusahaan`,
  `POST approved_so/{id}` and `POST rejected_so/{id}`. web-hris has no button for any of the five yet. Deploy api-hris
  only after the seed has run on that database: a map entry that points at an unseeded key gives everyone 403.
- **Fixed 2026-10-26: web-hris write calls that had no api-hris route** (they failed with 405). Each now has a
  route at the path web-hris calls, and a map entry:
  - `DELETE trn_posisi` (same handler as `trn_posisi_form`)
  - `POST/PUT pph_template` and `pph_template_detail` (same handlers as `template_pph`, `template_pph_detail_gaji`)
  - `POST/PUT npp_bpjs_kesehatan` and `npp_bpjs_kesehatan_detail`: they drop `kode_provider` / `kode_perusahaan`,
    which are not columns, then call the `npp_bpjs_kes` / `npp_bpjs_kes_detail` handlers
  - `POST/PUT/DELETE tingkat_pelanggaran` (Violation Level): accepts `kode_pelanggaran` +
    `kode_tingkat_peringatan` and resolves `id_tingkat_peringatan_detail` itself. Delete has the same body and
    rule as `tingkat_peringatan_grup_bisnis` (only inactive rows).
- **Probable bug, not fixed:** `insert/update_tingkat_peringatan_grup_bisnis` validate `kode_grup_bisnis` against
  `PerusahaanModel`. On the dummy DB no grup bisnis kode is a company kode, and all 12 existing rows point at
  `mst_grup_bisnis`, so those two routes refuse every real grup bisnis. The new `tingkat_pelanggaran` routes check
  `GrupBisnisModel`.
- The HR endpoints of Recruitment Process (routes/web-hris/recruitment.php) are checked here too: their keys are in
  config/access_routes/recruitment.php, copied from api-portal-recruitment. The New Employee endpoints that
  Recruitment Process reuses have their keys in this map as well.

# Dinas target options, delegated access and golden tickets

Frontend integration: the handover note was removed from `docs/handover/`. Read it from git history with `git show 5279e918:docs/handover/2026-11-04-dinas-target-access-golden-ticket-frontend.md` (api-hris).

This API contract applies to the new `trn_dinas_new` flow in ESS and HRIS. It does not change legacy dinas endpoints. Configuration is shared: a permission or ticket maintained through either API affects both.

## Employee options

`GET /api/employee_option?text=&page=1&limit=50` returns active employees the authenticated caller may select. The actor is derived from the bearer token. A query/body `requester_nik` cannot impersonate someone else. Search matches NIK or name. Limit is 1–100; pagination occurs after authorization and deduplication.

```json
{
  "success": true,
  "data": [{"nik": "2026000002", "nama": "Employee B", "is_golden_ticket": true}],
  "current_page": 1,
  "total_page": 1,
  "total": 1
}
```

ESS includes self and active explicit NIK targets. HRIS employee options also include eligible superiors on the caller's actual organization ancestor branches. Requester letter group must be C–H; target letter group must be higher and at most H. C1 and C5 are both C. Vacant/equal-grade seats do not stop traversal. Current assignments use `start_date <= today` and `end_date IS NULL OR end_date > today`. Employee grade comes from the existing latest job-grade history relation, not the organization seat's grade.

An explicit A → B permission allows A to select B regardless of either grade. It gives B no reverse access and grants no transitive access. A golden ticket exempts its holder from approval but does not let other employees select them.

## Submission and ownership

Both APIs expose employee `POST /api/dinas_request`, using the existing ESS trip payload and graph validation. The selected `nik` is the traveller, or the sponsor when `employee_travels = 0`. Omitted/empty NIK defaults to self. Permission is checked again at submission; hotel options also check target permission. `created_by` remains the actual caller. Employee trip/passenger identity and hotel grade follow the target, not the caller.

HRIS's existing OM `POST /api/trn_dinas` and `/api/dinas_employees` retain access to any active target and their existing route permissions. Having OM authority does not broaden the employee endpoint's target policy.

HRIS employee form and request endpoints:

- GET `/api/dinas_request/types`, `/locations`, `/operators`, `/hotels`, `/companies` (each under `/api/dinas_request`).
- GET `/api/dinas_request`: trips created by or involving the caller as traveller; candidate trips excluded.
- GET `/api/dinas_request/detail?id=...` and `/file?id=...&file_path=...`: requester, traveller or assigned approver only. Files must belong to the visible trip or its authorized booking round. Files use the existing JSON base64 envelope.
- PUT `/api/dinas_request/header`.
- POST/DELETE `/api/dinas_request/guest`, PUT `/api/dinas_request/passenger`.
- POST/DELETE `/api/dinas_request/destination`.
- POST/PUT/DELETE `/api/dinas_request/transport` and `/hotel`.

Only the requester edits. Employee editing uses ESS's field allowlists and booked-row/closed-trip/cancellation checks, not OM privileged editing. Removing a target grant does not erase ownership of an existing request. This scope adds no HRIS employee cancellation, finish or booking endpoints; existing OM lifecycle endpoints keep their permissions.

## Configuration CRUD

Both APIs expose these resources:

| Resource | POST payload | Unique identity |
| --- | --- | --- |
| `/api/dinas_target_access` | `{"requester_nik":"2026000001","target_nik":"2026000002","active":1}` | requester_nik + target_nik |
| `/api/dinas_golden_ticket` | `{"nik":"2026000002","active":1,"for_dinas":1,"for_leave":0,"for_medical":0}` | nik |

The target-access table is now `mst_dinas_special_access` (renamed from `mst_dinas_target_access`), and its code is `DinasSpecialAccessModel`/`DinasSpecialAccessService`. The URL `/api/dinas_target_access` and its access keys keep the old name so existing clients and stored role grants keep working.

A golden ticket now covers up to three request types, each switched by a boolean: `for_dinas`, `for_leave` (cuti and izin) and `for_medical`. All three are optional on create. A new ticket that omits them gets `for_dinas=1`, `for_leave=0`, `for_medical=0`, so existing clients keep creating Dinas tickets. A ticket with every type off is refused with 422, on create and on update. The resource keeps the name `dinas_golden_ticket` and its access keys, although the table is now `mst_golden_ticket`. The frontend note for this change was removed; read it with `git show 5279e918:docs/handover/2026-11-10-golden-ticket-all-requests-frontend.md`.

For each resource: GET root lists entries, POST root creates, GET `/{id}` shows one, PUT `/{id}` updates NIK fields/active state, and DELETE `/{id}` deactivates. GET list accepts page, limit, active and text filters; target access additionally accepts requester_nik and target_nik. Lists/details include inactive records for authorized readers. Reactivate an inactive row with PUT `{"active":1}` instead of creating a duplicate. NIKs must exist; target-access self-pairs are rejected. Audit and id fields are server-controlled. Delete preserves the row and its original creator.

Each action requires its exact access key:

| API | Feature keys | Actions |
| --- | --- | --- |
| ESS | `ess_mobile.dinas.dinas_target_access`, `ess_mobile.dinas.dinas_golden_ticket` | view, create, edit, delete |
| HRIS | `hris_web.ess.dinas_target_access`, `hris_web.ess.dinas_golden_ticket` | view, create, edit, delete |

GET list/detail requires view; POST create; PUT edit; DELETE delete. No new admin role is created. The configuration guard checks effective keys from `api-users-new` even with `ACCESS_CHECK=off` or `log`. Its cache is specific to the actor/token and uses the existing access cache TTL. Changes to assigned access may take that TTL to appear. Catalog seeding alone grants nobody access. Do not attach these keys automatically to ESS's default role, which is assigned during ordinary login.

Controller successes/failures use `jsonTrue()`/`jsonFalse()`. Configuration validation returns 422, missing action keys 403, unauthenticated access 401, missing records 404, duplicate identities 409, and unavailable permission authority 503. Option successes use the pagination envelope above; configuration successes contain `data` (a paginator for a list, a row for create/update/detail, null for delete).

## Golden approval

The selected traveller/sponsor's active ticket with `for_dinas` on skips superior approval, including reapproval after an edit. A ticket holder needs no configured superior. Another person's ticket, including the submitter's, does not exempt the selected target.

Automatic approval writes both superior and final timestamps and records the real actor. Approval history uses `step=superior`, `action=approved`, `is_auto=1`, `reason=Golden ticket exemption`. This records an exemption, not a decision by an absent superior. Employee attendance synchronizes inside the trip transaction; guest-only trips still have no employee attendance. Superior emails are skipped for completed approval.

Non-golden requests retain the flow's superior requirements (ESS requires both superior fields; HRIS requires one). Removing a ticket does not rewrite approval history. Adding a ticket does not automatically approve already-pending trips. Membership is checked when a request is created or an edit triggers reapproval. If a ticket has been revoked and an edit would leave the request with no approver, the edit fails and the transaction rolls back. Golden tickets do not bypass other trip validation or cancellation approval.

## Manual rollout

No SQL is executed automatically by the application or by the isolated tests.

1. Review `docs/sql/2026-11-04-dinas-target-access-golden-ticket.sql`, replacing `__ESS_MASTER__`, `__HR_MASTER__`, `__ESS_TRANSACTION__` with environment schema names. Its read-only preflight checks nullable `approver_nik`. The candidate-trip release already made it nullable; only review the commented ALTER if the actual environment still reports NOT NULL. No superior-less ticket submission works against a NOT NULL column.
2. With separate database authorization, create the two shared master tables once. Both API copies of this SQL describe the same tables. Golden tickets moved from `mst_dinas_golden_ticket` to `mst_golden_ticket` (with the `for_dinas`, `for_leave` and `for_medical` flags) in `docs/sql/2026-11-10-golden-ticket-all-requests.sql`, which also copies old rows as Dinas tickets. Run it before deploying the code that reads the new table. After both APIs are deployed, run `docs/sql/2026-11-10-drop-mst-dinas-golden-ticket.sql` to drop the old table; dropping it earlier breaks the previous release.
   To rename `mst_dinas_target_access` to `mst_dinas_special_access`, review and run `docs/sql/2026-11-18-rename-dinas-target-access.sql` before deploying the code that reads the new name. It leaves a view under the old name so the previous release keeps working. After both APIs are deployed, drop that view.
3. Review `docs/sql/2026-11-04-dinas-access-catalog-seed.sql`, substitute `__ACCESS__`, then apply it with separate authorization. Verify 16 catalog actions. Use existing access management to assign desired actions to the intended users; the seed creates no user/role grants.
4. Confirm shared HR-master `approval_email_token` exists from the existing ESS email release. HRIS requires `ESS_APPROVAL_LINK_BASE` set to the public ESS application base, `ESS_APPROVAL_LINK_TTL_HOURS` defaults to 72, and optional `HRIS_WEB_URL` supplies the details link. Approval links continue to use ESS's existing handlers and revision checks. Configure mail using the existing HRIS mail settings. A mail failure is logged after commit and cannot undo the request.
5. Release both APIs together so the common final-approval history and reapproval behavior agree. Legacy OM status backfills and historical data rewriting are outside this change.

The isolated tests verify rules, ownership, response helpers and route wiring with fake persistence/HTTP/mail. Live DDL, deployed schema, real CRUD persistence, SMTP delivery and production access assignment require separate verification.

## Verification record (2026-11-04)

- ESS selected database-free checks: `OK (52 tests, 465 assertions)`; the separately isolated legacy target-refusal regression: `OK (1 test, 1 assertion)`.
- HRIS feature checks, including request validation and actual approval-email rendering: `OK (51 tests, 232 assertions)`.
- The broader HRIS run that includes the existing `CheckAccessTest` fails its route-map completeness check: `Tests: 61, Assertions: 252, Failures: 1.` The six missing mappings already exist in HEAD: `GET saldo_medical`, `DELETE grup_komponen_gaji`, `DELETE komponen_pph`, `DELETE kpp`, `DELETE template_gaji`, `GET poh_by_nik/{nik}`. This change does not assign permissions to those unrelated routes. The passing 51-test HRIS feature run does not include that pre-existing test class.
- Independent review produced actionable findings about the HRIS transaction-schema binding, email constructors, validation response handling and list filters; each was reproduced and fixed with regression coverage. The reviewer could not finish its whole-tree review because its tool session reached a usage limit, so this is a partial independent review, not a clean full review.
- No database tests, table/seed execution, live mail delivery, commit or deployment was performed.

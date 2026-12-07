# docs

Index of this folder. Handover notes and finished plans were removed in 2026-11; read a removed file with `git show <commit>:<path>` (see the pointers inside the docs that mention them).

## Cross-cutting

| File | What it covers |
|---|---|
| [access-check.md](access-check.md) | `CheckAccess` middleware and the `hris_web` keys |
| [fe/access-check.md](fe/access-check.md) | Access check guide for the web-hris frontend |
| [dinas-target-access.md](dinas-target-access.md) | Dinas target options, delegated access and golden tickets (the owner copy; api-employee-self-service points here) |
| [dinas-world-locations-seed.md](dinas-world-locations-seed.md) | Airport, port and station seed |

The two `access-check.md` files in this repo and in api-employee-self-service are not copies: they describe different key sets (`hris_web` and `ess_mobile`).

## api/: endpoint contracts

| Path | What it covers |
|---|---|
| `api/ess/` | Endpoints that HRIS offers for ESS data: Dinas (Office Management side), medical, leave generation, employees, family |
| `api/employee/` | Unposting flows |
| `api/idp/` | IDP, lookups, reports, talent development (see its README) |
| `api/report/` | Report builder, its summary mode, PDC report builder (one row per employee, with a frontend handover), final tax slip report |
| [api/access_check_routes.md](api/access_check_routes.md) | Routes for web-hris paths |
| [api/talent_request_rule.md](api/talent_request_rule.md) | PTK rule per company |
| [api/trn_new_employee.md](api/trn_new_employee.md) | New employee |

## Other

- `diagrams/`: draw.io diagrams for the Dinas flow and schema.
- `postman/`: report builder collections.
- `superpowers/specs/`: design documents (Dinas, report builder, medical template, IDP, access check).
- `superpowers/plans/`: only the Dinas add-ons Release B todo, which has an open item.
- `sql/`: see [sql/README.md](sql/README.md).

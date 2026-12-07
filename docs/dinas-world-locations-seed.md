# World transport locations seed (airports, ports, stations)

Starting data for `mst_transport_location` (types `AIRPORT`, `PORT`, `STATION`) and the cities they need in `mst_kota`. After this, OM keeps both tables up to date through the normal master CRUD. Nothing here is application code: three SQL files in `docs/sql/`, run by hand.

| File | Type | Source | Rows in file |
|---|---|---|---|
| `2026-11-05-dinas-airport-seed-world.sql` | `AIRPORT` | [OurAirports](https://ourairports.com/data/) (public domain): every airport with an IATA code | 9,052 |
| `2026-11-05-dinas-port-seed-world.sql` | `PORT` | UN/LOCODE (UNECE) via [datasets/un-locode](https://github.com/datasets/un-locode): function 1 (port) | 16,172 |
| `2026-11-05-dinas-station-seed-world.sql` | `STATION` | UN/LOCODE: function 2 (rail terminal) | 12,788 |

UN/LOCODE rows are taken when their status is approved (`AA AC AF AI AM AS RL`); 1,403 port and 381 station entries with another status are left out. Coordinates are **not** required and are not stored. Entries marked `X` ("to be removed") are dropped, and when a LOCODE has both a former-name row (`#`) and a current row, the current one is used.

## Run order and prerequisites

Run after `2026-10-31-dinas-masters.sql` and `2026-10-31-dinas-transport-seed.sql` (they create the tables, the location types and the hand-entered rows). The three files are independent and can run in any order; the later ones reuse the cities the earlier ones created.

Each file runs in one transaction and ends with `COMMIT`. Before it commits it prints two check rows:

- `*_missing` must be **0**: every source row is now in the master (by `kode`, or by `short_code` of its type).
- `*_in_file`, `*_now_in_master`, `*_total`, `kota_total` are the counts to compare.

To rehearse, change the final `COMMIT;` to `ROLLBACK;`.

`SET @seed_nik = NULL;` at the top fills `created_by` and `updated_by`. NULL was accepted on dev. Set it to a `mst_biodata.nik` if prod requires one.

Run it when nobody is editing cities. While a file runs, its `INSERT … SELECT` read-locks the `mst_kota` rows it reads, and a concurrent write to `mst_kota` can time out (seen on dev). A run takes a few minutes per file.

## What each file does

Nothing is hardcoded to a database row. Cities and provinces are looked up when the script runs, so the same file adapts to prod's own `mst_provinsi` and `mst_negara`, which are only read, never written.

0. The whole source list goes into a temporary staging table, and the locations of this type that already exist are copied into an indexed temp table. Checks against the big tables as plain `OR` joins get far too slow as they grow, so every lookup goes through a small indexed temp table instead.
1. **City of a row** = the name before the first comma plus the country code: `London, Essex` and `London` are both `London (GB)`. It is **reused** when `mst_kota` already has that name under a country with the same name (`mst_negara.nama`, English), or a `City (CC)` row from another world seed or an earlier run.
2. **Create the rest** as `mst_kota` rows named `City (CC)`. `kode` is `W` + the first IATA or LOCODE of that city; when that `kode` is taken, `W<IATA>-<CC>` (airports) or `X<LOCODE>` (ports, stations). Cities are only created for rows that will actually be inserted.
3. **Province** of a new city: the `mst_provinsi` in the same country whose name equals the region's name; otherwise the only one whose name contains it (or is contained in it); none or several found = the `(none)` province.
4. **Insert the locations** with `active = 1`. A location is skipped when its `kode` or its `short_code` (same type) already exists. A city may have many locations.

| Type | `kode` | `short_code` | `nama` |
|---|---|---|---|
| `AIRPORT` | `APT-<IATA>` | IATA | OurAirports name |
| `PORT` | `PRT-<LOCODE>` | LOCODE | `Port of <name>` |
| `STATION` | `STA-<LOCODE>` | LOCODE | `<name> Station` |

Hand-entered rows (for example `PRT-TPK`, `STA-GMR`, `APT-CGK`) stay untouched. Their `short_code` is empty or a KAI code, so a global row can sit next to one in the same city: `PRT-IDJKT` is added to `JAKA` beside `PRT-TPK`.

## Known limits

- **One city per name and country.** Matching is exact (case and accent insensitive). Two different towns with the same name in one country share a city row (for example both Concords in the US), and all their locations appear under it.
- **Country names must match.** An existing city is reused only when its country's `mst_negara.nama` equals the English country name. Dev has names like `Jerman`, `Prancis`, `England` and `Skotlandia`, so cities in those countries are created next to the existing ones instead of reused. Prod's `mst_negara` decides how often this happens.
- **Provinces are mostly `(none)`.** On dev, 30,241 of 31,997 new cities are on `(none)`. Indonesia is the exception: 251 of 344 new Indonesian cities got a province (the 93 left are mostly ports, terminals and anchorages, not towns). For the United Kingdom and the United States none matched, because dev's `mst_provinsi` has 91 rows. Prod's fuller table should match more. Hotels match a trip's city *or its province* (`DinasEmployeeRequestController::hotels`), so a province-level hotel only reaches the cities that have a real province.
- **Not one row per station.** UN/LOCODE lists places that have a rail terminal, not each station. A big city has one `<city> Station` row, not Gambir, Senen and so on. Add individual stations through OM CRUD, as for the existing `STA-*` rows.
- **Small airfields are included.** All OurAirports rows with an IATA code are in, including small airfields, seaplane bases and heliports.
- **City list size.** `mst_kota` grows from 1,994 to about 34k rows on dev. The location lookup (`/api/dinas_request/locations`) filters by `kode_kota`, which is indexed, and took about 60 ms on dev. The default `GET /kota` is paged and fast (search about 70 ms). The grouped mode of `GET /kota` (`kategori=...`) loads **every** city with its province and country and sorts them in PHP, about 1.4 s of raw SQL on dev for 34k rows; any screen that uses it will get slower. I did not find or check which screens call it.

## Dev result

| | Before | After |
|---|---|---|
| `mst_kota` | 1,994 | 33,991 |
| `mst_transport_location` | 69 | 38,041 (9,054 airports, 16,181 ports, 12,799 stations, 7 bus terminals) |

Each file was first run with `ROLLBACK`, then committed on dev, and a second run was checked to insert nothing. Hand-entered rows were not changed (42 airports, 9 ports, 11 stations, 7 bus terminals). Every location points at an existing city and every seeded city has a location.

## Rollback

Each file ends with a commented `DELETE` for its locations, by `kode` prefix and the date it ran. Delete locations first, because they point at the cities. Then delete the `mst_kota` rows created that day that no location uses any more, after reviewing the list. Nothing references the new rows until dinas trips are booked against them (or hotels are attached to the new cities), so do this before then.

## Regenerating

The files were produced by throwaway scripts that are not in the repo. To refresh from newer source data, regenerate the files and keep the same rules (city key, `kode` scheme, skip rules, indexed lookups) rather than editing 9–16k lines by hand.

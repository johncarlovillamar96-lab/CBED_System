# Supabase migration verification

December 11, 2026 · `feature/supabase-migration`

## Source and test environment

- Inspected the recovered SQL backup and queried local MariaDB 10.4.32 using read-only queries. The live database and the isolated MariaDB migration baseline both had 32 tables, 51 foreign keys and 113 indexes. The column names, types and nullability matched. The live counts were 558 farmers, 1,697 carabaos and 39 cooperatives.
- Ran all 47 Laravel migrations in both local MariaDB fixture database `cbed_compat_fixture_20261211` and Supabase private schema `cbed_fixture` in the Free Singapore project `cbed-system-test`.
- Ran the read-only transfer comparison from this PC over the Singapore Session pooler with `sslmode=verify-full` and the Supabase CA certificate.
- Compared the PostgreSQL fixture with the MariaDB fixture across all 32 tables. The first transfer added supporting indexes that MariaDB creates automatically. Repeating the transfer reported matching rows and covered indexes. The 47 migration names matched, with each database retaining its own migration IDs and batches.

## Synthetic transfer results

| Table | MariaDB | PostgreSQL |
| --- | ---: | ---: |
| `users` | 1 | 1 |
| `cooperatives` | 1 | 1 |
| `farmers` | 1 | 1 |
| `carabaos` | 2 | 2 |
| `mating_records` | 1 | 1 |
| `calves` | 1 | 1 |
| `milk_records` | 1 | 1 |
| `nature_of_exits` | 1 | 1 |
| `semen_bulls` | 1 | 1 |
| Other application tables | 0 | 0 |
| `migrations` baseline | 47 | 47 |

All fixture business-row fingerprints matched. This included the Laravel password hash, an animal's link to its dam, explicit IDs, decimal milk quantities, a JSON value and null fields. New farmer IDs exceeded the imported ID. The transfer enforced foreign keys and checked primary keys and unique indexes.

## Application and security checks

- The fixture smoke test passed 23 of 23 routes on each engine. It also verified HTTP login/logout, mixed-case duplicate account validation, a farmer write and activity capture, the Athena monthly milk total, a second connection waiting on a locked farmer row, Excel export, a repeated cooperative directory import, a cooperative workbook BCS sheet, and monitoring-to-BCS propagation.
- The Supabase Security Advisor initially flagged 57 activity trigger functions with mutable search paths. After pinning their paths to the application schema and PostgreSQL built-ins, the advisor reported no findings. Performance flagged unused indexes in the small fixture. They were retained for the application and real workload. The `anon`, `authenticated` and `service_role` roles had neither schema usage nor select privileges on fixture farmers and animals.
- PHP syntax checks and `git diff --check` passed. Both PostgreSQL PHP extensions loaded using CLI flags. The shared XAMPP PHP configuration still needs to be enabled for normal CLI and Apache use.
- All standalone SQLite checks passed after updating stale assertions and fixtures, including the forwarded-HTTPS account access check. SQLite dashboard date expressions now use its native date functions. The account access test uses the migration baseline and tests web access with the engine-specific activity capture middleware excluded. MariaDB and PostgreSQL smoke tests verify activity capture.

## Pre-production readiness

| Requirement | Status | Evidence |
| --- | --- | --- |
| SQLite failures | PASS | All 13 standalone checks passed, including account access with forwarded HTTPS. The 23-route MariaDB and Supabase fixture runs also passed. |
| Tracked SQL backup audit and cleanup plan | PASS | All three dumps contain farmer and user data and a password hash. A targeted plaintext credential scan found no matches. The migration guide includes an approval-gated cleanup plan. |
| Supabase table inventory | PASS | All 32 expected tables remain in the private `cbed_fixture` schema. The two synthetic animal rows remain. |
| Table Editor | PASS | Opened `cbed_fixture.carabaos` in the signed-in dashboard and observed two synthetic rows. |
| Project Data API, RLS, permissions, and SSL | PASS | Saved the project Data API switch in the off position. All 32 tables have RLS enabled. No CBED table has API-role data grants. Dashboard SSL enforcement is on. The Singapore Session pooler negotiated TLS 1.3 with `verify-full` and rejected a plaintext probe before authentication. |
| Backup and restore drill | PASS | The custom archive was exported over verified TLS and restored into a disposable, loopback-only PostgreSQL 17 instance. Verified 32 tables with RLS, 47 migrations, 51 foreign keys, both animals, their dam relationship, and the 7.75 milk total. The local instance was stopped. |
| Workbook, search, duplicates, and collation | PASS | Synthetic cooperative XLSX re-import, BCS worksheet import, case-insensitive accented name search, literal wildcard handling, and mixed-case duplicate account validation passed. Accentless `pena` matched `Peña` in MariaDB but returned zero matches in PostgreSQL. |
| Laptop instructions | PASS | The guide lists the session pooler, device login, CA, Laravel setup, and read-only smoke check. The laptop itself has yet to be tested. |
| Dedicated test runtime | PASS | The Supabase smoke suite passed as `cbed_fixture_app` with RLS active. The role had no schema creation or migration ledger read privileges. Temporary login credentials were disabled after use. |
| Migration and verification docs | PASS | Runbook and results updated. |

## Before production

Verify the laptop connection and decide whether production searches require accent-insensitive matching. The [setup and rollback guide](SUPABASE_MIGRATION.md) covers production verification and the separate approvals for real-data upload and cutover. The MariaDB database, production environment, and original backup files were preserved. Git history was not rewritten and no changes were pushed.

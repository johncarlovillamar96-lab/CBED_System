# CBED System database migration

The Laravel application uses its existing accounts, authorization middleware, Blade pages, and database-backed modules with either MariaDB or PostgreSQL. Switch the server's `DB_CONNECTION` and connection settings to change database engines. PostgreSQL stores the CBED tables in a private application schema.

## Source audit

The recovered backup at `C:\MySQL_Backup\cbed_online_recovered_20261211.sql` is 9,615,745 bytes and contains 32 table definitions and 47 migration records. Read-only queries to local MariaDB 10.4.32 confirmed 32 tables, 558 farmers, 1,697 carabaos, and 39 cooperatives. The application migrations are the PostgreSQL schema baseline. The migration ledger's names are compared against the source, while PostgreSQL keeps the IDs and batches recorded when its own migrations ran.

| Area | Compatibility work |
| --- | --- |
| Schema | Laravel handles identity, foreign keys, nullable column changes, JSON, and decimal columns. Foreign-key introspection uses Laravel's schema builder. |
| Analytics | SQL date parts, monthly grouping, and conditional counts work across MariaDB and PostgreSQL. |
| Imports and monitoring | JSON extraction, JSON key checks, regex filters, and case-insensitive searches account for the PostgreSQL types and operators. |
| Athena | Existing authorization and predefined query plans apply. PostgreSQL queries run in a read-only transaction with a five-second statement timeout. |
| Transfer | The command covers all 32 application tables including the baseline. It verifies primary and foreign keys, unique indexes, counts, and fingerprints of all business rows. |

MariaDB's `utf8mb4_unicode_ci` and PostgreSQL's default collation differ in accent handling, sort order, and equality. The explicit substring searches use case-insensitive matching. All source account emails are lowercase. PostgreSQL login and account management normalize email case to preserve case-insensitive login and duplicate validation. Include mixed-case business identifiers, accented names, and ordering in acceptance testing. PostgreSQL also enforces numeric storage bounds and rejects zero dates and invalid JSON. Investigate any source values it rejects before cutover and preserve the original backup.

## Tracked SQL backup remediation

Each of the three tracked dumps under `storage/app/backups` contains farmer and user records, an email address and a password hash. A targeted scan found no matching plaintext database account statements or common secret-key formats. Treat the dumps as sensitive and reset credentials for the affected accounts if they may still be valid.

1. Preserve verified local backup copies in access-controlled storage. Record a hash for each copy. Keep the recovery dump outside the repository.
2. Review `git ls-files -- storage/app/backups`. Once approved, remove the three files from the index using `git rm --cached -- <exact-paths>`, then commit that change with the existing ignore rule. This keeps the on-disk copies.
3. Before a history rewrite, coordinate a push freeze, enumerate affected refs and renamed paths, and obtain explicit approval for the rewrite and publication. Use a fresh isolated clone and `git filter-repo --sensitive-data-removal --invert-paths --path <exact-path>` with a separate `--path` for every affected historical path. Verify with `git log --all -- <paths>` and `git rev-list --objects --all` before publishing any rewritten ref.
4. Coordinate re-cloning or cleaning collaborators’ copies and forks. Ask GitHub Support about affected pull-request references and cached views when eligible. The branch currently retains the original tracked backups and history. [GitHub sensitive-data cleanup](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository)

## Supabase test setup

1. Open the Free `cbed-system-test` project in Singapore. In **Connect**, copy the exact Session pooler settings for IPv4, including the host and the login in the form `role.project-ref`. Use the direct port 5432 endpoint if both networks have working IPv6. The application relies on prepared statements and session-scoped activity capture, so use a direct connection or Session pooler for both Laravel and transfer. [Connection methods](https://supabase.com/docs/guides/database/connecting-to-postgres)
2. Download the database CA certificate and save it outside the repository at a path without spaces. Enable database SSL enforcement under Database Settings. Use `verify-full` with the hostname from **Connect** and the appropriate CA chain. [SSL enforcement](https://supabase.com/docs/guides/platform/ssl-enforcement)
3. In **Integrations → Data API → Overview**, turn off **Enable Data API**. Keep the CBED schema out of exposed schemas. The application uses a PostgreSQL connection. [Securing your API](https://supabase.com/docs/guides/api/securing-your-api)
4. Create a dedicated migration login with a strong password using the dashboard or a secure `psql` session. Create a private schema owned by that login. The existing fixture schema has the same isolation setup. For a new empty destination, use the following example after creating `cbed_migrator` and substituting the intended schema name.

   ```sql
   CREATE SCHEMA cbed AUTHORIZATION cbed_migrator;
   REVOKE ALL ON SCHEMA cbed FROM PUBLIC, anon, authenticated, service_role;
   ```

5. On each Windows machine, run `php --ini` and enable `extension=pdo_pgsql` and `extension=pgsql` in its loaded XAMPP PHP configuration. Restart Apache and check the CLI with `php -m | Select-String pgsql`. On this PC both DLLs are available. To test in the CLI without editing the shared PHP configuration, use `php -d extension=pdo_pgsql -d extension=pgsql` in place of `php`.
6. Copy `.env.supabase-test.example` to `.env.supabase-test`. Set a separate application key and the PostgreSQL host, database login, password, database, schema, and CA file. Store the file locally. Check for inherited `DB_URL` or `DB_*` shell variables and use a fresh shell if they override the test file.

   ```powershell
   if (!(Test-Path -LiteralPath .env.supabase-test -PathType Leaf)) { throw 'Test environment file is missing.' }
   $env:APP_CONFIG_CACHE = 'bootstrap/cache/cbed-supabase-test.php'
   php artisan key:generate --env=supabase-test
   php artisan migrate:status --env=supabase-test
   php artisan migrate --env=supabase-test --no-interaction
   ```

   A missing migration table is expected on an empty schema. Verify the database and schema from a PostgreSQL session before migration. Keep the existing `.env` for normal local use. Run the isolated server with `php artisan serve --env=supabase-test --port=8001`.

7. Use a separate Laravel runtime login. Grant it schema usage, data access, and sequence usage after running migrations as the owner. For a production schema named `cbed`, run the following as its owner. Apply the corresponding grants to future objects and review the runtime privileges when adding modules.

   ```sql
   GRANT USAGE ON SCHEMA cbed TO cbed_app;
   GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA cbed TO cbed_app;
   GRANT USAGE ON ALL SEQUENCES IN SCHEMA cbed TO cbed_app;
   ALTER DEFAULT PRIVILEGES IN SCHEMA cbed
       GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO cbed_app;
   ALTER DEFAULT PRIVILEGES IN SCHEMA cbed
       GRANT USAGE ON SEQUENCES TO cbed_app;
   ```

   Laravel enforces application-level permissions for its users. If enabling PostgreSQL RLS for defense in depth, create policies explicitly for the dedicated runtime role and verify that the API roles lack schema and table access. Supabase Auth identities are independent of CBED accounts. Check the project Security and Performance Advisors after applying the schema and after any privilege changes. Confirm `current_user`, `current_schema()`, and the connection's SSL status on each machine.

## Transfer and verification

1. Create an isolated MySQL fixture database and run the Laravel migrations in it. Use `tests/postgres-compatibility.php --seed` with the fixture connection or populate it with approved anonymized data. Run the smoke script using fixture-only `DB_` variables to exercise that source first.
2. Set `CBED_TRANSFER_SOURCE_URL` in the PostgreSQL environment file to the fixture connection URL. For real migration after upload approval, use a read-only MySQL account against a consistent restored snapshot. Stop writes before taking the final source snapshot and keep the snapshot and its backup protected. Use URL encoding for reserved characters in a URL password.
3. Run comparison first. Until rows have been copied, value differences are expected on a populated source. Resolve schema, primary-key, unique-index or foreign-key discrepancies before proceeding.

   ```powershell
   php artisan cbed:transfer-postgres --env=supabase-test --schema=cbed_fixture
   php artisan cbed:transfer-postgres --env=supabase-test --schema=cbed_fixture --apply
   php artisan cbed:transfer-postgres --env=supabase-test --schema=cbed_fixture
   ```

   `--apply` loads only an empty destination in one PostgreSQL transaction, verifies the values and constraints, adds missing supporting indexes, and advances sequences. A repeat on matching data produces a verification report without recopying rows. Existing differing rows cause an error. The report prints row counts and match results without printing farmer details or password hashes. Preserve a copy of the successful report outside Git.
4. Run `php -d extension=pdo_pgsql -d extension=pgsql tests/postgres-compatibility.php` with fixture-only connection variables. Check login/logout, anonymous and lower-privilege access, CRUD and duplicate validation, dashboard totals, breeding/calf drop, milk, FHPR/MTD, monitoring propagation, activity logs, Excel outputs, and Athena against both engines. Preview and commit a representative anonymized workbook, review imported records, and reproduce the import with two sessions to verify duplicate handling under concurrency. Check the laptop separately.
5. Take and restore a PostgreSQL backup to verify recovery. Get explicit approval for any real-data upload and separate approval before switching the production connection.

Workbook uploads and exported files kept on local disks are outside the SQL transfer. Audit any persisted file paths and transfer authorized files through protected storage if historical downloads need to work on the replacement server.

## Backup and restore

Install PostgreSQL client tools compatible with the server version. Set the libpq variables `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER`, `PGSSLMODE=verify-full`, and `PGSSLROOTCERT`. Put the owner or backup-role credential in a private libpq password file and point `PGPASSFILE` at it. Run the backup to an encrypted location outside the repository. With RLS enabled, use a separate backup login authorized to assume the schema owner, and pass `-DatabaseRole <owner-role>`.

```powershell
./scripts/Backup-CbedPostgres.ps1 -Schema cbed -BackupDirectory 'D:/ProtectedBackups/CBED'
```

Check the printed SHA-256 hash and regularly test restoring an archive into an empty isolated PostgreSQL database. The archive defines the original schema name. Reapply role grants after restore and verify that the restore target is private before allowing application access.

```powershell
pg_restore --list 'D:/ProtectedBackups/CBED/cbed-YYYYMMDD-HHMMSSfff.dump'
pg_restore --exit-on-error --single-transaction --no-owner --no-privileges --dbname=cbed_restore_test 'D:/ProtectedBackups/CBED/cbed-YYYYMMDD-HHMMSSfff.dump'
```

Point the libpq connection variables at the isolated restore server before running `pg_restore`. Create the roles named in RLS policies as `NOLOGIN` on the restore target before restoring. Verify counts, foreign keys, representative values, and RLS, then reapply reviewed grants if the restored database will serve the app. Store database dumps and workbook files separately from source control and restrict access to them. Free plans require manual backups. [Supabase backup policy](https://supabase.com/docs/guides/platform/backups)

## Cutover, rollback, and multiple computers

After approval, stop web writes and background workers, capture the final MySQL snapshot, run the transfer into a private empty PostgreSQL schema, and compare the report. Save a protected copy of the working MySQL connection configuration. Update only the production server environment after approval, refresh Laravel's config cache, restart Apache and any long-running workers, then test login and representative modules.

To roll back, pause writes, snapshot PostgreSQL, and restore the saved MySQL `DB_*` settings. Run `php artisan config:clear` or rebuild the deployment's config cache and restart workers. If PostgreSQL received writes after cutover, reconcile those records before reopening the MySQL application.

### Connect the laptop to the Supabase test database

1. Open [Table Editor](https://supabase.com/dashboard/project/pzdamzitzcjhohrtodtz/editor?schema=cbed_fixture), select `cbed_fixture` in the schema selector, and open `carabaos`. The test data stays in that schema.
2. Copy the migration branch to the laptop using an approved code-only method. Install Composer dependencies and verify that `php -m` includes `pdo_pgsql` and `pgsql`. Enable both in the laptop PHP configuration if needed.
3. In Supabase **Connect**, select **Session pooler** and record the hostname and port. On this project the verified IPv4 route is `aws-1-ap-southeast-1.pooler.supabase.com:5432`. On the laptop check reachability with `Test-NetConnection aws-1-ap-southeast-1.pooler.supabase.com -Port 5432`.
4. Create a device-specific restricted login. An administrator can grant membership in the `cbed_fixture_app` runtime role, which carries the schema grants and RLS policies. Set the login's password through a secure administrative PostgreSQL session and store it in a password manager.

   ```sql
   CREATE ROLE cbed_laptop LOGIN INHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
   GRANT cbed_fixture_app TO cbed_laptop;
   ```

5. Download the CA from **Database → Settings → SSL configuration** to a local path without spaces. Copy `.env.supabase-test.example` to `.env.supabase-test` and set `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE=postgres`, `DB_USERNAME=cbed_laptop.pzdamzitzcjhohrtodtz`, `DB_PASSWORD`, `DB_SCHEMA=cbed_fixture`, `DB_SSLMODE=verify-full`, and `DB_SSLROOTCERT`. Use a local application key and avoid inherited production database variables.
6. Run the following commands from a fresh PowerShell session. The laptop uses the migrated schema as-is.

   ```powershell
   if (!(Test-Path -LiteralPath .env.supabase-test)) { throw 'Test environment is missing.' }
   $env:APP_CONFIG_CACHE = 'bootstrap/cache/cbed-supabase-test.php'
   php artisan key:generate --env=supabase-test
   php artisan tinker --env=supabase-test
   ```

   At the Tinker prompt, run `dump(DB::scalar('select current_schema()'), DB::table('carabaos')->count());`. Expect `cbed_fixture` and `2`. Exit Tinker and run `php artisan serve --env=supabase-test --port=8001` in the same shell.
7. Open `http://127.0.0.1:8001` and sign in with a synthetic account. Check that views agree with the PC. Local files, cache and sessions belong to each installation. To share sessions and workbook storage, run one HTTPS Laravel server and open it from both computers.

## Troubleshooting and Free Plan monitoring

- **Could not find driver**. Check the loaded PHP ini and enabled extensions in both CLI and Apache.
- **Tenant/user not found**. Copy the full Session pooler hostname and username from **Connect**. Multiple pooler hostnames can resolve in Singapore, and only your project's assigned host serves its tenant.
- **Certificate verification failure**. Verify the copied hostname and use the CA for that connection route. Confirm the Windows path in `DB_SSLROOTCERT` is accessible to PHP.
- **Tables not found**. Confirm `DB_SCHEMA`, the current environment file, and the role's schema privileges. Check for an overriding cached config or inherited `DB_URL`.
- **Access or query timeout**. Review role grants, application logs, project health and the session pooler connection count. Reconnect if the Free project has paused.
- **Transfer differences**. Keep the report, investigate the first mismatching table with schema metadata or controlled representative rows, and rerun the comparison before allowing writes.

The Free Plan includes 500 MB of database size. Monitor the Dashboard usage and also check server-side size with `SELECT pg_size_pretty(pg_database_size(current_database()));`. The SQL dump's size alone does not account for database overhead, indexes, or activity-log growth. [Database size](https://supabase.com/docs/guides/platform/database-size) · [Free Plan limits](https://supabase.com/pricing)

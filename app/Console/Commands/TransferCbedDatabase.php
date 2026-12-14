<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;

class TransferCbedDatabase extends Command
{
    protected $signature = 'cbed:transfer-postgres {--schema= : Confirm the destination application schema}
        {--apply : Copy into an empty destination. Omit to compare the databases without copying}';

    protected $description = 'Compare a CBED MySQL snapshot and a private PostgreSQL schema, or copy into an empty schema';

    private const TABLES = [
        'activity_logs', 'activity_row_changes', 'agricultural_contacts', 'bcs_records', 'calves',
        'carabaos', 'cooperative_product_records', 'cooperative_workbook_batch_files',
        'cooperative_workbook_batches', 'cooperative_workbook_import_sheets', 'cooperative_workbook_imports',
        'cooperatives', 'farmers', 'fhpr_records', 'health_records', 'mating_records', 'migrations',
        'milk_cbed_import_reviews', 'milk_contact_farmer_matches', 'milk_records',
        'monitoring_report_details', 'monitoring_reports', 'monitoring_submissions', 'mtd_records',
        'nature_of_exits', 'pending_cooperative_workbook_rows', 'private_farmer_workbooks',
        'semen_bulls', 'semen_usage', 'unmapped_cooperative_identifiers', 'unmapped_cooperative_records', 'users',
    ];

    public function handle(): int
    {
        $schema = (string) $this->option('schema');
        $target = DB::connection();
        if ($target->getDriverName() !== 'pgsql' || ! preg_match('/\Acbed(?:_[a-z0-9_]+)?\z/', $schema)
            || ! config('database.connections.cbed_transfer_source.url')) {
            $this->error('Set a dedicated MySQL source URL, select PostgreSQL, and confirm a private cbed schema with --schema.');

            return self::FAILURE;
        }

        $source = DB::connection('cbed_transfer_source');
        try {
            $source->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            $report = $source->transaction(fn () => $target->transaction(
                fn () => $this->compareOrCopy($source, $target, $schema)
            ));
        } catch (QueryException|PDOException $exception) {
            $this->error('Database operation failed. SQLSTATE '.$exception->getCode().'. No row values are shown.');

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Table', 'MySQL rows', 'PostgreSQL rows', 'Values', 'Primary key', 'Foreign keys', 'Indexes'], $report);

        return collect($report)->every(fn ($row) => $row[3] === 'match') ? self::SUCCESS : self::FAILURE;
    }

    private function compareOrCopy(Connection $source, Connection $target, string $schema): array
    {
        $apply = (bool) $this->option('apply');
        $target->statement($apply ? "SET LOCAL lock_timeout = '5s'" : 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if ($target->scalar('SELECT current_schema()') !== $schema
            || ! $target->scalar('SELECT current_schemas(false) = ARRAY[current_schema()]')) {
            throw new RuntimeException('The PostgreSQL search path must resolve only to the confirmed private schema.');
        }

        $sourceSchema = $source->getSchemaBuilder();
        $targetSchema = $target->getSchemaBuilder();
        $sourceTables = $sourceSchema->getTableListing($source->getDatabaseName(), schemaQualified: false);
        $targetTables = $targetSchema->getTableListing($schema, schemaQualified: false);
        if (array_diff(self::TABLES, $sourceTables) || array_diff(self::TABLES, $targetTables)
            || array_diff($sourceTables, self::TABLES) || array_diff($targetTables, self::TABLES)) {
            throw new RuntimeException('Source and destination must each contain exactly the expected 32 CBED tables.');
        }

        $grammar = $target->getQueryGrammar();
        if ($apply) {
            $tables = array_map(fn ($table) => $grammar->wrapTable($schema.'.'.$table), self::TABLES);
            $target->statement('LOCK TABLE '.implode(', ', $tables).' IN ACCESS EXCLUSIVE MODE');
        }

        $sourceMigrations = $source->table('migrations')->orderBy('migration')->pluck('migration')->all();
        $targetMigrations = $target->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if ($sourceMigrations !== $targetMigrations) {
            throw new RuntimeException('Migration names differ. Reconcile the baseline before transferring records.');
        }

        $metadata = [];
        $allEmpty = true;
        foreach (array_diff(self::TABLES, ['migrations']) as $table) {
            $destinationColumns = array_column($targetSchema->getColumns($schema.'.'.$table), 'type_name', 'name');
            $sourceColumns = $sourceSchema->getColumnListing($table);
            if (array_diff($sourceColumns, array_keys($destinationColumns)) || array_diff(array_keys($destinationColumns), $sourceColumns)) {
                throw new RuntimeException("Column names differ for $table. Reconcile the schema before transferring records.");
            }

            $primary = $sourceSchema->getIndexes($table);
            $primary = collect($primary)->firstWhere('primary', true)['columns'] ?? [];
            $targetIndexes = $targetSchema->getIndexes($schema.'.'.$table);
            $targetPrimary = collect($targetIndexes)->firstWhere('primary', true)['columns'] ?? [];
            $sourceKeys = $sourceSchema->getForeignKeys($table);
            $targetKeys = $targetSchema->getForeignKeys($schema.'.'.$table);
            $foreignKey = fn ($key) => json_encode([
                $key['columns'], $key['foreign_table'], $key['foreign_columns'],
                str_replace('no action', 'restrict', $key['on_update']),
                str_replace('no action', 'restrict', $key['on_delete']),
            ], JSON_THROW_ON_ERROR);
            if (! $primary || $primary !== $targetPrimary
                || array_diff(array_map($foreignKey, $sourceKeys), array_map($foreignKey, $targetKeys))
                || array_diff(array_map($foreignKey, $targetKeys), array_map($foreignKey, $sourceKeys))) {
                throw new RuntimeException("Primary key or foreign key definitions differ for $table.");
            }
            $indexGaps = [];
            foreach ($sourceSchema->getIndexes($table) as $index) {
                $covered = collect($targetIndexes)->contains(fn ($other) => $index['unique']
                    ? $other['unique'] && $other['columns'] === $index['columns']
                    : array_slice($other['columns'], 0, count($index['columns'])) === $index['columns']);
                if (! $covered && $index['unique']) {
                    throw new RuntimeException("A source unique constraint is missing for $table.");
                }
                if (! $covered) {
                    $indexGaps[$index['name']] = $index['columns'];
                }
            }
            $allEmpty = $target->table($table)->doesntExist() && $allEmpty;
            $metadata[$table] = [$destinationColumns, $targetKeys, $indexGaps];
        }

        if ($apply && $allEmpty) {
            $this->copyRows($source, $target, $schema, $metadata);
        }

        $report = [['migrations', count($sourceMigrations), count($targetMigrations), 'match', 'baseline', 'baseline', 'baseline']];
        foreach ($metadata as $table => [$columns, , $indexGaps]) {
            $before = $this->fingerprint($source, $table, $columns);
            $after = $this->fingerprint($target, $table, $columns);
            $match = $before === $after;
            if ($apply && ! $match) {
                throw new RuntimeException("Verification failed for $table. The destination must be empty or match the source exactly.");
            }
            $indexes = implode(', ', array_keys($indexGaps)) ?: 'covered';
            if ($apply && $indexGaps) {
                $targetSchema->table($schema.'.'.$table, function ($blueprint) use ($table, $indexGaps) {
                    foreach ($indexGaps as $columns) {
                        $blueprint->index($columns, 'cbed_source_idx_'.substr(hash('sha256', $table.'.'.implode('.', $columns)), 0, 24));
                    }
                });
                $indexes = 'added';
            }
            $report[] = [$table, $before[0], $after[0], $match ? 'match' : 'different', 'match', 'match', $indexes];
        }

        return $report;
    }

    private function copyRows(Connection $source, Connection $target, string $schema, array $metadata): void
    {
        $grammar = $target->getQueryGrammar();
        // PostgreSQL smallint cannot hold the upper half of MySQL's unsigned smallint range.
        $unsignedSmallints = $source->select(
            "SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND DATA_TYPE = 'smallint' AND COLUMN_TYPE LIKE '%unsigned%'",
            [$source->getDatabaseName()]
        );
        foreach ($unsignedSmallints as $column) {
            $table = $column->table_name;
            $name = $column->column_name;
            if (($metadata[$table][0][$name] ?? null) === 'int2' && $source->table($table)->max($name) > 32767) {
                $qualifiedTable = $grammar->wrapTable($schema.'.'.$table);
                $quotedColumn = $grammar->wrap($name);
                $target->statement("ALTER TABLE $qualifiedTable ALTER COLUMN $quotedColumn TYPE integer");
            }
        }

        $restore = [];
        // Defer checks while loading so self-references and cross-table cycles can be copied.
        foreach ($metadata as $table => [, $keys]) {
            $name = $grammar->wrapTable($schema.'.'.$table);
            foreach ($keys as $key) {
                $constraint = $grammar->wrap($key['name']);
                $original = $target->scalar(
                    'SELECT CASE WHEN condeferrable AND condeferred THEN ? WHEN condeferrable THEN ? ELSE ? END
                     FROM pg_constraint WHERE conrelid = CAST(? AS regclass) AND conname = ?',
                    ['DEFERRABLE INITIALLY DEFERRED', 'DEFERRABLE INITIALLY IMMEDIATE', 'NOT DEFERRABLE', $name, $key['name']]
                );
                $target->statement("ALTER TABLE $name ALTER CONSTRAINT $constraint DEFERRABLE");
                $restore[] = "ALTER TABLE $name ALTER CONSTRAINT $constraint $original";
            }
        }
        $target->statement('SET CONSTRAINTS ALL DEFERRED');

        foreach ($metadata as $table => [$columns]) {
            $batch = [];
            foreach ($source->table($table)->cursor() as $row) {
                $values = (array) $row;
                foreach ($columns as $column => $type) {
                    if ($type === 'bool' && $values[$column] !== null) {
                        if (! in_array((string) $values[$column], ['0', '1'], true)) {
                            throw new RuntimeException("Invalid boolean found in $table.$column.");
                        }
                        $values[$column] = (int) $values[$column] === 1;
                    }
                }
                $batch[] = $values;
                if (count($batch) === 250) {
                    $target->table($table)->insert($batch);
                    $batch = [];
                }
            }
            if ($batch) {
                $target->table($table)->insert($batch);
            }

            if (isset($columns['id'])) {
                $sequence = $target->scalar('SELECT pg_get_serial_sequence(?, ?)', [$grammar->wrapTable($schema.'.'.$table), 'id']);
                if ($sequence !== null) {
                    $sourceNext = $source->scalar(
                        'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                        [$source->getDatabaseName(), $table]
                    );
                    $next = max(1, (int) $sourceNext, (int) $target->table($table)->max('id') + 1);
                    $target->statement("ALTER SEQUENCE $sequence RESTART WITH $next");
                }
            }
        }

        $target->statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ($restore as $statement) {
            $target->statement($statement);
        }
    }

    private function fingerprint(Connection $connection, string $table, array $columns): array
    {
        $hashes = [];
        foreach ($connection->table($table)->cursor() as $row) {
            $values = [];
            foreach ($columns as $column => $type) {
                $value = $row->{$column};
                $values[] = match (true) {
                    $value === null => null,
                    $type === 'bool' => (bool) $value,
                    default => (string) $value,
                };
            }
            $hashes[] = hash('sha256', serialize($values));
        }
        sort($hashes, SORT_STRING);

        return [count($hashes), hash('sha256', implode('', $hashes))];
    }
}

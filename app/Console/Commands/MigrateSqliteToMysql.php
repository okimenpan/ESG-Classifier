<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class MigrateSqliteToMysql extends Command
{
    protected $signature = 'db:sqlite-to-mysql
        {--source-path= : Path to the SQLite file (default: database/database.sqlite)}
        {--target=mysql : Target connection name from config/database.php}
        {--chunk=1000 : Rows per insert}
        {--exclude=* : Tables to skip, e.g. --exclude=sessions --exclude=cache}
        {--fresh : Empty the target tables before copying}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Copy all data from the SQLite database to MySQL (schema is created with migrations)';

    private const string SOURCE = 'sqlite_source';

    /** MySQL allows at most 65,535 placeholders per statement. */
    private const int MAX_PLACEHOLDERS = 60000;

    public function handle(): int
    {
        $sourcePath = $this->option('source-path') ?: database_path('database.sqlite');
        $targetName = (string) $this->option('target');

        if (! is_file($sourcePath)) {
            $this->components->error("SQLite file not found: {$sourcePath}");

            return self::FAILURE;
        }
        if (! config("database.connections.{$targetName}")) {
            $this->components->error("Connection [{$targetName}] is not defined in config/database.php.");

            return self::FAILURE;
        }

        config(['database.connections.'.self::SOURCE => [
            'driver' => 'sqlite',
            'database' => $sourcePath,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        $source = DB::connection(self::SOURCE);
        $target = DB::connection($targetName);

        try {
            $target->getPdo();
        } catch (Throwable $e) {
            $this->components->error("Cannot connect to [{$targetName}]: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Source', $sourcePath);
        $this->components->twoColumnDetail('Target', sprintf('%s (%s) %s@%s/%s', $targetName, $target->getDriverName(),
            $target->getConfig('username'), $target->getConfig('host'), $target->getDatabaseName()));

        if (! $this->option('force') && ! $this->confirm('Copy all data to the target database?', true)) {
            return self::FAILURE;
        }

        $this->components->task('Running migrations on target', fn () => $this->callSilently('migrate', [
            '--database' => $targetName,
            '--force' => true,
        ]) === self::SUCCESS);

        $tables = $this->tablesToCopy($source, $target);

        $notEmpty = array_filter($tables, fn (string $table) => $target->table($table)->exists());
        if ($notEmpty && ! $this->option('fresh')) {
            $this->components->error('Target tables already contain data: '.implode(', ', $notEmpty).'. Re-run with --fresh to empty them first.');

            return self::FAILURE;
        }

        $targetSchema = Schema::connection($targetName);
        $targetSchema->disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                if ($this->option('fresh')) {
                    $target->table($table)->truncate();
                }
                $this->copyTable($source, $target, $table);
            }
        } catch (RuntimeException $e) {
            $this->newLine();
            $this->components->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $targetSchema->enableForeignKeyConstraints();
        }

        return $this->verify($source, $target, $tables) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Tables present in both databases, minus the migrations table and --exclude.
     *
     * @return list<string>
     */
    private function tablesToCopy(Connection $source, Connection $target): array
    {
        $sourceTables = Schema::connection($source->getName())->getTableListing(schemaQualified: false);
        $targetTables = Schema::connection($target->getName())->getTableListing(schemaQualified: false);
        $excluded = ['migrations', ...$this->option('exclude')];

        foreach (array_diff($sourceTables, $targetTables, $excluded) as $missing) {
            $this->components->warn("Table [{$missing}] does not exist on target, skipped.");
        }

        return array_values(array_diff(array_intersect($sourceTables, $targetTables), $excluded));
    }

    private function copyTable(Connection $source, Connection $target, string $table): void
    {
        $sourceColumns = Schema::connection($source->getName())->getColumnListing($table);
        $columns = array_values(array_intersect($sourceColumns, Schema::connection($target->getName())->getColumnListing($table)));
        foreach (array_diff($sourceColumns, $columns) as $missing) {
            $this->components->warn("Column [{$table}.{$missing}] does not exist on target, skipped.");
        }

        $total = $source->table($table)->count();
        $chunk = max(1, min((int) $this->option('chunk'), intdiv(self::MAX_PLACEHOLDERS, max(1, count($columns)))));

        $this->components->info("{$table}: ".number_format($total).' rows');
        $bar = $this->output->createProgressBar($total);

        // Keyset pagination on SQLite's rowid stays fast on large tables (OFFSET does not).
        $lastRowId = 0;
        do {
            $rows = $source->table($table)
                ->select(array_map(fn (string $column) => $table.'.'.$column, $columns))
                ->addSelect($source->raw('rowid as __rowid'))
                ->where('rowid', '>', $lastRowId)
                ->orderBy('rowid')
                ->limit($chunk)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            $lastRowId = $rows->last()->__rowid;
            $data = $rows->map(function (object $row): array {
                $values = (array) $row;
                unset($values['__rowid']);

                return $values;
            })->all();

            try {
                $target->table($table)->insert($data);
            } catch (QueryException $e) {
                throw new RuntimeException("Failed inserting into [{$table}] up to SQLite rowid {$lastRowId}: {$e->getMessage()}", previous: $e);
            }

            $bar->advance(count($data));
        } while ($rows->count() === $chunk);

        $bar->finish();
        $this->newLine();
    }

    /**
     * @param  list<string>  $tables
     */
    private function verify(Connection $source, Connection $target, array $tables): bool
    {
        $rows = [];
        $ok = true;
        foreach ($tables as $table) {
            $sourceCount = $source->table($table)->count();
            $targetCount = $target->table($table)->count();
            $ok = $ok && $sourceCount === $targetCount;
            $rows[] = [$table, number_format($sourceCount), number_format($targetCount), $sourceCount === $targetCount ? 'OK' : 'MISMATCH'];
        }

        $this->newLine();
        $this->table(['Table', 'SQLite', 'Target', 'Status'], $rows);

        $ok
            ? $this->components->info('All data copied successfully.')
            : $this->components->error('Row counts differ, check the table above.');

        return $ok;
    }
}

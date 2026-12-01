<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:migrate-sqlite-to-mysql')]
#[Description('Command description')]
class MigrateSqliteToMysql extends Command
{
    /**
     * Execute the console command.
     */

    protected $signature = 'db:migrate-sqlite';
    protected $description = 'Migrate data from SQLite to MySQL';
    public function handle()
    {
        $tables = [
            'users',
            'roles',
            'permissions',
            'products',
            'orders',
            'order_items',
        ];

        foreach ($tables as $table) {

            $this->info("Migrating {$table}...");

            $rows = DB::connection('sqlite_old')
                ->table($table)
                ->get();

            foreach ($rows->chunk(500) as $chunk) {
                $data = $chunk->map(function ($row) {
                    return (array) $row;
                })->toArray();

                DB::table($table)->insert($data);
            }

            $this->info(
                "  {$rows->count()} rows migrated."
            );
        }

        $this->info('Migration completed.');

        return Command::SUCCESS;
    }
}

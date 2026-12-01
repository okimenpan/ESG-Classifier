<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class MigrateSqliteToMysqlTest extends TestCase
{
    private string $sourcePath;

    private string $targetPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourcePath = tempnam(sys_get_temp_dir(), 'src');
        $this->targetPath = tempnam(sys_get_temp_dir(), 'dst');
        touch($this->sourcePath);
        touch($this->targetPath);

        foreach (['seed_source' => $this->sourcePath, 'copy_target' => $this->targetPath] as $name => $path) {
            config(["database.connections.{$name}" => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);
        }

        $this->artisan('migrate', ['--database' => 'seed_source', '--force' => true])->assertSuccessful();
        $source = DB::connection('seed_source');
        $source->table('esg_files')->insert(['id' => 7, 'original_name' => 'laporan.xlsx', 'path' => 'uploads/laporan.xlsx']);
        foreach (range(1, 25) as $i) {
            $source->table('esg_rows')->insert([
                'id' => $i * 10, 'esg_file_id' => 7, 'row_number' => $i, 'text_hash' => sha1("r{$i}"),
                'text' => "Laporan {$i} – ümlaut ✓", 'category' => 'Social', 'report_date' => '2026-01-02',
            ]);
        }
        $source->table('esg_cache')->insert(['text_hash' => sha1('x'), 'category' => 'Governance']);
    }

    protected function tearDown(): void
    {
        DB::purge('seed_source');
        DB::purge('copy_target');
        DB::purge('sqlite_source');
        @unlink($this->sourcePath);
        @unlink($this->targetPath);

        parent::tearDown();
    }

    private function copy(array $options = []): PendingCommand
    {
        return $this->artisan('db:sqlite-to-mysql', [
            '--source-path' => $this->sourcePath, '--target' => 'copy_target', '--chunk' => 7, '--force' => true, ...$options,
        ]);
    }

    public function test_copies_all_tables_in_chunks_preserving_ids_and_values(): void
    {
        $this->copy()->assertSuccessful();

        $target = DB::connection('copy_target');
        $this->assertSame(25, $target->table('esg_rows')->count());
        $this->assertSame(1, $target->table('esg_cache')->count());
        $this->assertSame(range(10, 250, 10), $target->table('esg_rows')->orderBy('id')->pluck('id')->all());
        $this->assertSame('Laporan 3 – ümlaut ✓', $target->table('esg_rows')->where('id', 30)->value('text'));
    }

    public function test_refuses_non_empty_target_unless_fresh(): void
    {
        $this->copy()->assertSuccessful();

        $this->copy()->assertFailed();
        $this->assertSame(25, DB::connection('copy_target')->table('esg_rows')->count());

        $this->copy(['--fresh' => true])->assertSuccessful();
        $this->assertSame(25, DB::connection('copy_target')->table('esg_rows')->count());
    }

    public function test_excluded_tables_are_not_copied(): void
    {
        $this->copy(['--exclude' => ['esg_cache']])->assertSuccessful();

        $this->assertSame(0, DB::connection('copy_target')->table('esg_cache')->count());
        $this->assertSame(25, DB::connection('copy_target')->table('esg_rows')->count());
    }

    public function test_fails_when_source_file_is_missing(): void
    {
        $this->artisan('db:sqlite-to-mysql', ['--source-path' => '/nope/missing.sqlite', '--force' => true])->assertFailed();
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Pindah database: salin seluruh data dari MySQL (mis. XAMPP lokal) ke database aplikasi saat ini
 * (mis. Supabase PostgreSQL). Struktur tabel tujuan dibuat lebih dulu dengan `php artisan migrate`.
 */
class ImportMysqlDatabase extends Command
{
    protected $signature = 'db:import-mysql
                            {--host=127.0.0.1 : Host MySQL sumber}
                            {--port=3306 : Port MySQL sumber}
                            {--database=audit_management_system : Nama database MySQL sumber}
                            {--username=root : User MySQL sumber}
                            {--password= : Password MySQL sumber}
                            {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Salin seluruh data dari database MySQL ke database aplikasi saat ini (mis. Supabase PostgreSQL)';

    /** Tidak disalin: riwayat migrasi milik database tujuan, cache, sesi login, dan antrean. */
    private const SKIPPED_TABLES = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    private const CHUNK = 500;

    public function handle(): int
    {
        config(['database.connections.import_source' => array_merge(config('database.connections.mysql'), [
            'url' => null,
            'host' => $this->option('host'),
            'port' => $this->option('port'),
            'database' => $this->option('database'),
            'username' => $this->option('username'),
            'password' => (string) $this->option('password'),
        ])]);

        $source = DB::connection('import_source');
        $target = DB::connection();

        // PostgreSQL: hanya skema aplikasi (public). Supabase punya skema lain dengan nama tabel serupa, mis. auth.users
        $targetSchema = $target->getDriverName() === 'pgsql' ? ($target->getConfig('search_path') ?: 'public') : null;
        $targetTables = $target->getSchemaBuilder()->getTableListing($targetSchema, schemaQualified: false);
        // Hanya tabel database sumber, bukan seluruh database lain di server MySQL yang sama
        $tables = collect($source->getSchemaBuilder()->getTableListing($source->getDatabaseName(), schemaQualified: false))
            ->reject(fn (string $table) => in_array($table, self::SKIPPED_TABLES, true))
            ->values();

        $missing = $tables->diff($targetTables);
        if ($missing->isNotEmpty()) {
            $this->error('Tabel berikut belum ada di database tujuan: '.$missing->implode(', '));
            $this->line('Jalankan dulu: php artisan migrate --force');

            return self::FAILURE;
        }

        $this->info("Sumber : MySQL {$source->getDatabaseName()} @ {$this->option('host')}");
        $this->info("Tujuan : {$target->getDriverName()} {$target->getDatabaseName()} @ ".$target->getConfig('host'));

        if (! $this->option('force') && ! $this->confirm("Seluruh isi {$tables->count()} tabel di database tujuan akan DIHAPUS lalu diganti data dari MySQL. Lanjutkan?")) {
            return self::FAILURE;
        }

        $target->transaction(function () use ($source, $target, $tables) {
            $this->disableForeignKeys($target);
            $this->truncate($target, $tables->all());

            foreach ($tables as $table) {
                $copied = $this->copyTable($source, $target, $table);
                $this->line(sprintf('  %-40s %6d baris', $table, $copied));
            }
        });

        if ($target->getDriverName() === 'pgsql') {
            $this->resetSequences($target, $tables->all());
        }

        return $this->verify($source, $target, $tables->all());
    }

    /** Urutan tabel bebas: pengecekan foreign key dimatikan selama transaksi penyalinan. */
    private function disableForeignKeys(Connection $target): void
    {
        $target->getDriverName() === 'pgsql'
            ? $target->statement("set local session_replication_role = 'replica'")
            : $target->getSchemaBuilder()->disableForeignKeyConstraints();
    }

    private function truncate(Connection $target, array $tables): void
    {
        if ($target->getDriverName() === 'pgsql') {
            $list = implode(', ', array_map(fn (string $table) => $target->getQueryGrammar()->wrapTable($table), $tables));
            $target->statement("truncate {$list} restart identity cascade");

            return;
        }

        foreach ($tables as $table) {
            $target->table($table)->delete();
        }
    }

    private function copyTable(Connection $source, Connection $target, string $table): int
    {
        $targetColumns = collect($target->getSchemaBuilder()->getColumns($table));
        $columns = array_values(array_intersect($source->getSchemaBuilder()->getColumnListing($table), $targetColumns->pluck('name')->all()));
        $booleans = $targetColumns->filter(fn (array $column) => in_array($column['type_name'], ['bool', 'boolean'], true))->pluck('name')->all();

        $query = $source->table($table)->select($columns);
        foreach (in_array('id', $columns, true) ? ['id'] : $columns as $column) {
            $query->orderBy($column);
        }

        $copied = 0;
        $query->chunk(self::CHUNK, function ($rows) use ($target, $table, $booleans, &$copied) {
            $target->table($table)->insert($rows->map(fn ($row) => $this->convertRow((array) $row, $booleans))->all());
            $copied += $rows->count();
        });

        return $copied;
    }

    /** Nilai khas MySQL yang ditolak PostgreSQL: tinyint 0/1 untuk boolean dan tanggal kosong 0000-00-00. */
    private function convertRow(array $row, array $booleans): array
    {
        foreach ($row as $column => $value) {
            if (is_string($value) && str_starts_with($value, '0000-00-00')) {
                $row[$column] = null;
            } elseif ($value !== null && in_array($column, $booleans, true)) {
                $row[$column] = (bool) $value;
            }
        }

        return $row;
    }

    /** Nomor id berikutnya dilanjutkan dari id terbesar hasil salinan (bukan mulai dari 1 lagi). */
    private function resetSequences(Connection $target, array $tables): void
    {
        foreach ($tables as $table) {
            // Hanya id angka auto-increment (bukan UUID seperti tabel notifications)
            $id = collect($target->getSchemaBuilder()->getColumns($table))->firstWhere('name', 'id');
            if (! ($id['auto_increment'] ?? false)) {
                continue;
            }

            $target->statement(
                "select setval(pg_get_serial_sequence(?, 'id'), coalesce(max(id), 1), max(id) is not null) from {$target->getQueryGrammar()->wrapTable($table)}",
                [$table]
            );
        }
    }

    private function verify(Connection $source, Connection $target, array $tables): int
    {
        $mismatches = collect($tables)
            ->map(fn (string $table) => [$table, $source->table($table)->count(), $target->table($table)->count()])
            ->filter(fn (array $row) => $row[1] !== $row[2]);

        if ($mismatches->isNotEmpty()) {
            $this->error('Jumlah baris tidak sama:');
            $this->table(['Tabel', 'MySQL', 'Tujuan'], $mismatches->all());

            return self::FAILURE;
        }

        $this->info('Selesai: '.count($tables).' tabel tersalin dan jumlah barisnya sama dengan MySQL.');

        return self::SUCCESS;
    }
}

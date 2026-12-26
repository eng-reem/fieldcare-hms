<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Compressed copies of the MySQL or MariaDB database, made with the server's own tools. */
class Backup
{
    private const END = '-- Dump completed';

    /** @return array{at: CarbonImmutable, size: string, fresh: bool}|null */
    public function latest(): ?array
    {
        $file = collect($this->files())->last();
        $at = $file ? CarbonImmutable::createFromTimestamp(filemtime($file), config('app.timezone')) : null;

        return $file ? ['at' => $at, 'size' => Number::fileSize(filesize($file)), 'fresh' => $at->isAfter(now()->subHours(26))] : null;
    }

    /** @return string The new file. Older ones are removed until $keep are left. */
    public function create(int $keep): string
    {
        File::ensureDirectoryExists($dir = config('fieldcare.backup_path'), 0700);
        $file = $dir.DIRECTORY_SEPARATOR.'fieldcare-'.now()->format('Y-m-d-His').'.sql.gz';
        try {
            $this->run('mysqldump', ['--single-transaction', '--routines', '--hex-blob', '--default-character-set=utf8mb4', "--result-file=$file.tmp", $this->db('database')]);
            // A dump that stopped half way has no closing line.
            if (! str_contains((string) file_get_contents("$file.tmp", offset: max(0, filesize("$file.tmp") - 200)), self::END)) {
                throw new RuntimeException('The dump is not complete.');
            }
            $this->copy("$file.tmp", "compress.zlib://$file");
        } catch (\Throwable $e) {
            File::delete($file);
            throw $e;
        } finally {
            File::delete("$file.tmp");
        }
        File::delete(array_slice($this->files(), 0, -max(1, $keep)));

        return $file;
    }

    /** Replaces the tables of $database with the ones in the file. */
    public function restore(string $file, string $database): void
    {
        $sql = tempnam(sys_get_temp_dir(), 'fc-');
        try {
            $this->copy("compress.zlib://$file", $sql);
            if (! str_contains((string) file_get_contents($sql, offset: max(0, filesize($sql) - 200)), self::END)) {
                throw new RuntimeException('This file is not a complete backup.');
            }
            $this->run('mysql', ['--default-character-set=utf8mb4', $database], fopen($sql, 'r'));
        } finally {
            File::delete($sql);
        }
    }

    /** @return list<string> Oldest first */
    public function files(): array
    {
        $files = glob(config('fieldcare.backup_path').'/fieldcare-*.sql.gz') ?: [];
        sort($files);

        return $files;
    }

    private function run(string $tool, array $arguments, mixed $input = null): void
    {
        $bin = config('fieldcare.mysql_bin');
        // The password goes through the environment, so it does not show in the list of running programs.
        $process = new Process([$bin ? rtrim($bin, '/\\').DIRECTORY_SEPARATOR.$tool : $tool, '--host='.$this->db('host'), '--port='.$this->db('port'), '--user='.$this->db('username'), ...$arguments],
            env: ['MYSQL_PWD' => (string) $this->db('password')], input: $input, timeout: 1800);
        $process->mustRun();
    }

    private function db(string $key): mixed
    {
        $connection = config('database.connections.'.config('database.default'));
        if (! in_array($connection['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backups need MySQL or MariaDB.');
        }

        return $connection[$key];
    }

    private function copy(string $from, string $to): void
    {
        [$in, $out] = [fopen($from, 'rb'), fopen($to, 'wb')];
        if (! $in || ! $out || stream_copy_to_stream($in, $out) === false || ! fclose($out)) {
            throw new RuntimeException("Could not write $to.");
        }
        fclose($in);
    }
}

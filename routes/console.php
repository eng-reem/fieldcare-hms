<?php

use App\Models\AuditLog;
use App\Services\Backup;
use App\Services\Importer;
use App\Services\QualityChecks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('quality:check', function (QualityChecks $checks) {
    $found = $checks->run();
    $this->info("New issues: {$found['new']}. Reopened: {$found['reopened']}.");
})->purpose('Look for missing, inconsistent and duplicate records');

Artisan::command('imports:clean', fn () => $this->info(app(Importer::class)->clean().' unconfirmed imports removed.'))->purpose('Remove uploaded files that were not confirmed within a day');

Artisan::command('backup:run {--keep=14 : How many backups to keep}', function (Backup $backup) {
    $file = $backup->create((int) $this->option('keep'));
    AuditLog::record('backup', null, ['new_values' => ['file' => basename($file)]]);
    $this->info("Backup saved: $file");
})->purpose('Save a compressed copy of the database');

Artisan::command('backup:restore {file} {--database= : Restore into another database, to try a backup}', function (Backup $backup) {
    $file = is_file($this->argument('file')) ? $this->argument('file') : config('fieldcare.backup_path').DIRECTORY_SEPARATOR.basename($this->argument('file'));
    if (! is_file($file)) {
        $this->error('File not found. Available: '.(implode(', ', array_map('basename', $backup->files())) ?: 'none'));

        return 1;
    }
    $live = DB::getDatabaseName();
    $database = $this->option('database') ?: $live;
    if (! $this->confirm("Replace everything in the database \"$database\" with this backup?")) {
        return 1;
    }
    if ($database === $live) {
        $this->info('The current data was saved first: '.$backup->create(PHP_INT_MAX));
    }
    $backup->restore($file, $database);
    if ($database === $live) {
        AuditLog::record('restored', null, ['new_values' => ['file' => basename($file)]]);
    }
    $this->info("Restored into $database.");
})->purpose('Put a backup back');

Schedule::command('backup:run')->dailyAt('01:00');
Schedule::command('imports:clean')->dailyAt('01:30');
Schedule::command('quality:check')->dailyAt('02:00');

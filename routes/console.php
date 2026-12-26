<?php

use App\Services\Importer;
use App\Services\QualityChecks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('quality:check', function (QualityChecks $checks) {
    $found = $checks->run();
    $this->info("New issues: {$found['new']}. Reopened: {$found['reopened']}.");
})->purpose('Look for missing, inconsistent and duplicate records');

Artisan::command('imports:clean', fn () => $this->info(app(Importer::class)->clean().' unconfirmed imports removed.'))->purpose('Remove uploaded files that were not confirmed within a day');

Schedule::command('imports:clean')->dailyAt('01:30');
Schedule::command('quality:check')->dailyAt('02:00');

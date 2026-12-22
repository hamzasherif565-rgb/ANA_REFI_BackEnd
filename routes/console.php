<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use App\Services\MediaStorage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schedule;

Schedule::command('promotions:send')->hourly()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('media:check {--keep : Keep the test object for a later deploy check} {--verify= : Verify a previously retained test object}', function () {
    if (app()->environment('production') && MediaStorage::disk() !== 's3') {
        $this->error('Persistent media storage is not configured.');
        return 1;
    }
    $disk = Storage::disk(MediaStorage::disk());
    $key = $this->option('verify');
    if ($key) {
        if (!str_starts_with($key, 'media-check/') || !$disk->exists($key)) {
            $this->error('Test object not found.');
            return 1;
        }
        $this->info('Test object exists on '.MediaStorage::disk().': '.$key);
        return 0;
    }
    $key = 'media-check/'.Str::uuid().'.txt';
    if (!$disk->put($key, 'media-check') || $disk->get($key) !== 'media-check') {
        $this->error('Media write or read failed.');
        return 1;
    }
    $this->info('Media write and read succeeded on '.MediaStorage::disk().': '.$key);
    if (!$this->option('keep')) {
        $disk->delete($key);
    }
    return 0;
})->purpose('Check media storage and optionally verify persistence after a deploy');

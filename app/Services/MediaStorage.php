<?php

namespace App\Services;

class MediaStorage
{
    public static function disk(): string
    {
        return config('filesystems.media_disk', 'public');
    }

    public static function documentsDisk(): string
    {
        return self::disk() === 's3' ? 's3' : 'local';
    }

    public static function uploadDisk(): string
    {
        $disk = self::disk();
        abort_if(app()->environment('production') && $disk !== 's3', 503, 'Persistent media storage is not configured.');
        if ($disk === 's3') {
            foreach (['key', 'secret', 'bucket', 'region'] as $field) {
                abort_if(!config('filesystems.disks.s3.'.$field), 503, 'Persistent media storage is not configured.');
            }
        }
        return $disk;
    }

    public static function listingUrl(string $path): string
    {
        $path = preg_replace('#^/?(?:storage/)?listings/#', '', $path);
        $segments = array_map('rawurlencode', explode('/', $path));
        return rtrim((string) config('app.url'), '/').'/api/v1/listing-images/'.implode('/', $segments);
    }
}

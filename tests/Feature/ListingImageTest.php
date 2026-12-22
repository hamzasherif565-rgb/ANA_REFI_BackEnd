<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use App\Services\MediaStorage;
use Tests\TestCase;

class ListingImageTest extends TestCase
{
    public function test_listing_uploads_can_be_served_without_a_storage_symlink(): void
    {
        config(['filesystems.media_disk' => 'public']);
        Storage::fake('public');
        Storage::disk('public')->put('listings/host/photo.jpg', 'image contents');
        $this->get('/api/v1/listing-images/host/photo.jpg')->assertOk();
        $this->get('/api/v1/listing-images/host/missing.jpg')->assertNotFound();
    }

    public function test_listing_images_use_the_selected_media_disk(): void
    {
        config(['filesystems.media_disk' => 's3']);
        Storage::fake('s3');
        Storage::disk('s3')->put('listings/host/photo.jpg', 'image contents');
        $this->assertSame('s3', MediaStorage::documentsDisk());
        $this->assertStringEndsWith('/api/v1/listing-images/host/photo.jpg', MediaStorage::listingUrl('listings/host/photo.jpg'));
        $this->get('/api/v1/listing-images/host/photo.jpg')->assertOk();
    }
}

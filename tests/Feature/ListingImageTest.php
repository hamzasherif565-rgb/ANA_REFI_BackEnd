<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingImageTest extends TestCase
{
    public function test_listing_uploads_can_be_served_without_a_storage_symlink(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('listings/host/photo.jpg', 'image contents');
        $this->get('/api/v1/listing-images/host/photo.jpg')->assertOk();
        $this->get('/api/v1/listing-images/host/missing.jpg')->assertNotFound();
    }
}

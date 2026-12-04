<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'host_id' => $this->host_id, 'type' => $this->type, 'title' => $this->title,
            'title_en' => $this->title_en, 'description' => $this->description, 'description_en' => $this->description_en,
            'category' => $this->category, 'price' => $this->price, 'discount' => $this->discount,
            'capacity' => $this->capacity, 'location' => $this->location, 'images' => $this->images ?? [],
            'image_urls' => collect($this->images ?? [])->map(fn ($image) => $this->imageUrl($image))->filter()->values(),
            'city' => $this->city, 'address' => $this->address, 'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms, 'area_m2' => $this->area_m2, 'property_type' => $this->property_type,
            'amenities' => $this->amenities ?? [], 'ai_verification_status' => $this->ai_verification_status,
            'ai_verification_report' => $this->when(
                $request->user()?->id === $this->host_id || $request->user()?->hasRole('admin'),
                $this->ai_verification_report
            ),
            'ai_verified_at' => $this->ai_verified_at,
            'starts_at' => $this->starts_at, 'ends_at' => $this->ends_at, 'is_featured' => (bool) $this->is_featured,
            'status' => $this->status, 'created_at' => $this->created_at,
            'host' => $this->whenLoaded('userByHostId', fn () => [
                'id' => $this->userByHostId?->id,
                'display_name' => $this->userByHostId?->profileById?->display_name,
                'avatar_url' => $this->userByHostId?->profileById?->avatar_url,
            ]),
            'average_rating' => $this->when(isset($this->average_rating), $this->average_rating),
            'reviews_count' => $this->when(isset($this->reviews_count), $this->reviews_count),
        ];
    }

    private function imageUrl(mixed $image): ?string
    {
        if (!is_string($image) || trim($image) === '') return null;
        if (filter_var($image, FILTER_VALIDATE_URL) || str_starts_with($image, '//')) return $image;

        $path = ltrim($image, '/');
        if (str_starts_with($path, 'storage/')) $path = substr($path, strlen('storage/'));

        return \Illuminate\Support\Facades\Storage::disk('public')->url($path);
    }
}

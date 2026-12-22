<?php

namespace App\Services;

use App\Models\HostVerification;
use App\Models\Listing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PropertyAiVerificationService
{
    /** Send the existing listing to the configured n8n webhook. */
    public function submit(Listing $listing): bool
    {
        $url = config('services.property_ai.webhook_url');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->markFailure($listing, 'AI verification is not configured.');

            return false;
        }
        $sharedSecret = (string) config('services.property_ai.callback_secret');
        if ($sharedSecret === '') {
            $this->markFailure($listing, 'AI verification credentials are not configured.');

            return false;
        }

        $listing->loadMissing('userByHostId');
        $requestId = (string) Str::uuid();
        $listing->forceFill([
            'ai_verification_status' => 'pending',
            'ai_verification_report' => null,
            'ai_verified_at' => null,
            'ai_verification_request_id' => $requestId,
            'status' => 'draft',
        ])->save();

        $property = [
            'property_id' => $listing->id,
            'request_id' => $requestId,
            'host_email' => $listing->userByHostId?->email,
            'title' => $listing->title_en ?: $listing->title,
            'description' => $listing->description_en ?: $listing->description,
            'city' => $listing->city,
            'address' => $listing->address ?: $listing->location,
            'price' => (int) $listing->price,
            'bedrooms' => $listing->bedrooms,
            'bathrooms' => $listing->bathrooms,
            'area_m2' => $listing->area_m2,
            'property_type' => $listing->property_type ?: $listing->category,
            'amenities' => $listing->amenities ?? [],
            'images' => $this->imageUrls($listing),
        ];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(max(5, (int) config('services.property_ai.timeout', 30)))
                ->withHeaders([
                    'X-Property-AI-Key' => $sharedSecret,
                    'X-Property-AI-Request' => $requestId,
                ])
                ->post($url, $property);

            if (! $response->successful()) {
                Log::warning('Property AI webhook returned a non-success response.', [
                    'listing_id' => $listing->id,
                    'status' => $response->status(),
                ]);
                $this->markFailure($listing, 'The AI verification service could not accept this property. Please try again.', $requestId);

                return false;
            }

            // Keep the pending request ID: the workflow may callback before its HTTP response returns.
            return true;
        } catch (ConnectionException $exception) {
            Log::warning('Property AI webhook timed out or was unreachable.', [
                'listing_id' => $listing->id,
                'error' => $exception->getMessage(),
            ]);
            $this->markFailure($listing, 'The AI verification service is temporarily unavailable. Please try again.', $requestId);

            return false;
        } catch (Throwable $exception) {
            Log::error('Unexpected property AI submission error.', [
                'listing_id' => $listing->id,
                'error' => $exception->getMessage(),
            ]);
            $this->markFailure($listing, 'The property could not be submitted for AI verification. Please try again.', $requestId);

            return false;
        }
    }

    /** Apply a validated n8n decision while keeping unapproved stays private. */
    public function applyReport(Listing $listing, string $status, array $report, string $requestId): Listing
    {
        return DB::transaction(function () use ($listing, $status, $report, $requestId): Listing {
            $current = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_unless(
                $current->type === 'stay'
                    && $current->ai_verification_status === 'pending'
                    && hash_equals((string) $current->ai_verification_request_id, $requestId),
                409,
                'This property review request is no longer current.'
            );

            $hostIsVerified = HostVerification::query()
                ->where('user_id', $current->host_id)
                ->where('status', 'approved')
                ->exists();

            $current->forceFill([
                'ai_verification_status' => $status,
                'ai_verification_report' => $report,
                'ai_verified_at' => now(),
                'ai_verification_request_id' => null,
                'status' => $status === 'approved' && $hostIsVerified ? 'active' : 'draft',
            ])->save();

            return $current->refresh();
        });
    }

    private function imageUrls(Listing $listing): array
    {
        return collect($listing->images ?? [])->map(function ($image): string {
            if (filter_var($image, FILTER_VALIDATE_URL)) {
                return $image;
            }

            return str_starts_with((string) $image, 'listings/')
                ? MediaStorage::listingUrl((string) $image)
                : Storage::disk(MediaStorage::disk())->url((string) $image);
        })->values()->all();
    }

    private function markFailure(Listing $listing, string $message, ?string $requestId = null): void
    {
        $failure = [
            'ai_verification_status' => 'error',
            'ai_verification_report' => json_encode([
                'decision' => 'rejected',
                'confidence' => 0,
                'summary' => $message,
                'issues' => [[
                    'field' => 'other', 'severity' => 'high', 'problem' => $message,
                    'fix' => 'Try submitting again. If the problem continues, contact support.',
                ]],
            ], JSON_THROW_ON_ERROR),
            'ai_verified_at' => null,
            'ai_verification_request_id' => null,
            'status' => 'draft',
        ];

        $query = Listing::query()->whereKey($listing->id);
        if ($requestId !== null) {
            $query->where('ai_verification_request_id', $requestId)
                ->where('ai_verification_status', 'pending');
        }
        $query->update([...$failure, 'updated_at' => now()]);
        $listing->refresh();
    }
}

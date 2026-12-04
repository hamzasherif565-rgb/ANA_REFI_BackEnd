<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PropertyAiVerificationService
{
    /** Send the existing listing to the configured n8n webhook. */
    public function submit(Listing $listing): bool
    {
        $url = config('services.property_ai.webhook_url');
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            $this->markFailure($listing, 'AI verification is not configured.');
            return false;
        }
        $sharedSecret = (string) config('services.property_ai.callback_secret');
        if ($sharedSecret === '') {
            $this->markFailure($listing, 'AI verification credentials are not configured.');
            return false;
        }

        $listing->loadMissing('userByHostId');
        $property = [
            'property_id' => $listing->id,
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
                    'X-Property-AI-Request' => (string) Str::uuid(),
                ])
                ->post($url, $property);

            if (!$response->successful()) {
                Log::warning('Property AI webhook returned a non-success response.', [
                    'listing_id' => $listing->id,
                    'status' => $response->status(),
                ]);
                $this->markFailure($listing, 'The AI verification service could not accept this property. Please try again.');
                return false;
            }

            // The workflow responds immediately. Its verified report arrives later at the callback endpoint.
            $listing->forceFill([
                'ai_verification_status' => 'pending',
                'ai_verification_report' => null,
                'ai_verified_at' => null,
                'status' => 'draft',
            ])->save();

            return true;
        } catch (ConnectionException $exception) {
            Log::warning('Property AI webhook timed out or was unreachable.', [
                'listing_id' => $listing->id,
                'error' => $exception->getMessage(),
            ]);
            $this->markFailure($listing, 'The AI verification service is temporarily unavailable. Please try again.');
            return false;
        } catch (Throwable $exception) {
            Log::error('Unexpected property AI submission error.', [
                'listing_id' => $listing->id,
                'error' => $exception->getMessage(),
            ]);
            $this->markFailure($listing, 'The property could not be submitted for AI verification. Please try again.');
            return false;
        }
    }

    /** Apply a validated n8n decision while keeping unapproved stays private. */
    public function applyReport(Listing $listing, string $status, array $report): Listing
    {
        $hostIsVerified = \App\Models\HostVerification::query()
            ->where('user_id', $listing->host_id)
            ->where('status', 'approved')
            ->exists();

        $listing->forceFill([
            'ai_verification_status' => $status,
            'ai_verification_report' => $report,
            'ai_verified_at' => now(),
            'status' => $status === 'approved' && $hostIsVerified ? 'active' : 'draft',
        ])->save();

        return $listing->refresh();
    }

    private function imageUrls(Listing $listing): array
    {
        return collect($listing->images ?? [])->map(function ($image): string {
            if (filter_var($image, FILTER_VALIDATE_URL)) {
                return $image;
            }

            return \Illuminate\Support\Facades\Storage::disk('public')->url((string) $image);
        })->values()->all();
    }

    private function markFailure(Listing $listing, string $message): void
    {
        $listing->forceFill([
            'ai_verification_status' => 'error',
            'ai_verification_report' => [
                'decision' => 'rejected',
                'confidence' => 0,
                'summary' => $message,
                'issues' => [[
                    'field' => 'other', 'severity' => 'high', 'problem' => $message,
                    'fix' => 'Try submitting again. If the problem continues, contact support.',
                ]],
            ],
            'ai_verified_at' => null,
            'status' => 'draft',
        ])->save();
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\PromotionPreference;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PromotionPreferenceController extends Controller
{
    private function categories()
    {
        return Listing::where('type', 'product')->where('status', 'active')
            ->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->filter()->values();
    }

    public function show(Request $request)
    {
        $preference = PromotionPreference::where('user_id', $request->user()->id)->first();
        return response()->json(['data' => [
            'enabled' => $preference?->enabled ?? false,
            'categories' => $preference?->categories ?? [],
            'available_categories' => $this->categories(),
        ]]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'categories' => ['present', 'array', 'max:100'],
            'categories.*' => ['string', 'distinct', Rule::in($this->categories()->all())],
        ]);
        if ($data['enabled'] && !$data['categories']) {
            return response()->json(['message' => 'Select at least one category.'], 422);
        }
        PromotionPreference::updateOrCreate(['user_id' => $request->user()->id], $data);
        return $this->show($request);
    }
}

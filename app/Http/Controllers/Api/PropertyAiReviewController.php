<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\PropertyAiVerificationService;
use Illuminate\Http\Request;

class PropertyAiReviewController extends Controller
{
    public function __invoke(Request $request, Listing $listing, PropertyAiVerificationService $verification)
    {
        $expected = (string) config('services.property_ai.callback_secret');
        $provided = (string) $request->header('X-Property-AI-Key');
        abort_if($expected === '' || $provided === '' || ! hash_equals($expected, $provided), 401, 'Invalid property review credentials.');

        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'status' => ['required', 'in:approved,rejected'],
            'report' => ['required', 'array'],
            'report.decision' => ['required', 'in:approved,rejected'],
            'report.confidence' => ['required', 'numeric', 'between:0,1'],
            'report.summary' => ['required', 'string', 'max:4000'],
            'report.image_checks' => ['sometimes', 'array', 'max:20'],
            'report.image_checks.*.index' => ['required', 'integer', 'min:1'],
            'report.image_checks.*.authentic' => ['required', 'boolean'],
            'report.image_checks.*.matches_listing' => ['required', 'boolean'],
            'report.image_checks.*.notes' => ['required', 'string', 'max:2000'],
            'report.issues' => ['present', 'array', 'max:100'],
            'report.issues.*.field' => ['required', 'string', 'max:100'],
            'report.issues.*.severity' => ['required', 'in:low,medium,high'],
            'report.issues.*.problem' => ['required', 'string', 'max:2000'],
            'report.issues.*.fix' => ['required', 'string', 'max:2000'],
        ]);

        $headerRequestId = (string) $request->header('X-Property-AI-Request');
        abort_if(
            $headerRequestId === '' || ! hash_equals($data['request_id'], $headerRequestId),
            422,
            'The callback request ID header must match the payload.'
        );

        abort_unless($listing->type === 'stay', 422, 'AI property review only applies to stays.');

        $report = $data['report'];
        $safeToApprove = $report['decision'] === 'approved'
            && (float) $report['confidence'] >= 0.75
            && collect($report['issues'])->doesntContain(fn (array $issue) => $issue['severity'] === 'high');
        $status = $data['status'] === 'approved' && $safeToApprove ? 'approved' : 'rejected';
        if ($status !== $data['status']) {
            $report['decision'] = 'rejected';
            $report['issues'][] = [
                'field' => 'other', 'severity' => 'high',
                'problem' => 'The approval did not meet the backend verification threshold.',
                'fix' => 'Review the property information and submit it again.',
            ];
        }

        return response()->json(['data' => $verification->applyReport($listing, $status, $report, $data['request_id'])]);
    }
}

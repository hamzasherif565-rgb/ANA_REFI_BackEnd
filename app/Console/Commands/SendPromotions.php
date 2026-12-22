<?php

namespace App\Console\Commands;

use App\Models\FeatureRequest;
use App\Services\PromotionMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendPromotions extends Command
{
    protected $signature = 'promotions:send';
    protected $description = 'Send approved paid promotions on their selected weekday';

    public function handle(PromotionMailer $mailer): int
    {
        $failed = false;
        $zone = config('promotions.timezone');
        $today = now($zone)->startOfDay();
        $campaigns = FeatureRequest::whereNotNull('package_code')->where('status', 'approved')
            ->where('payment_status', 'paid')->whereNotNull('next_send_at')
            ->where('next_send_at', '<=', now())->where('ends_at', '>', now())->get();
        foreach ($campaigns as $campaign) {
            $scheduled = $campaign->next_send_at->copy()->setTimezone($zone);
            if (!$scheduled->isSameDay($today)) {
                $next = $today->copy()->addDays(($campaign->send_day - $today->dayOfWeekIso + 7) % 7);
                $campaign->update(['next_send_at' => $next->utc()]);
                if (!$next->isSameDay($today)) continue;
            }
            try {
                $mailer->send($campaign);
                $campaign->update(['next_send_at' => $today->copy()->addWeek()->utc()]);
            } catch (\Throwable $error) {
                $failed = true;
                Log::warning('Promotion delivery failed', ['request_id' => $campaign->id, 'error' => $error->getMessage()]);
                $this->error('Delivery failed for '.$campaign->id);
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

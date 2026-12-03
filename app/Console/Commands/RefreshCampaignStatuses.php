<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Services\CampaignStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('adnetwork:refresh-campaign-statuses')]
#[Description('Recompute every campaign status (daily budget reset, funds, review state)')]
class RefreshCampaignStatuses extends Command
{
    public function handle(CampaignStatus $statuses): int
    {
        $count = 0;

        Campaign::query()->orderBy('id')->each(function (Campaign $campaign) use ($statuses, &$count) {
            $statuses->refresh($campaign);
            $count++;
        });

        $this->info("Refreshed {$count} campaigns.");

        return self::SUCCESS;
    }
}

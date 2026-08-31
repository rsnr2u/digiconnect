<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Phase 13 `api_rate_limit` numbers (60/120/300 per minute) were set
     * from the pre-existing global baseline (60/min, itself just a
     * placeholder from Phase 2) without weighing them against this app's own
     * already-shipped 2-second live-polling UI (crawl status, content
     * brief/draft generation, CMS publish status -- see `use-websites.ts`/
     * `use-content.ts`/`use-cms.ts`). A single active 2s poll alone is 30
     * req/min; a realistic session with a crawl running AND a content draft
     * generating AND a CMS publish check in flight can exceed 120 req/min
     * from polling alone, before counting normal navigation -- confirmed
     * live: a real logged-in session hit 429 on ordinary dashboard use, not
     * synthetic load. This migration scales the existing 1:2:5 Starter:
     * Growth:Agency ratio by 5x to give headroom over that real polling
     * load while still meaningfully bounding scripted abuse (Starter
     * 300/min = 5 sustained req/s). A data migration, not a hand-typed
     * UPDATE -- same versioned/rollback-capable path as the original
     * feature_limits rows.
     */
    public function up(): void
    {
        $this->apply(['starter' => 300, 'growth' => 600, 'agency' => 1500]);
    }

    public function down(): void
    {
        $this->apply(['starter' => 60, 'growth' => 120, 'agency' => 300]);
    }

    private function apply(array $limits): void
    {
        $featureId = DB::table('features')->where('key', 'api_rate_limit')->value('id');

        if ($featureId === null) {
            return;
        }

        $planIds = DB::table('plans')->pluck('id', 'slug');

        foreach ($limits as $slug => $limit) {
            if (! isset($planIds[$slug])) {
                continue;
            }

            DB::table('feature_limits')
                ->where('feature_id', $featureId)
                ->where('plan_id', $planIds[$slug])
                ->update(['limit_value' => $limit, 'updated_at' => now()]);
        }
    }
};

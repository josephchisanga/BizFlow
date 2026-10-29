<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Content\MarketingGuide;

/**
 * Marketing guidance: short, practical tips for traders as picture cards,
 * grouped by topic, then a step-by-step guide to posting on WhatsApp and
 * Facebook with a checklist and ready-made replies. Guidance only: nothing is
 * stored, no analytics, no social-media API calls, no customer tracking.
 */
final class MarketingController
{
    public function index(): void
    {
        require_auth();
        view_app('marketing/index', [
            'title'      => 'Marketing tips, BizFlow',
            'categories' => MarketingGuide::categories(),
            'tips'       => MarketingGuide::tips(),
            'posting'    => MarketingGuide::postingTips(),
            'checklist'  => MarketingGuide::postingChecklist(),
            'replies'    => MarketingGuide::quickReplies(),
        ]);
    }
}

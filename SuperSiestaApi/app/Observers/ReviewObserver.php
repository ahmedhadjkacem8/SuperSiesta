<?php

namespace App\Observers;

use App\Models\Review;
use App\Services\SeoRenderCache;

class ReviewObserver
{
    public function saved(Review $review): void
    {
        $this->invalidate();
    }

    public function deleted(Review $review): void
    {
        $this->invalidate();
    }

    private function invalidate(): void
    {
        SeoRenderCache::forgetHome();
    }
}

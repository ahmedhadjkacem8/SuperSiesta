<?php

namespace App\Observers;

use App\Models\Dimension;
use App\Services\SeoRenderCache;

class DimensionObserver
{
    public function saved(Dimension $dimension): void
    {
        $this->invalidate();
    }

    public function deleted(Dimension $dimension): void
    {
        $this->invalidate();
    }

    private function invalidate(): void
    {
        SeoRenderCache::forgetHome();
    }
}

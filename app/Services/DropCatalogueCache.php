<?php

namespace App\Services;

use App\Models\Drop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

class DropCatalogueCache
{
    private const CACHE_KEY = 'drops:catalogue:metadata';

    private const CACHE_TTL = 600; // 10 minutes

    public function getCatalogueMetadata(): Collection
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL,
            fn() => Drop::query()
                ->where('ends_at', '>', now())
                ->orderBy('starts_at')
                ->get([
                    'uuid',
                    'title',
                    'sku',
                    'price_cents',
                    'total_stock',
                    'starts_at',
                    'ends_at',
                ])
        );
    }

    public function clearCatalogueCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}

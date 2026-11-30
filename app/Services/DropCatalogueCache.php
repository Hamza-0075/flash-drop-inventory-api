<?php

namespace App\Services;

use App\Models\Drop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class DropCatalogueCache
{
    private const CACHE_KEY = 'drops:catalogue:metadata';

    private const METADATA_KEY_PREFIX = 'drops:metadata:';

    private const CACHE_TTL = 600;

    public function getCatalogueMetadata(): Collection
    {
        $cachedDrops = Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL,
            fn() => Drop::query()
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
                ->toArray()
        );

        // Convert cached arrays back into Drop models.
        $drops = Drop::hydrate($cachedDrops);

        $redis = Redis::connection('cache');

        foreach ($drops as $drop) {
            $metadata = [
                'uuid' => $drop->uuid,
                'starts_at' => $drop->starts_at->toISOString(),
                'ends_at' => $drop->ends_at->toISOString(),
            ];

            $redis->setex(
                self::METADATA_KEY_PREFIX . $drop->uuid,
                self::CACHE_TTL,
                json_encode($metadata, JSON_THROW_ON_ERROR)
            );
        }

        return $drops;
    }

    public function clearCatalogueCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function clearDropMetadata(Drop $drop): void
    {
        Redis::connection('cache')->del(
            self::METADATA_KEY_PREFIX . $drop->uuid
        );
    }
}

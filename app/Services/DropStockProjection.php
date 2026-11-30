<?php

namespace App\Services;

use App\Models\Drop;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;

class DropStockProjection
{
    private const KEY_PREFIX = 'drops:stock:';

    private const LOCK_TTL = 30;


    public function getAvailableStock(Drop $drop): int
    {
        $redis = Redis::connection('cache');

        $key = self::KEY_PREFIX . $drop->uuid;

        return $this->withStockLock($drop, function () use ($redis, $key, $drop) {

            $stock = $redis->get($key);

            if ($stock !== null) {
                return (int) $stock;
            }

            $freshDrop = Drop::query()->findOrFail($drop->uuid);

            $stock = (int) $freshDrop->available_stock;

            $redis->set($key, $stock);

            return $stock;
        });
    }


    public function withStockLock(Drop $drop, callable $callback): mixed
    {
        $lock = Cache::store('redis')
            ->lock("drops:stock:lock:{$drop->uuid}", self::LOCK_TTL);

        return $lock->block(5, function () use ($callback) {
            return $callback();
        });
    }

    public function syncFromDatabase(Drop $drop): int
    {
        $redis = Redis::connection('cache');

        $freshDrop = Drop::query()->findOrFail($drop->uuid);

        $stock = $freshDrop->available_stock;

        $redis->set(
            self::KEY_PREFIX . $drop->uuid,
            $stock
        );

        return $stock;
    }

    public function invalidate(Drop $drop): void
    {
        Redis::connection('cache')->del(
            self::KEY_PREFIX . $drop->uuid
        );
    }
}

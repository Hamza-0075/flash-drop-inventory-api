<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Services\DropStockProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class DropStockProjectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::connection('cache')->flushdb();
    }

    public function test_stock_projection_is_initialized_from_latest_mysql_value(): void
    {
        $drop = Drop::factory()->create([
            'total_stock' => 100,
            'available_stock' => 100,
        ]);

        // Simulate another operation changing MySQL stock.
        Drop::query()
            ->where('uuid', $drop->uuid)
            ->update(['available_stock' => 95]);

        $projection = app(DropStockProjection::class);

        $stock = $projection->getAvailableStock($drop);

        $this->assertSame(95, $stock);

        $this->assertSame(
            '95',
            Redis::connection('cache')->get("drops:stock:{$drop->uuid}")
        );
    }

    public function test_subsequent_stock_reads_use_redis_projection(): void
    {
        $drop = Drop::factory()->create([
            'available_stock' => 100,
        ]);

        $projection = app(DropStockProjection::class);

        $this->assertSame(100, $projection->getAvailableStock($drop));

        // Change MySQL directly. Redis should still return its cached value.
        Drop::query()
            ->where('uuid', $drop->uuid)
            ->update(['available_stock' => 80]);

        $this->assertSame(100, $projection->getAvailableStock($drop));
    }

    public function test_different_drops_have_separate_stock_projections(): void
    {
        $firstDrop = Drop::factory()->create([
            'available_stock' => 100,
        ]);

        $secondDrop = Drop::factory()->create([
            'available_stock' => 50,
        ]);

        $projection = app(DropStockProjection::class);

        $this->assertSame(100, $projection->getAvailableStock($firstDrop));

        $this->assertSame(50, $projection->getAvailableStock($secondDrop));
    }

    public function test_stock_projection_can_be_synchronized_from_mysql(): void
    {
        $drop = Drop::factory()->create([
            'available_stock' => 100,
        ]);

        $projection = app(DropStockProjection::class);

        $projection->getAvailableStock($drop);

        Drop::query()
            ->where('uuid', $drop->uuid)
            ->update(['available_stock' => 75]);

        $updatedStock = $projection->withStockLock(
            $drop,
            fn() => $projection->syncFromDatabase($drop)
        );

        $this->assertSame(75, $updatedStock);

        $this->assertSame(
            '75',
            Redis::connection('cache')->get("drops:stock:{$drop->uuid}")
        );
    }

    public function test_stock_lock_executes_callback(): void
    {
        $drop = Drop::factory()->create([
            'available_stock' => 100,
        ]);

        $projection = app(DropStockProjection::class);

        $result = $projection->withStockLock(
            $drop,
            fn() => 'lock acquired'
        );

        $this->assertSame('lock acquired', $result);
    }
}

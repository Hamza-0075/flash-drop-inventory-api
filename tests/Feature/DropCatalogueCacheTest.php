<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Services\DropCatalogueCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Illuminate\Support\Facades\Redis;

class DropCatalogueCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('drops:catalogue:metadata');
    }

    public function test_catalogue_metadata_is_cached_in_redis(): void
    {
        Drop::factory()->create([
            'sku' => 'FLASH-CACHE-001',
        ]);

        $service = app(DropCatalogueCache::class);

        $catalogue = $service->getCatalogueMetadata();

        $this->assertCount(1, $catalogue);

        $this->assertTrue(
            Cache::has('drops:catalogue:metadata')
        );
    }

    public function test_repeated_requests_reuse_cached_metadata(): void
    {
        Drop::factory()->create([
            'sku' => 'FLASH-CACHE-002',
        ]);

        $service = app(DropCatalogueCache::class);

        $firstResult = $service->getCatalogueMetadata();

        Drop::factory()->create([
            'sku' => 'FLASH-CACHE-003',
        ]);

        $secondResult = $service->getCatalogueMetadata();

        $this->assertCount(1, $firstResult);
        $this->assertCount(1, $secondResult);
    }

    public function test_expired_drops_are_included_in_cached_metadata(): void
    {
        $expiredDrop = Drop::factory()->create([
            'sku' => 'FLASH-CACHE-004',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
        ]);

        $activeDrop = Drop::factory()->create([
            'sku' => 'FLASH-CACHE-005',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(DropCatalogueCache::class);

        $catalogue = $service->getCatalogueMetadata();

        // Both drops should be included in cached metadata.
        $this->assertCount(2, $catalogue);

        // Expired drop metadata must also be available in Redis.
        $redis = Redis::connection('cache');

        $this->assertNotNull(
            $redis->get("drops:metadata:{$expiredDrop->uuid}")
        );

        $this->assertNotNull(
            $redis->get("drops:metadata:{$activeDrop->uuid}")
        );
    }

    public function test_individual_drop_metadata_is_stored_in_redis(): void
    {
        $drop = Drop::factory()->create([
            'sku' => 'FLASH-METADATA-001',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(DropCatalogueCache::class);

        $service->getCatalogueMetadata();

        $key = "drops:metadata:{$drop->uuid}";

        $redis = Redis::connection('cache');

        $storedMetadata = $redis->get($key);

        $this->assertNotNull($storedMetadata);

        $metadata = json_decode($storedMetadata, true);

        $this->assertEquals($drop->uuid, $metadata['uuid']);

        $this->assertEquals(
            $drop->starts_at->toISOString(),
            $metadata['starts_at']
        );

        $this->assertEquals(
            $drop->ends_at->toISOString(),
            $metadata['ends_at']
        );

        $ttl = $redis->ttl($key);

        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(600, $ttl);
    }
}

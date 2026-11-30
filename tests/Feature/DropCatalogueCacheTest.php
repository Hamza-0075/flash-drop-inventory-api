<?php

namespace Tests\Feature;

use App\Models\Drop;
use App\Services\DropCatalogueCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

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

    public function test_expired_drops_are_excluded_from_cached_metadata(): void
    {
        Drop::factory()->create([
            'sku' => 'FLASH-CACHE-004',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
        ]);

        Drop::factory()->create([
            'sku' => 'FLASH-CACHE-005',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        $service = app(DropCatalogueCache::class);

        $catalogue = $service->getCatalogueMetadata();

        $this->assertCount(1, $catalogue);

        $this->assertEquals(
            'FLASH-CACHE-005',
            $catalogue->first()->sku
        );
    }
}

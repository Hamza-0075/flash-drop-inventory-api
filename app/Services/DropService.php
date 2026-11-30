<?php

namespace App\Services;

use App\Models\Drop;
use App\Repositories\DropRepository;
use Illuminate\Support\Collection;

class DropService
{
    public function __construct(
        protected DropRepository $dropRepository,
        protected DropCatalogueCache $dropCatalogueCache,
        protected DropStockProjection $stockProjection
    ) {}
    #[\NoDiscard]
    public function getCatalogue(): Collection
    {
        return $this->dropCatalogueCache->getCatalogueMetadata()
            ->filter(fn(Drop $drop) => $drop->ends_at->isFuture())
            ->map(function (Drop $drop) {
                $drop->available_stock = $this->stockProjection
                    ->getAvailableStock($drop);

                return $drop;
            });
    }
}

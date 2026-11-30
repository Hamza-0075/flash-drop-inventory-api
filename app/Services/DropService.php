<?php

namespace App\Services;

use App\Repositories\DropRepository;
use Illuminate\Database\Eloquent\Collection;

class DropService
{
    public function __construct(
        protected DropRepository $dropRepository
    ) {}

    public function getCatalogue(): Collection
    {
        return $this->dropRepository->getActiveAndUpcoming();
    }
}

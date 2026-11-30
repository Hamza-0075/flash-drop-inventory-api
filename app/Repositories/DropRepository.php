<?php

namespace App\Repositories;

use App\Models\Drop;
use Illuminate\Database\Eloquent\Collection;

class DropRepository
{

    public function getActiveAndUpcoming(): Collection
    {
        return Drop::query()
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get();
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DropService;
use App\Http\Resources\Api\V1\DropResource;

class DropController extends Controller
{
    public function __construct(
        protected DropService $dropService
    ) {}

    public function index()
    {
        $drops = $this->dropService->getCatalogue();

        return DropResource::collection($drops);
    }
}

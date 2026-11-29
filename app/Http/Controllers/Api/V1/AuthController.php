<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AuthTokenRequest;
use App\Http\Resources\Api\V1\AuthTokenResource;
use App\Services\AuthService;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService
    ) {}

    public function store(AuthTokenRequest $request): AuthTokenResource
    {
        $result = $this->authService->generateToken(
            $request->validated()
        );

        return new AuthTokenResource($result);
    }
}

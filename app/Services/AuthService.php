<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Repositories\UserRepository;

class AuthService
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        protected UserRepository $userRepository
    ) {}

    public function generateToken(array $credentials): array
    {
        $user = $this->userRepository->findByEmail(
            $credentials['email']
        );

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken(
            $credentials['device_name'],
            ['drops:read', 'drops:reserve']
        )->plainTextToken;

        return [
            'token' => $token,
            'user' => $user,
        ];
    }
}

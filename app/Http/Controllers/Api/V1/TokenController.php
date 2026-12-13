<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Jetons d'accès de l'API (Sanctum, jetons personnels « Bearer »).
 * L'API n'utilise ni session ni cookie : pas de CSRF possible, le jeton est envoyé explicitement à chaque requête.
 */
class TokenController extends ApiController
{
    /**
     * POST /api/v1/tokens : échange email + mot de passe contre un jeton. Limité par adresse IP (force brute).
     * Le jeton en clair n'est montré qu'une fois : la base n'en garde que l'empreinte SHA-256.
     */
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        // Même message que l'email existe ou non : on ne révèle pas quels comptes existent
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Date d'expiration écrite sur le jeton : le client sait quand en redemander un (config sanctum.expiration)
        $token = $user->createToken($credentials['device_name'], ['*'], now()->addMinutes((int) config('sanctum.expiration')));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user),
        ], Response::HTTP_CREATED);
    }

    /**
     * DELETE /api/v1/tokens/current : révoque le jeton utilisé pour la requête (déconnexion).
     */
    public function destroy(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    /**
     * GET /api/v1/me : le compte du jeton.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:120',
            'mfa_code' => 'nullable|string|size:6',
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            LoginLog::query()->create([
                'email_attempted' => $credentials['email'],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'successful' => false,
                'failure_reason' => 'invalid_credentials',
                'logged_at' => now(),
            ]);
            throw ValidationException::withMessages(['email' => 'Identifiants invalides.']);
        }

        if ($user->status !== 'active' || $user->isLocked()) {
            LoginLog::query()->create([
                'user_id' => $user->id,
                'email_attempted' => $credentials['email'],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'successful' => false,
                'failure_reason' => 'inactive_or_locked',
                'logged_at' => now(),
            ]);
            throw ValidationException::withMessages(['email' => 'Compte inactif ou verrouillé.']);
        }

        LoginLog::query()->create([
            'user_id' => $user->id,
            'email_attempted' => $credentials['email'],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'successful' => true,
            'logged_at' => now(),
        ]);

        if ($user->mfa_enabled) {
            $mfa = app(\App\Services\Security\MfaService::class);
            if (empty($credentials['mfa_code'])) {
                return response()->json([
                    'message' => 'Code MFA requis.',
                    'mfa_required' => true,
                ], 403);
            }
            if (! $mfa->verifyUser($user, $credentials['mfa_code'])) {
                LoginLog::query()->create([
                    'user_id' => $user->id,
                    'email_attempted' => $credentials['email'],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'successful' => false,
                    'failure_reason' => 'invalid_mfa',
                    'logged_at' => now(),
                ]);
                throw ValidationException::withMessages(['mfa_code' => 'Code MFA invalide.']);
            }
        }

        $token = $user->createToken($credentials['device_name'] ?? 'api-token');

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'display_name' => $user->display_name,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'display_name' => $user->display_name,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }
}

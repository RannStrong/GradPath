<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return $this->errorResponse($request, 401, 'Email atau password salah.', 'UNAUTHENTICATED');
        }

        $token = $user->createToken('api')->plainTextToken;

        return $this->successResponse($request, [
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null && $user->currentAccessToken() !== null) {
            $user->currentAccessToken()->delete();
        }

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->successResponse($request, $this->userPayload($user));
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        $user->loadMissing('dosen');

        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'email' => $user->email,
            'role' => $user->role?->value,
            'dosen_id' => $user->dosen?->id,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function successResponse(Request $request, array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => [
                'request_id' => $this->requestId($request),
            ],
        ], $status);
    }

    private function errorResponse(Request $request, int $status, string $message, string $code): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => $code,
            'request_id' => $this->requestId($request),
        ], $status);
    }

    private function requestId(Request $request): string
    {
        $existing = $request->attributes->get('request_id');
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $header = $request->header('X-Request-Id');
        $requestId = is_string($header) && $header !== '' ? $header : (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        return $requestId;
    }
}

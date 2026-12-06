<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (Throwable $e, Request $request) {
            if (! $this->isApiRequest($request)) {
                return null;
            }

            if ($e instanceof PengajuanException) {
                return $this->errorResponse($request, $e->status, $e->getMessage(), $e->errorCode);
            }

            if ($e instanceof ValidationException) {
                return $this->errorResponse(
                    $request,
                    422,
                    'Data yang dikirim tidak valid.',
                    'VALIDATION_ERROR',
                    $e->errors(),
                );
            }

            if ($e instanceof AuthenticationException) {
                return $this->errorResponse($request, 401, 'Unauthenticated.', 'UNAUTHENTICATED');
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                $message = $e->getMessage() !== '' ? $e->getMessage() : 'Anda tidak berwenang mengakses resource ini.';

                return $this->errorResponse($request, 403, $message, 'FORBIDDEN');
            }

            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse($request, 404, 'Resource tidak ditemukan.', 'NOT_FOUND');
            }

            if ($e instanceof NotFoundHttpException) {
                $previous = $e->getPrevious();
                if ($previous instanceof ModelNotFoundException) {
                    return $this->errorResponse($request, 404, 'Resource tidak ditemukan.', 'NOT_FOUND');
                }

                return $this->errorResponse($request, 404, 'Endpoint tidak ditemukan.', 'NOT_FOUND');
            }

            if ($e instanceof ThrottleRequestsException) {
                return $this->errorResponse($request, 429, 'Terlalu banyak permintaan.', 'TOO_MANY_REQUESTS');
            }

            if ($e instanceof QueryException) {
                // Jangan bocorkan pesan SQL/detail DB ke klien.
                return $this->errorResponse($request, 500, 'Terjadi kesalahan pada server.', 'INTERNAL_ERROR');
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $code = match ($status) {
                    401 => 'UNAUTHENTICATED',
                    403 => 'FORBIDDEN',
                    404 => 'NOT_FOUND',
                    409 => 'CONFLICT',
                    422 => 'VALIDATION_ERROR',
                    429 => 'TOO_MANY_REQUESTS',
                    503 => 'SERVICE_UNAVAILABLE',
                    default => 'HTTP_ERROR',
                };

                $message = $e->getMessage() !== '' ? $e->getMessage() : 'Permintaan tidak dapat diproses.';

                return $this->errorResponse($request, $status, $message, $code);
            }

            return $this->errorResponse($request, 500, 'Terjadi kesalahan pada server.', 'INTERNAL_ERROR');
        });
    }

    protected function unauthenticated($request, AuthenticationException $exception): JsonResponse|\Symfony\Component\HttpFoundation\Response
    {
        if ($this->isApiRequest($request)) {
            return $this->errorResponse($request, 401, 'Unauthenticated.', 'UNAUTHENTICATED');
        }

        return redirect()->guest(route('login'));
    }

    private function isApiRequest(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function errorResponse(Request $request, int $status, string $message, string $code, array $errors = []): JsonResponse
    {
        $requestId = $this->requestId($request);

        $payload = [
            'message' => $message,
            'code' => $code,
        ];

        if (! empty($errors)) {
            $payload['errors'] = $errors;
        }

        $payload['request_id'] = $requestId;

        return response()->json($payload, $status)->header('X-Request-Id', $requestId);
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

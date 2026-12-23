<?php

namespace App\Shared;

use App\AI\AiUnavailable;
use App\Modules\Synchronization\IdempotencyMismatch;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** One error shape for the whole API. Internals never reach the client. */
final class ErrorResponse
{
    private const CODES = [401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 404 => 'NOT_FOUND', 405 => 'METHOD_NOT_ALLOWED',
        409 => 'CONFLICT', 419 => 'SESSION_EXPIRED', 422 => 'VALIDATION_FAILED', 429 => 'RATE_LIMITED'];

    private const MESSAGES = [404 => 'Data tidak ditemukan.', 405 => 'Metode tidak didukung.', 419 => 'Sesi berakhir. Muat ulang halaman.', 429 => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.'];

    public static function from(Throwable $e): JsonResponse
    {
        [$status, $code, $message, $extra] = match (true) {
            $e instanceof ValidationException => [422, 'VALIDATION_FAILED', $e->getMessage(), ['details' => $e->errors()]],
            $e instanceof AuthenticationException => [401, 'UNAUTHENTICATED', 'Silakan masuk terlebih dahulu.', []],
            $e instanceof VersionConflict => [409, 'VERSION_CONFLICT', $e->getMessage(), ['current' => $e->current]],
            $e instanceof IdempotencyMismatch => [409, 'IDEMPOTENCY_MISMATCH', $e->getMessage(), []],
            $e instanceof AiUnavailable => [503, 'AI_UNAVAILABLE', $e->getMessage(), []],
            $e instanceof HttpExceptionInterface => [$s = $e->getStatusCode(), self::CODES[$s] ?? 'HTTP_ERROR',
                self::MESSAGES[$s] ?? ($e->getMessage() ?: 'Permintaan tidak dapat diproses.'), []],
            default => [500, 'INTERNAL_ERROR', 'Terjadi kesalahan di server.', []],
        };

        return response()->json(['error' => compact('code', 'message') + $extra], $status,
            $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
    }
}

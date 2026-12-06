<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DeviceApiException extends HttpException
{
    /** @param array<string, string> $headers */
    public function __construct(int $status, private readonly string $errorCode, string $message, array $headers = [])
    {
        parent::__construct($status, $message, headers: $headers);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'invalid_device_credentials', 'Valid device credentials are required.', [
            'WWW-Authenticate' => 'Bearer realm="TaskBuddy device"',
        ]);
    }

    public function render(): JsonResponse
    {
        return self::response($this->getStatusCode(), $this->errorCode, $this->getMessage(), $this->getHeaders());
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, list<string>>  $fields
     */
    public static function response(int $status, string $code, string $message, array $headers = [], array $fields = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return response()->json(['error' => $error], $status, $headers + ['Cache-Control' => 'no-store']);
    }
}

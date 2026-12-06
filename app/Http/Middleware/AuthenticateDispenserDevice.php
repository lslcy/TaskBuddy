<?php

namespace App\Http\Middleware;

use App\Exceptions\DeviceApiException;
use App\Models\DispenserDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PDO;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateDispenserDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isSecure() && ! $this->trustLocalHttpsProxy($request) && ! $this->allowsIsolatedLoopback($request)) {
            throw new DeviceApiException(403, 'https_required', 'Use HTTPS for device requests.');
        }

        $this->limit('device-ingress:'.$request->ip(), 120);
        $token = $request->bearerToken();
        if ($token === null || ! preg_match('/\Atb_device_[0-9a-f]{64}\z/', $token)) {
            throw DeviceApiException::unauthorized();
        }

        $hash = hash('sha256', $token);
        $device = DispenserDevice::query()->where('token_hash', $hash)->where('is_enabled', true)->first();
        if ($device === null || ! hash_equals($device->token_hash, $hash)) {
            throw DeviceApiException::unauthorized();
        }

        $operation = $request->route()->getName();
        $limit = in_array($operation, ['device.scan', 'device.collection.cancel'], true) ? 30 : 60;
        $this->limit('device-operation:'.$device->id.':'.$operation, $limit);
        $request->attributes->set(DispenserDevice::class, $device);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function trustLocalHttpsProxy(Request $request): bool
    {
        $keyPath = config('device.https_proxy_key_file');
        $provided = $request->headers->get('X-TaskBuddy-Proxy-Key');
        if (! is_string($keyPath) || ! is_string($provided) || ! preg_match('/\A[0-9a-f]{64}\z/', $provided)
            || $request->server('REMOTE_ADDR') !== '127.0.0.1' || $request->getHost() !== '127.0.0.1'
            || $request->headers->get('X-Forwarded-Proto') !== 'https'
            || ! $request->routeIs('device.health', 'device.heartbeat', 'device.scan', 'device.collection.cancel')
            || ! is_file($keyPath)) {
            return false;
        }

        $expected = @file_get_contents($keyPath, length: 67);
        if ($expected === false || ! hash_equals(rtrim($expected, "\r\n"), $provided)) {
            return false;
        }

        $request->headers->remove('X-TaskBuddy-Proxy-Key');
        $request->server->remove('HTTP_X_TASKBUDDY_PROXY_KEY');
        $request->server->set('HTTPS', 'on');

        return true;
    }

    private function limit(string $key, int $attempts): void
    {
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw new DeviceApiException(429, 'rate_limited', 'Too many device requests. Retry after the indicated delay.', [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
            ]);
        }
        RateLimiter::hit($key, 60);
    }

    private function allowsIsolatedLoopback(Request $request): bool
    {
        if (! config('device.allow_loopback_http') || ! app()->environment('local', 'testing')
            || ! in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || ! in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
            return false;
        }

        $connection = DB::connection();
        $config = config('database.connections.'.$connection->getName());
        if (! empty($config['url']) || isset($config['read']) || isset($config['write'])) {
            return false;
        }

        return match ($connection->getDatabaseName()) {
            ':memory:' => app()->environment('testing') && $connection->getDriverName() === 'sqlite'
                && $this->usesInMemorySqlite($connection->getPdo()),
            'taskbuddy_qa' => in_array($connection->getDriverName(), ['mariadb', 'mysql'], true)
                && $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn() === 'taskbuddy_qa',
            default => false,
        };
    }

    private function usesInMemorySqlite(PDO $pdo): bool
    {
        $schemas = array_values(array_filter(
            $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC),
            static fn (array $schema): bool => $schema['name'] !== 'temp',
        ));

        return count($schemas) === 1 && $schemas[0]['name'] === 'main' && $schemas[0]['file'] === '';
    }
}

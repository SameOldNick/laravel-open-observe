<?php

namespace SameOldNick\OpenObserve\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SameOldNick\OpenObserve\DTOs\ApiResponse;
use Throwable;

class OpenObserveClient
{
    /**
     * Create a new class instance.
     *
     * @param  string  $baseUrl  The base URL of the OpenObserve instance.
     * @param  string  $organization  The organization name.
     * @param  string|null  $username  The username for basic authentication (optional).
     * @param  string|null  $password  The password for basic authentication (optional).
     * @param  array|null  $options  Additional HTTP client options (optional).
     * @param  string|null  $token  The authorization token for Bearer authentication (optional).
     * @param  array<string, mixed>|null  $retry  Retry configuration (optional).
     *                                            Example: ['enabled' => true, 'times' => 3, 'sleep' => 100, 'when' => null]
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $organization,
        private readonly ?string $username,
        private readonly ?string $password,
        private readonly ?array $options = null,
        private readonly ?string $token = null,
        private readonly ?array $retry = null,
    ) {
        $when = $this->retry['when'] ?? null;
        $isInvokableClass = is_string($when) && class_exists($when) && method_exists($when, '__invoke');

        if ($when !== null && ! is_bool($when) && ! is_callable($when) && ! $isInvokableClass) {
            throw new InvalidArgumentException('Retry "when" option must be a boolean, a callable, an invokable class name, or null.');
        }
    }

    /**
     * Send a single log entry to the OpenObserve instance.
     */
    public function sendSingleLog(string $stream, string $logData): ApiResponse
    {
        if (! $stream) {
            throw new InvalidArgumentException('Stream name cannot be empty.');
        }

        $response = $this->createHttpClient()
            ->withBody($logData, 'application/json')
            ->post($this->buildApiEndpointPath("/{$stream}/_json"));

        return $this->transformResponse($response);
    }

    /**
     * Send multiple log entries to the OpenObserve instance.
     */
    public function sendMultiLogs(string $stream, string $multiLogData): ApiResponse
    {
        if (! $stream) {
            throw new InvalidArgumentException('Stream name cannot be empty.');
        }

        $response = $this->createHttpClient()
            ->withBody($multiLogData, 'application/json')
            ->post($this->buildApiEndpointPath("/{$stream}/_multi"));

        return $this->transformResponse($response);
    }

    /**
     * Build the API endpoint URL path for a given suffix.
     */
    public function buildApiEndpointPath(string $suffix): string
    {
        return "/api/{$this->organization}/".ltrim($suffix, '/');
    }

    /**
     * Create a new HTTP client instance with the necessary configuration.
     */
    protected function createHttpClient(): PendingRequest
    {
        $request = Http::throw()->acceptJson();

        if ($this->token !== null && trim($this->token) !== '') {
            $request = $request->withHeader('Authorization', $this->token);
        } elseif ($this->username || $this->password) {
            $request = $request->withBasicAuth($this->username ?? '', $this->password ?? '');
        }

        if ($this->options) {
            $request = $request->withOptions($this->options);
        }

        if ($this->retry !== null && ($this->retry['enabled'] ?? false)) {
            $times = (int) ($this->retry['times'] ?? 3);
            $sleep = (int) ($this->retry['sleep'] ?? 100);
            $when = $this->retry['when'] ?? null;

            if (is_string($when) && class_exists($when) && method_exists($when, '__invoke')) {
                $when = app($when);

                if (! is_callable($when)) {
                    throw new InvalidArgumentException('Retry "when" class must be invokable.');
                }
            }

            $request = $request->retry($times, $sleep, function (Throwable $exception, PendingRequest $request, ?string $method) use ($when) {
                if ($when === null) {
                    return $this->shouldRetryHttpRequest($exception);
                }

                if (is_callable($when)) {
                    return (bool) $when($exception, $request, $method);
                }

                return (bool) $when;
            });
        }

        return $request->baseUrl($this->baseUrl);
    }

    /**
     * Determine if the HTTP request should be retried.
     */
    protected function shouldRetryHttpRequest(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        // Retry rate-limited (429) and server error (5xx) responses.
        return $exception instanceof RequestException
            && ($exception->response->serverError() || $exception->response->status() === 429);
    }

    /**
     * Transform the HTTP response into an ApiResponse object.
     */
    protected function transformResponse(Response $response): ApiResponse
    {
        return ApiResponse::fromResponse($response);
    }
}

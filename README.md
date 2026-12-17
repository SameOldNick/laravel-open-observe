# Laravel Open Observe

[![Tests](https://github.com/SameOldNick/laravel-open-observe/actions/workflows/tests.yml/badge.svg)](https://github.com/SameOldNick/laravel-open-observe/actions/workflows/tests.yml)
[![codecov](https://codecov.io/gh/SameOldNick/laravel-open-observe/graph/badge.svg?token=SKnilZ9qcA)](https://codecov.io/gh/SameOldNick/laravel-open-observe)

A Laravel package for sending application logs to [OpenObserve](https://openobserve.ai/).

## Table of Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
  - [Configuration options](#configuration-options)
  - [Retrying failed requests](#retrying-failed-requests)
  - [Response verification and failures](#response-verification-and-failures)
  - [Exception reporting](#exception-reporting)
- [Usage](#usage)
- [Testing the connection](#testing-the-connection)
  - [Programmatic usage](#programmatic-usage)
- [Laravel Boost](#laravel-boost)
- [Development](#development)
- [Security](#security)
- [License](#license)

## Requirements

- PHP 8.4 or later
- Laravel 12, or 13

## Installation

You can install the package via Composer:

```bash
composer require sameoldnick/laravel-open-observe
```

The package loads its configuration automatically. To publish a copy of the configuration file to your application, run:

```bash
php artisan vendor:publish --tag=openobserve-config
```

This publishes `config/openobserve.php`, which you can customize for exception reporting and other package settings.

## Configuration

Add a new logging channel to `config/logging.php`:

```php
return [
    // ...
    'channels' => [
        // ...
        'openobserve' => [
            'driver' => 'openobserve',
            'name' => env('OPENOBSERVE_LOGGER_NAME', 'openobserve'),
            'base_url' => env('OPENOBSERVE_URL', ''),
            'organization' => env('OPENOBSERVE_ORGANIZATION', 'default'),
            'stream' => env('OPENOBSERVE_STREAM', ''),
            'auth' => [
                // Alternatively, paste the Authorization header value from an ingest token.
                // When set, 'token' takes precedence over the username and password.
                // 'token' => env('OPENOBSERVE_TOKEN'),
                'username' => env('OPENOBSERVE_USERNAME'),
                'password' => env('OPENOBSERVE_PASSWORD'),
            ],
            'http_options' => [
                'timeout' => env('OPENOBSERVE_HTTP_TIMEOUT', 5),
                'connect_timeout' => env('OPENOBSERVE_HTTP_CONNECT_TIMEOUT', 5),
                'verify_response' => env('OPENOBSERVE_VERIFY_RESPONSE', true),
            ],
            'retry' => [
                'enabled' => env('OPENOBSERVE_RETRY_ENABLED', false),
                'times' => env('OPENOBSERVE_RETRY_TIMES', 3),
                'sleep' => env('OPENOBSERVE_RETRY_SLEEP', 100),
                'when' => null,
            ],
            'level' => env('OPENOBSERVE_LOG_LEVEL', 'debug'),
            'bubble' => true,
        ],
    ]
];
```

The package registers the `openobserve` logging driver. If you prefer Laravel's `custom` driver, you can still use `'driver' => 'custom'` with `'via' => \SameOldNick\OpenObserve\Factories\CreateOpenObserveLogger::class`.

The following environment variables can be set in your `.env` file to configure the logger:

```
# OpenObserve logging configuration. If you want to forward logs to OpenObserve, set the URI and credentials below.
#OPENOBSERVE_LOGGER_NAME=openobserve
#OPENOBSERVE_URL=https://logs.openobserve.com
#OPENOBSERVE_ORGANIZATION=default
#OPENOBSERVE_STREAM=your-stream
#OPENOBSERVE_USERNAME=your-username
#OPENOBSERVE_PASSWORD=your-password
#OPENOBSERVE_TOKEN="Basic <base64-encoded-username:password>"
#OPENOBSERVE_HTTP_TIMEOUT=5
#OPENOBSERVE_HTTP_CONNECT_TIMEOUT=5
#OPENOBSERVE_RETRY_ENABLED=false
#OPENOBSERVE_RETRY_TIMES=3
#OPENOBSERVE_RETRY_SLEEP=100
```

### Configuration options

| Option                            | Required | Description                                                                                                                                                       |
| --------------------------------- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `base_url`                        | Yes      | The base URL of your OpenObserve instance, such as `https://openobserve.example.com`.                                                                             |
| `organization`                    | Yes      | The OpenObserve organization used in the API path.                                                                                                                |
| `stream`                          | Yes      | The default stream that log entries are written to.                                                                                                               |
| `auth.username` / `auth.password` | No       | Basic authentication credentials. Authentication is omitted when both are empty.                                                                                  |
| `auth.token`                      | No       | Full `Authorization` header value (including the scheme), such as the one copied from an ingest token. Takes precedence over `auth.username` and `auth.password`. |
| `http_options`                    | No       | Options passed to Laravel's HTTP client, such as `timeout` and `connect_timeout`.                                                                                 |
| `http_options.verify_response`    | No       | Verifies the OpenObserve response body. Defaults to `true`.                                                                                                       |
| `retry.enabled`                   | No       | Enables retrying failed requests. Defaults to `false`.                                                                                                            |
| `retry.times`                     | No       | Total number of attempts, including the initial request. Defaults to `3`.                                                                                         |
| `retry.sleep`                     | No       | Delay between attempts in milliseconds. Defaults to `100`.                                                                                                        |
| `retry.when`                      | No       | A boolean, a callback, or an invokable class name (resolved from the container) that receives the exception, pending request, and HTTP method. Defaults to `null`, which retries connection errors, `429`, and `5xx` responses. |
| `name`                            | No       | The logger name included in each log record. Defaults to `openobserve`.                                                                                           |
| `level`                           | No       | The minimum Monolog level to send. Defaults to `debug`.                                                                                                           |
| `bubble`                          | No       | Whether records may bubble to subsequent Monolog handlers. Defaults to `true`.                                                                                    |

Single log entries are sent to `/api/{organization}/{stream}/_json`; batched entries use `/api/{organization}/{stream}/_multi`.

### Using an ingest token

OpenObserve presents ingest tokens as a complete `Authorization` header value, such as `Basic dXNlcjpwYXNzd29yZA==`. Paste that value into `auth.token` (or `OPENOBSERVE_TOKEN`) instead of decoding it into a username and password:

```php
'auth' => [
    'token' => env('OPENOBSERVE_TOKEN'),
],
```

The value is used verbatim as the `Authorization` header, so include the scheme (`Basic `, `Bearer `, and so on). When `auth.token` is set, `auth.username` and `auth.password` are ignored.

### Retrying failed requests

Enable `retry` to retry requests that fail due to connection errors, rate limiting (`429`), or server errors (`5xx`). Client errors such as `400` or `401` are not retried. When retries are exhausted, the final failure is thrown as usual.

```php
'retry' => [
    'enabled' => env('OPENOBSERVE_RETRY_ENABLED', true),
    'times' => env('OPENOBSERVE_RETRY_TIMES', 3),
    'sleep' => env('OPENOBSERVE_RETRY_SLEEP', 100),
    'when' => null,
],
```

`times` is the total number of attempts, so `times => 3` makes up to three requests.

Use `when` to override the failures that are retried. It accepts a boolean, a callback or invokable class name (resolved from the container) receiving the exception, the pending request, and the HTTP method, or `null` to use the default condition described above:

```php
'retry' => [
    'enabled' => true,
    'times' => 3,
    'sleep' => 100,
    // Only retry service unavailable responses.
    'when' => fn (Throwable $exception, PendingRequest $request, ?string $method) => $exception instanceof RequestException
        && $exception->response->status() === 503,
],
```

### Response verification and failures

With `verify_response` enabled, a response containing a non-2xx `code` or any `failed` entries throws a `RuntimeException`. HTTP and connection failures also throw, regardless of `verify_response`. Disable response verification only if you want to ignore OpenObserve body-level failures while still surfacing transport errors.

### Exception reporting

To report Laravel exceptions to OpenObserve, register `ReportsException` in `bootstrap/app.php`:

```php
use Illuminate\Foundation\Configuration\Exceptions;
use SameOldNick\OpenObserve\Handlers\ReportsException;

return Application::configure(basePath: dirname(__DIR__))
    // ...
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(
            ReportsException::create(config('openobserve.exceptions')),
        );
    })
    ->create();
```

The reporter uses the `exceptions` settings in `config/openobserve.php` and sends entries to the configured stream, which defaults to `exceptions`. You can disable exception reporting with `OPENOBSERVE_EXCEPTIONS_ENABLED=false` or filter exceptions with the `should_report` option.

## Usage

The `Log` facade or the `logs()` helper can be used to send messages to OpenObserve:

```php
use Illuminate\Support\Facades\Log;

Log::channel('openobserve')->info('This is a test log message.');
logs('openobserve')->info('Testing connection to OpenObserve.');
```

If OpenObserve is the default logging channel, you can log messages without specifying the channel:

```php
use Illuminate\Support\Facades\Log;

Log::info('This is a test log message.');
logs()->info('Testing connection to OpenObserve.');
logger()->info('Testing connection to OpenObserve.');
```

To send logs to OpenObserve alongside another channel, add it to your `stack` channel:

```php
'stack' => [
    'driver' => 'stack',
    'channels' => ['single', 'openobserve'],
    'ignore_exceptions' => false,
],
```

## Testing the connection

You can verify connectivity and authentication with:

```bash
php artisan openobserve:test-connection
```

The command sends a test entry to the configured stream. Available options:

```bash
# Use a different logging channel configuration
php artisan openobserve:test-connection --config-key=logging.channels.openobserve

# Send the test entry to a specific stream
php artisan openobserve:test-connection --stream=my-stream

# Print request and response details
php artisan openobserve:test-connection --debug
```

> **Note:** `--debug` prints request headers, including authentication credentials, and response details. Avoid capturing its output in shared or persistent logs.

### Programmatic usage

The connection test is available as a console-independent runner, so it can also be used from jobs or other services:

```php
use SameOldNick\OpenObserve\Support\OpenObserveConnectionTester;

$result = app(OpenObserveConnectionTester::class)->test(
    config: config('logging.channels.openobserve'),
);

if (! $result->successful) {
    throw new RuntimeException($result->message, previous: $result->exception);
}
```

The result exposes `successful`, `message`, `stream`, `response`, and `exception`.

## Laravel Boost

This package ships Boost AI guidelines in `resources/boost/guidelines/core.blade.php`. They are installed automatically when an application runs `php artisan boost:install`.

## Development

```bash
composer install
composer test
composer lint
composer format
```

## Security

Please review [SECURITY.md](SECURITY.md) for the vulnerability reporting policy.

## License

This package is open-sourced software licensed under the [MIT license](LICENSE).

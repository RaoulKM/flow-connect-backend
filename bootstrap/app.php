<?php

use App\Http\Middleware\Locale;
use App\Http\Middleware\TokenAuth;
use App\Support\Api;
use App\Support\FlowException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $m) {
        $m->prepend(Locale::class);
        $m->alias(['flow.auth' => TokenAuth::class]);
    })
    ->withExceptions(function (Exceptions $e) {
        $e->dontReport([FlowException::class]);
        $e->shouldRenderJsonWhen(fn (Request $r, Throwable $t) => true);
        $e->render(function (Throwable $t, Request $r) {
            if ($t instanceof FlowException) {
                return Api::error($t->key, $t->status, [], $t->params);
            }
            if ($t instanceof ValidationException) {
                return Api::error('validation', 422, array_keys($t->errors()));
            }
            if ($t instanceof HttpExceptionInterface) {
                $s = $t->getStatusCode();

                return Api::error(match ($s) {
                    401 => 'unauthenticated',403 => 'forbidden',404 => 'not_found',405 => 'method',409 => 'conflict',429 => 'rate_limit',default => 'request_error'
                }, $s);
            }
            if ($t instanceof UniqueConstraintViolationException) {
                return Api::error('conflict', 409);
            }

            return Api::error('internal', 500);
        });
    })->create();

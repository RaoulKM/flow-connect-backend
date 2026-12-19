<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Support\Api;
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
 ->withMiddleware(function(Middleware $m){
    $m->prepend(App\Http\Middleware\Locale::class);
    $m->alias(['flow.auth'=>App\Http\Middleware\TokenAuth::class]);
 })
 ->withExceptions(function(Exceptions $e){
    $e->dontReport([\App\Support\FlowException::class]);
    $e->shouldRenderJsonWhen(fn(Request $r, Throwable $t)=>true);
    $e->render(function(Throwable $t, Request $r){
        if($t instanceof App\Support\FlowException) return Api::error($t->key,$t->status);
        if($t instanceof Illuminate\Validation\ValidationException) return Api::error('validation',422,array_keys($t->errors()));
        if($t instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){
            $s=$t->getStatusCode(); return Api::error(match($s){401=>'unauthenticated',403=>'forbidden',404=>'not_found',405=>'method',409=>'conflict',429=>'rate_limit',default=>'request_error'},$s);
        }
        if($t instanceof Illuminate\Database\UniqueConstraintViolationException) return Api::error('conflict',409);
        return Api::error('internal',500);
    });
 })->create();

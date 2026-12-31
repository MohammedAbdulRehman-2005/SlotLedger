<?php

declare(strict_types=1);
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/health')
    ->withMiddleware(function (Middleware $m) {
        $m->preventRequestForgery(except: ['hooks/razorpay']);
    })
    ->withExceptions(function (Exceptions $e) {
        $e->shouldRenderJsonWhen(fn ($r) => $r->is('api/*', 'hooks/*') || $r->expectsJson());
        $e->report(function (Throwable $error) {
            if ($error instanceof Illuminate\Database\QueryException && app()->environment('integration')) {
                logger()->error('SQL failure', ['code'=>$error->getCode(),'frames'=>array_slice(array_values(array_filter(array_map(fn($f)=>isset($f['class']) ? class_basename($f['class']).'.'.$f['function'] : null,$error->getTrace()))),0,14)]);
            }
            logger()->error(get_class($error), ['code' => $error->getCode(), 'file' => basename($error->getFile()), 'line' => $error->getLine()]);
        })->stop();
    })->create();

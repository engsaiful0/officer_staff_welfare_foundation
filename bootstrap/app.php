<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\LocaleMiddleware;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\AuthorizeRoute;

return Application::configure(basePath: dirname(__DIR__))
  ->withRouting(
    web: __DIR__ . '/../routes/web.php',
    commands: __DIR__ . '/../routes/console.php',
    health: '/up',
  )
  ->withMiddleware(function (Middleware $middleware) {
    $middleware->web([
      LocaleMiddleware::class,
      AuthorizeRoute::class,
    ]);
    // Check access before route records are looked up
    $middleware->prependToPriorityList(
      before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
      prepend: AuthorizeRoute::class,
    );
    $middleware->alias([
        'permission' => CheckPermission::class,
    ]);
  })
  ->withExceptions(function (Exceptions $exceptions) {
    //
  })->create();

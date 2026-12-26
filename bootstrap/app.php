<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Outermost, so that error pages get the headers too.
        $middleware->append(SecurityHeaders::class);
        // Records are looked up after the language is set, so "not found" pages are translated.
        $middleware->web(remove: [SubstituteBindings::class], append: [SetLocale::class, EnsureUserIsActive::class, SubstituteBindings::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A form left open too long: return to it with what was typed, instead of an error page.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 419 || ! $request->hasSession()) {
                return $response;
            }
            (new SetLocale)->handle($request, fn () => null);

            return back()->withInput($request->except('_token', 'password', 'password_confirmation'))->with('expired', __('ui.page_expired'));
        });
    })->create();

<?php

use App\Http\Middleware\AccountChecks;
use App\Http\Middleware\RequireConnectedEmail;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\ResponseHeaders;
use App\Http\Middleware\SingleValueInputs;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',   // webhook and /test-db
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',                        // keep them at /webhook and /test-db
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ->middleware('role:lab_staff,admin') on a route = only those roles
        // 'account': turned-off accounts are logged out; a password typed by an admin must be replaced first
        // 'email.connected': reps book only after connecting their Gmail or PUP webmail
        $middleware->alias([
            'role' => RequireRole::class,
            'account' => AccountChecks::class,
            'email.connected' => RequireConnectedEmail::class,
        ]);

        // A form left open after logging out (another tab) answers "Page expired" (419) rather than bouncing to log in
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ValidateCsrfToken::class);

        $middleware->append(ResponseHeaders::class);

        // A field sent as a list where one value is expected (?date[]=1) is treated as not sent, not a server error
        $middleware->web(prepend: [SingleValueInputs::class]);

        // A logged-in user who opens /login goes to their own home page
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homeUrl());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Not logged in (never was, logged out in another tab, or the session ended). Laravel accepts same-origin posts
        // without a token, so a stale form lands here rather than on "Page expired": say why, and after logging in go back
        // to the page the form was on (only if it is on this site: the Referer header is whatever the other site sent).
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $page = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();
            if (str_starts_with($page, $request->getSchemeAndHttpHost().'/')) {
                $request->session()->put('url.intended', $page);
            }

            return redirect()->route('login')->with('login_required', $request->isMethod('GET')
                ? 'Log in to continue.'
                : 'You were logged out, so that wasn’t saved. Log in and try again.');
        });

        // An emailed link that expired or was cut short: "connect your email", a class's face-to-face buttons
        // (Phase 10), which work until the class ends, or the buttons of a request to change an Admin's account
        $exceptions->render(fn (InvalidSignatureException $e, Request $request) => response()->view('auth.email_link', [
            'ok' => false,
            'message' => match (true) {
                $request->is('class-check/*') => 'This link has expired (it works until the class ends) or isn’t complete. Block accounts can also answer on their home page.',
                $request->is('account-requests/*') => 'This link has expired (a request ends after 7 days without an answer) or isn’t complete. Nothing was changed. Waiting requests are also on your home page.',
                default => 'This link has expired or isn’t complete. Log in and send a new one from My account.',
            },
        ], 403));
    })->create();

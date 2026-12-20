<?php

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ConflictException;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Faqat ichki Docker tarmog‘idagi nginx proxy sifatida ishonchli; nginx X-Forwarded-* ni o‘zi qayta yozadi.
        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
        // Production’da faqat APP_URL domeni (local va testlarda o‘chiq)
        $middleware->trustHosts();
        // API uchun login sahifasiga redirect yo‘q — har doim JSON 401
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
        $middleware->alias(['active' => EnsureUserIsActive::class]);
        $middleware->throttleApi('api');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport([BusinessRuleException::class, ConflictException::class]);

        $json = fn (string $message, int $status, string $code, array $extra = []) => response()->json(
            array_merge(['message' => $message, 'code' => $code], $extra),
            $status,
        );

        $exceptions->render(function (ValidationException $e, Request $request) use ($json) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json($e->validator->errors()->first() ?: __('Ma’lumotlarda xatolik bor'), $e->status, 'validation_error', ['errors' => $e->errors()]);
            }
        });
        $exceptions->render(function (BusinessRuleException $e) use ($json) {
            return $json($e->getMessage(), 422, $e->errorCode, array_filter(['errors' => $e->errors ?: null, 'details' => $e->details ?: null]));
        });
        $exceptions->render(fn (ConflictException $e) => $json($e->getMessage() ?: __('Hujjat holati allaqachon o‘zgargan. Sahifani yangilang.'), 409, 'conflict'));
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($json) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json(__('Tizimga kirish talab qilinadi'), 401, 'unauthenticated');
            }
        });
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($json) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json(__('Bu amalni bajarish uchun ruxsatingiz yo‘q'), 403, 'forbidden');
            }
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($json) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return $json(__('Ma’lumot topilmadi'), 404, 'not_found');
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($json) {
            return $json(__('Juda ko‘p urinish. Birozdan keyin qayta urinib ko‘ring.'), 429, 'too_many_requests')
                ->withHeaders($e->getHeaders());
        });
        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($json) {
            return $json(__('Sessiya muddati tugagan. Sahifani yangilang.'), 419, 'csrf_mismatch');
        });
        $exceptions->render(function (Throwable $e, Request $request) use ($json) {
            if (! ($request->is('api/*') || $request->expectsJson()) || config('app.debug')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface) {
                return $json(__('So‘rovni bajarib bo‘lmadi'), $e->getStatusCode(), 'http_error');
            }

            return $json(__('Serverda kutilmagan xatolik yuz berdi. Iltimos, keyinroq urinib ko‘ring.'), 500, 'server_error');
        });
    })->create();

<?php

use App\Console\Commands\ExpireUnpaidOrders;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureOwner;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withCommands([
        ExpireUnpaidOrders::class,
        \App\Console\Commands\ResetYearlyPoints::class,
    ])
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        // Cek setiap menit untuk order QRIS/VA yang pembayarannya kedaluwarsa
        $schedule->command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();

        // Reset poin member tiap awal tahun. Dicek harian; hanya jalan sekali per tahun.
        $schedule->command('loyalty:reset-yearly')->dailyAt('00:05')->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckRole::class,
            'admin' => EnsureAdmin::class,
            'owner' => EnsureOwner::class,
        ]);
        // Redirect guests to admin login when they try to enter the dashboard.
        $middleware->redirectGuestsTo(fn() => route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                    'data' => $e->errors(),
                ], 422);
            }

            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => 'Unauthenticated',
                ], 401);
            }

            if (
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
            ) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => 'Resource tidak ditemukan',
                ], 404);
            }

            if ($e instanceof HttpException) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => $e->getMessage() ?: 'Error',
                ], $e->getStatusCode());
            }

            $status = 500;
            $message = config('app.debug') ? $e->getMessage() : 'Terjadi kesalahan pada server';

            return response()->json([
                'success' => false,
                'data' => null,
                'message' => $message,
            ], $status);
        });
    })->create();

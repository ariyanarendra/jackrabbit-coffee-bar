<?php

use App\Exceptions\KonflikIdempotensiException;
use App\Exceptions\StokTidakMencukupiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use App\Http\Middleware\VerifikasiJwt;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'jwt' => VerifikasiJwt::class,
        ]);

        $middleware->prependToPriorityList(
        ThrottleRequests::class,
        VerifikasiJwt::class,
    );
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (
            ThrottleRequestsException $exception,
            Request $request,
        ): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Terlalu banyak permintaan',
                'status' => 429,
                'detail' => 'Batas permintaan klien terlampaui. Coba lagi setelah waktu pada header Retry-After.',
                'instance' => $request->getPathInfo(),
            ], 429, [
                ...$exception->getHeaders(),
                'Content-Type' => 'application/problem+json',
            ]);
        });

        $exceptions->render(function (
            ValidationException $exception,
            Request $request,
        ): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $detail = collect($exception->errors())
                ->flatten()
                ->first();

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Request tidak valid',
                'status' => 422,
                'detail' => $detail,
                'instance' => $request->getPathInfo(),
            ], 422, [
                'Content-Type' => 'application/problem+json',
            ]);
        });


        $exceptions->render(function (
            NotFoundHttpException $exception,
            Request $request,
        ): ?JsonResponse {
            $previous = $exception->getPrevious();

            if (
                ! $request->is('api/*')
                || ! $previous instanceof ModelNotFoundException
            ) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Menu tidak ditemukan',
                'status' => 404,
                'detail' => 'Menu yang diminta tidak ditemukan.',
                'instance' => $request->getPathInfo(),
            ], 404, [
                'Content-Type' => 'application/problem+json',
            ]);
        });

        $exceptions->render(function (
            StokTidakMencukupiException $exception,
            Request $request,
        ): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Stok tidak mencukupi',
                'status' => 409,
                'detail' => $exception->getMessage(),
                'instance' => $request->getPathInfo(),
            ], 409, [
                'Content-Type' => 'application/problem+json',
            ]);
        });

        $exceptions->render(function (
            KonflikIdempotensiException $exception,
            Request $request,
        ): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Konflik idempotensi',
                'status' => 409,
                'detail' => $exception->getMessage(),
                'instance' => $request->getPathInfo(),
            ], 409, [
                'Content-Type' => 'application/problem+json',
            ]);
        });

        $exceptions->render(function (
            Throwable $exception,
            Request $request,
        ): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Kesalahan internal',
                'status' => 500,
                'detail' => 'Terjadi kesalahan internal pada server.',
                'instance' => $request->getPathInfo(),
            ], 500, [
                'Content-Type' => 'application/problem+json',
            ]);
        });
    })->create();

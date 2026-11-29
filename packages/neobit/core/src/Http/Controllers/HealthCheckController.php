<?php

namespace Neobit\Core\Http\Controllers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * 死活監視（GET /up）。応答できれば200のup、確かめの途中で例外が出れば500のdownを、テキストかJSONで返す。
 * Laravelの/upと同じ働きで、Bladeの画面を使わない。Laravelの/upの画面はview:cacheでコンパイルされず、
 * apacheがコンパイル済みの画面の場所に書けないサーバーでは、開くたびにエラーになるため。
 * 確かめる中身は、LaravelのDiagnosingHealthのイベントの受け手が決める。
 */
class HealthCheckController
{
    public function __invoke(Request $request): Response|JsonResponse
    {
        // 確かめの受け手を動かす。例外は記録し、デバッグのときはそのまま出す
        $healthy = true;
        try {
            Event::dispatch(new DiagnosingHealth());
        } catch (Throwable $e) {
            if (app()->hasDebugModeEnabled()) {
                throw $e;
            }

            report($e);
            $healthy = false;
        }

        $status = $healthy ? 'up' : 'down';
        $code = $healthy ? 200 : 500;

        // JSONを求める要求には、Laravelの/upと同じ形で返す
        if ($request->expectsJson()) {
            return response()->json(['status' => $status], $code);
        }

        return response($status."\n", $code)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}

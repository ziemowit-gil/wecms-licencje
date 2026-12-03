<?php

namespace App\Http\Controllers\Api;

use App\Hub\OrderService;
use App\Hub\Przelewy24;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** POST /api/v1/p24/notify — powiadomienie Przelewy24 o wpłacie. */
class P24NotifyController extends Controller
{
    public function __invoke(Request $request, Przelewy24 $p24, OrderService $orders)
    {
        $order = $p24->configured() ? $p24->handleNotification($request->all()) : null;
        if (! $order) {
            return response('', 400);
        }

        $orders->markPaid($order, 'p24');

        return response('OK');
    }
}

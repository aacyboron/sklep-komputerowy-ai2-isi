<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderApiController extends Controller
{
    private function visibleOrders(Request $request)
    {
        return DB::table('orders')->when(!(bool) $request->user()->is_Admin, fn ($query) => $query->where('user_id', $request->user()->id));
    }

    private function formatOrder(object $order): array
    {
        return [
            'id' => (int) $order->id,
            'user_id' => $order->user_id === null ? null : (int) $order->user_id,
            'status' => $order->tracking_status,
            'shipping_method_id' => $order->shipping_method_id === null ? null : (int) $order->shipping_method_id,
            'shipping_cost' => $order->shipping_cost === null ? null : (float) $order->shipping_cost,
            'payment_method' => $order->payment_method,
            'created_at' => $order->created_at,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $orders = $this->visibleOrders($request)->orderByDesc('id')->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($orders->through(fn ($order) => $this->formatOrder($order)));
    }

    public function show(Request $request, int $order): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        $record = $this->visibleOrders($request)->where('id', $order)->first();
        if (!$record) return response()->json(['message' => 'Nie znaleziono zamówienia.'], 404);
        $items = DB::table('order_items')->where('order_id', $record->id)->orderBy('id')->get();
        $data = $this->formatOrder($record);
        $data['items'] = $items->map(fn ($item) => [
            'id' => (int) $item->id,
            'product_id' => $item->product_id === null ? null : (int) $item->product_id,
            'quantity' => (int) $item->quantity,
            'unit_price' => (float) $item->unit_price,
        ])->values();
        return response()->json(['data' => $data]);
    }
}

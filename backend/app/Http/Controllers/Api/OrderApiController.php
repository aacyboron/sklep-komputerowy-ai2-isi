<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderApiController extends Controller
{
    private function visibleOrders(Request $request)
    {
        return DB::table('orders')->when(!(bool) $request->user()->is_Admin, fn ($query) => $query->where('user_id', $request->user()->id));
    }

    private function formatOrder(object $order): array
    {
        $itemsTotal = (float) DB::table('order_items')->where('order_id', $order->id)
            ->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')->value('total');
        return [
            'id' => (int) $order->id,
            'user_id' => $order->user_id === null ? null : (int) $order->user_id,
            'status' => $order->tracking_status,
            'shipping_method_id' => $order->shipping_method_id === null ? null : (int) $order->shipping_method_id,
            'shipping_cost' => $order->shipping_cost === null ? null : (float) $order->shipping_cost,
            'items_total' => round($itemsTotal, 2),
            'total' => round($itemsTotal + (float) $order->shipping_cost, 2),
            'payment_method' => $order->payment_method,
            'shipping_first_name' => $order->shipping_first_name,
            'shipping_last_name' => $order->shipping_last_name,
            'shipping_phone' => $order->shipping_phone,
            'shipping_street' => $order->shipping_street,
            'shipping_postal_code' => $order->shipping_postal_code,
            'shipping_city' => $order->shipping_city,
            'pickup_point_info' => $order->pickup_point_info,
            'created_at' => $order->created_at,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,oldest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $query = $this->visibleOrders($request);
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($query) use ($pattern) {
                $query->whereRaw('LOWER(shipping_first_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(shipping_last_name) LIKE ?', [$pattern]);
            });
        }
        if (filled($data['status'] ?? null)) $query->where('tracking_status', $data['status']);
        if (($data['sort'] ?? 'newest') === 'oldest') $query->orderBy('id');
        else $query->orderByDesc('id');
        $orders = $query->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($orders->through(fn ($order) => $this->formatOrder($order)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'recipient_first_name' => ['required', 'string', 'max:100'],
            'recipient_last_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'max:20'],
            'shipping_method_id' => ['required', 'integer', 'exists:shipping_methods,id'],
            'payment_method' => ['required', 'in:blik,card,cod'],
            'terms_accepted' => ['accepted'],
            'street' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:100'],
            'pickup_point_info' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $shipping = DB::table('shipping_methods')->where('id', $data['shipping_method_id'])->first();
        if (!$shipping) throw ValidationException::withMessages(['shipping_method_id' => 'Nie znaleziono dostawy.']);
        $deliveryName = mb_strtolower($shipping->name);
        $courier = str_contains($deliveryName, 'kurier');
        $personal = str_contains($deliveryName, 'osobist') || str_contains($deliveryName, 'siedzib');
        if ($courier && (!filled($data['street'] ?? null) || !filled($data['postal_code'] ?? null) || !filled($data['city'] ?? null))) {
            throw ValidationException::withMessages(['street' => 'Uzupełnij adres dostawy.']);
        }
        if (!$courier && !$personal && !filled($data['pickup_point_info'] ?? null)) {
            throw ValidationException::withMessages(['pickup_point_info' => 'Wybierz punkt odbioru.']);
        }
        $items = collect($data['items'])->sortBy('product_id')->values();
        $orderId = DB::transaction(function () use ($request, $data, $shipping, $courier, $personal, $items) {
            $products = DB::table('products')->whereIn('id', $items->pluck('product_id'))
                ->where('isarchival', 0)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($items as $item) {
                $product = $products->get($item['product_id']);
                if (!$product || (int) $product->stock_quantity < (int) $item['quantity']) {
                    throw ValidationException::withMessages(['items' => 'Produkt nie istnieje lub brakuje go na stanie.']);
                }
            }
            $id = DB::table('orders')->insertGetId([
                'user_id' => $request->user()->id, 'shipping_method_id' => $shipping->id,
                'tracking_status' => 'Nowe', 'shipping_cost' => $shipping->price,
                'shipping_first_name' => $data['recipient_first_name'], 'shipping_last_name' => $data['recipient_last_name'],
                'shipping_phone' => $data['recipient_phone'], 'shipping_street' => $courier ? $data['street'] : null,
                'shipping_postal_code' => $courier ? $data['postal_code'] : null, 'shipping_city' => $courier ? $data['city'] : null,
                'payment_method' => $data['payment_method'],
                'pickup_point_info' => $courier ? 'Kurier: Standard' : ($personal ? 'Siedziba firmy - al. Tadeusza Rejtana 16C, Rzeszów' : $data['pickup_point_info']),
                'created_at' => now(),
            ]);
            foreach ($items as $item) {
                $product = $products->get($item['product_id']);
                $price = $product->promo_price !== null && (float) $product->promo_price < (float) $product->base_price
                    ? $product->promo_price : $product->base_price;
                DB::table('order_items')->insert(['order_id' => $id, 'product_id' => $product->id,
                    'quantity' => $item['quantity'], 'unit_price' => $price]);
                DB::table('products')->where('id', $product->id)->decrement('stock_quantity', $item['quantity']);
            }
            foreach ($items as $item) {
                $cartItem = DB::table('cart_items')->where('user_id', $request->user()->id)
                    ->where('product_id', $item['product_id'])->lockForUpdate()->first();
                if (!$cartItem) continue;
                if ((int) $cartItem->quantity <= (int) $item['quantity']) {
                    DB::table('cart_items')->where('id', $cartItem->id)->delete();
                } else {
                    DB::table('cart_items')->where('id', $cartItem->id)->decrement('quantity', $item['quantity']);
                }
            }
            return $id;
        });
        return response()->json(['data' => $this->formatOrder($this->visibleOrders($request)->where('id', $orderId)->first()),
            'message' => 'Zamówienie złożone. Płatność jest symulowana.'], 201);
    }

    public function shippingMethods(): JsonResponse
    {
        return response()->json(['data' => DB::table('shipping_methods')->orderBy('id')->get(['id', 'name', 'price'])]);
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

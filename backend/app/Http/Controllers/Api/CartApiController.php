<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = DB::table('cart_items as c')->join('products as p', 'p.id', '=', 'c.product_id')
            ->where('c.user_id', $request->user()->id)->where('p.isarchival', 0)
            ->orderBy('c.id')->get(['p.id', 'p.name', 'p.image_url', 'p.base_price', 'p.promo_price', 'p.stock_quantity', 'c.quantity'])
            ->map(function ($item) {
                $price = $item->promo_price !== null && (float) $item->promo_price < (float) $item->base_price
                    ? (float) $item->promo_price : (float) $item->base_price;
                return ['product_id' => (int) $item->id, 'name' => $item->name, 'quantity' => (int) $item->quantity,
                    'unit_price' => $price, 'total' => round($price * $item->quantity, 2), 'stock' => (int) $item->stock_quantity, 'image_url' => $item->image_url];
            });
        return response()->json(['data' => $items, 'total' => round($items->sum('total'), 2)]);
    }

    public function put(Request $request, int $product): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:100']]);
        $item = DB::table('products')->where('id', $product)->where('isarchival', 0)->first(['id', 'stock_quantity']);
        if (!$item) return response()->json(['message' => 'Nie znaleziono produktu.'], 404);
        if ((int) $item->stock_quantity < $data['quantity']) return response()->json(['message' => 'Niewystarczający stan magazynowy.'], 422);
        $query = DB::table('cart_items')->where('user_id', $request->user()->id)->where('product_id', $product);
        if ($query->exists()) $query->update(['quantity' => $data['quantity']]);
        else DB::table('cart_items')->insert(['user_id' => $request->user()->id, 'product_id' => $product, 'quantity' => $data['quantity']]);
        return response()->json(['message' => 'Koszyk zaktualizowany.']);
    }

    public function delete(Request $request, int $product): JsonResponse
    {
        DB::table('cart_items')->where('user_id', $request->user()->id)->where('product_id', $product)->delete();
        return response()->json(null, 204);
    }

    public function clear(Request $request): JsonResponse
    {
        DB::table('cart_items')->where('user_id', $request->user()->id)->delete();
        return response()->json(null, 204);
    }
}

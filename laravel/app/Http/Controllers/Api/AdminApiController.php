<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Arr;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminApiController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
    }

    public function statistics(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $view = app(AdminController::class)->index($request);
        return response()->json(['data' => Arr::only($view->getData(), [
            'storeStats', 'accountStats', 'shopStats', 'categoryChartData', 'modelChartDataByCategory',
        ])]);
    }

    public function setUserStatus(Request $request, User $user): JsonResponse
    {
        $this->authorizeAdmin($request);
        if ($user->is_Admin) return response()->json(['message' => 'Nie można zablokować administratora.'], 403);
        $data = $request->validate(['status' => ['required', 'in:active,suspended,banned']]);
        $ends = match ($data['status']) {
            'active' => now(), 'suspended' => now()->addDays(7), default => DB::raw("'infinity'"),
        };
        DB::table('bans')->insert(['id_users' => $user->id, 'end_time' => $ends, 'reason' => 'Zmiana statusu przez API administratora']);
        return response()->json(['message' => 'Status konta zmieniony.', 'status' => $data['status']]);
    }

    public function restoreProduct(Request $request, int $product): JsonResponse
    {
        $this->authorizeAdmin($request);
        $model = Product::withoutGlobalScope('active')->findOrFail($product);
        if (!$model->isarchival) return response()->json(['message' => 'Produkt jest już aktywny.'], 409);
        $model->forceFill(['isarchival' => 0, 'archivaldate' => null])->save();
        return response()->json(['message' => 'Produkt przywrócony.']);
    }

    public function storeShipping(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'price' => ['required', 'numeric', 'min:0', 'max:999999.99']]);
        $id = DB::table('shipping_methods')->insertGetId(['name' => trim($data['name']), 'price' => round((float) $data['price'], 2)]);
        return response()->json(['data' => DB::table('shipping_methods')->where('id', $id)->first(['id', 'name', 'price'])], 201);
    }

    public function updateShipping(Request $request, int $method): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'], 'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999.99']]);
        if (!$data) return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        if (!DB::table('shipping_methods')->where('id', $method)->exists()) return response()->json(['message' => 'Nie znaleziono dostawy.'], 404);
        if (isset($data['name'])) $data['name'] = trim($data['name']);
        if (isset($data['price'])) $data['price'] = round((float) $data['price'], 2);
        DB::table('shipping_methods')->where('id', $method)->update($data);
        return response()->json(['data' => DB::table('shipping_methods')->where('id', $method)->first(['id', 'name', 'price'])]);
    }

    public function updateOrder(Request $request, int $order): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'tracking_status' => ['sometimes', 'nullable', 'string', 'max:100'],
            'shipping_method_id' => ['sometimes', 'nullable', 'integer', 'exists:shipping_methods,id'],
            'shipping_cost' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pickup_point_info' => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'shipping_last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'shipping_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'shipping_street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'shipping_postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        if (!$data) return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        if (!DB::table('orders')->where('id', $order)->exists()) return response()->json(['message' => 'Nie znaleziono zamówienia.'], 404);
        DB::table('orders')->where('id', $order)->update($data);
        return response()->json(['message' => 'Zamówienie zmienione.']);
    }

    public function attributes(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $table = Schema::hasTable('attribute_cathegory') ? 'attribute_cathegory' : 'attribute_category';
        return response()->json(['data' => DB::table($table)->orderBy('id')->get(['id', 'name'])]);
    }

    public function storeAttribute(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100']]);
        $table = Schema::hasTable('attribute_cathegory') ? 'attribute_cathegory' : 'attribute_category';
        $id = DB::table($table)->insertGetId(['name' => trim($data['name'])]);
        return response()->json(['data' => ['id' => $id, 'name' => trim($data['name'])]], 201);
    }

    public function updateAttribute(Request $request, int $attribute): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100']]);
        $table = Schema::hasTable('attribute_cathegory') ? 'attribute_cathegory' : 'attribute_category';
        if (!DB::table($table)->where('id', $attribute)->exists()) return response()->json(['message' => 'Nie znaleziono atrybutu.'], 404);
        DB::table($table)->where('id', $attribute)->update(['name' => trim($data['name'])]);
        return response()->json(['data' => ['id' => $attribute, 'name' => trim($data['name'])]]);
    }
}

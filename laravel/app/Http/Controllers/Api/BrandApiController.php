<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BrandApiController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100']]);
        $name = preg_replace('/\\s+/', ' ', trim($data['name']));
        if (mb_strlen($name) < 2) return response()->json(['message' => 'Podaj nazwę marki.'], 422);
        if (DB::table('brands')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            return response()->json(['message' => 'Marka już istnieje.'], 409);
        }
        $id = DB::table('brands')->insertGetId(['name' => $name]);
        return response()->json(['data' => ['id' => $id, 'name' => $name]], 201);
    }

    public function index(): JsonResponse
    {
        $brands = Brand::query()
            ->withCount('products')
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand) => [
                'id' => $brand->id,
                'name' => $brand->name,
                'products_count' => $brand->products_count,
            ]);

        return response()->json([
            'data' => $brands,
        ]);
    }
}

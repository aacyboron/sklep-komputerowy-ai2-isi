<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductAttributesApiController extends Controller
{
    public function assignToCategory(Request $request, Category $category): JsonResponse
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate([
            'attributes' => ['present', 'array', 'max:100'],
            'attributes.*.attribute_id' => ['required', 'integer', 'distinct'],
            'attributes.*.is_required' => ['sometimes', 'boolean'],
        ]);
        $table = (new Attribute())->getTable();
        $ids = collect($data['attributes'])->pluck('attribute_id')->map(fn ($id) => (int) $id);
        if (DB::table($table)->whereIn('id', $ids)->count() !== $ids->count()) {
            throw ValidationException::withMessages(['attributes' => 'Nie znaleziono jednego z atrybutów.']);
        }
        DB::transaction(function () use ($data, $category) {
            DB::table('category_attributes')->where('category_id', $category->id)->delete();
            foreach ($data['attributes'] as $attribute) {
                DB::table('category_attributes')->insert(['category_id' => $category->id,
                    'attribute_id' => $attribute['attribute_id'], 'is_required' => $attribute['is_required'] ?? false]);
            }
        });
        return response()->json(['data' => DB::table('category_attributes')->where('category_id', $category->id)
            ->orderBy('attribute_id')->get(['attribute_id', 'is_required'])]);
    }

    public function index(Product $product): JsonResponse
    {
        $table = (new Attribute())->getTable();
        $column = Product::attributeCategoryPivotColumn();
        $items = DB::table('product_attributes as pa')
            ->join($table . ' as a', 'a.id', '=', 'pa.' . $column)
            ->join('attribute_values as v', 'v.id', '=', 'pa.attribute_value_id')
            ->where('pa.product_id', $product->id)->orderBy('a.id')
            ->get(['a.id as attribute_id', 'a.name', 'v.value']);
        return response()->json(['data' => $items]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate([
            'attributes' => ['present', 'array', 'max:100'],
            'attributes.*.attribute_id' => ['required', 'integer', 'distinct'],
            'attributes.*.value' => ['required', 'string', 'max:100'],
        ]);
        $allowed = DB::table('category_attributes')->where('category_id', $product->category_id)->pluck('attribute_id')->map(fn ($id) => (int) $id)->all();
        foreach ($data['attributes'] as $attribute) {
            if (!in_array((int) $attribute['attribute_id'], $allowed, true) || trim($attribute['value']) === '') {
                throw ValidationException::withMessages(['attributes' => 'Nieprawidłowy atrybut lub wartość dla kategorii produktu.']);
            }
        }
        $pivotColumn = Product::attributeCategoryPivotColumn();
        $valueColumn = Attribute::valuesForeignKey();
        DB::transaction(function () use ($product, $data, $pivotColumn, $valueColumn) {
            DB::table('product_attributes')->where('product_id', $product->id)->delete();
            foreach ($data['attributes'] as $attribute) {
                $attributeId = (int) $attribute['attribute_id'];
                $value = trim($attribute['value']);
                $valueId = DB::table('attribute_values')->where($valueColumn, $attributeId)->where('value', $value)->value('id');
                if (!$valueId) $valueId = DB::table('attribute_values')->insertGetId([$valueColumn => $attributeId, 'value' => $value]);
                DB::table('product_attributes')->insert(['product_id' => $product->id, $pivotColumn => $attributeId, 'attribute_value_id' => $valueId]);
            }
        });
        return $this->index($product);
    }
}

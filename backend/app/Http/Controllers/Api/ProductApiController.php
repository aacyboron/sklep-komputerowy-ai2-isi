<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'min_rating' => ['nullable', 'integer', 'between:1,5'],
            'availability' => ['nullable', 'in:in_stock,low_stock,out_of_stock'],
            'promotion' => ['nullable', 'boolean'],
            'attribute_values' => ['nullable', 'array', 'max:100'],
            'attribute_values.*' => ['integer', 'min:1'],
            'sort' => ['nullable', 'in:newest,price_asc,price_desc,name_asc,rating_desc,stock_desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Product::query()
            ->with(['brand:id,name', 'category:id,name'])
            ->withAvg('reviews', 'rating');

        if (!empty($validated['search'])) {
            $search = mb_strtolower($validated['search']);
            $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
        }

        if (!empty($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        if (!empty($validated['brand_id'])) {
            $query->where('brand_id', $validated['brand_id']);
        }

        $effectivePrice = '(CASE WHEN promo_price IS NOT NULL AND promo_price < base_price THEN promo_price ELSE base_price END)';
        if (array_key_exists('min_price', $validated)) {
            $query->whereRaw($effectivePrice . ' >= ?', [$validated['min_price']]);
        }

        if (array_key_exists('max_price', $validated)) {
            $query->whereRaw($effectivePrice . ' <= ?', [$validated['max_price']]);
        }

        if (!empty($validated['min_rating'])) {
            $query->whereRaw('(SELECT AVG(rating) FROM reviews WHERE reviews.product_id = products.id AND moderation_status = ?) >= ?', ['approved', $validated['min_rating']]);
        }
        if (!empty($validated['promotion'])) {
            $query->whereNotNull('promo_price')->whereColumn('promo_price', '<', 'base_price');
        }
        match ($validated['availability'] ?? null) {
            'in_stock' => $query->where('stock_quantity', '>', 0),
            'low_stock' => $query->whereBetween('stock_quantity', [1, 5]),
            'out_of_stock' => $query->where('stock_quantity', 0),
            default => null,
        };
        foreach ($validated['attribute_values'] ?? [] as $valueId) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('product_attributes')->whereColumn('product_attributes.product_id', 'products.id')->where('product_attributes.attribute_value_id', $valueId));
        }

        match ($validated['sort'] ?? 'newest') {
            'price_asc' => $query->orderByRaw($effectivePrice . ' ASC, id ASC'),
            'price_desc' => $query->orderByRaw($effectivePrice . ' DESC, id ASC'),
            'name_asc' => $query->orderBy('name'),
            'rating_desc' => $query->orderByRaw('reviews_avg_rating DESC NULLS LAST')->orderByDesc('id'),
            'stock_desc' => $query->orderByDesc('stock_quantity'),
            default => $query->orderByDesc('id'),
        };

        $products = $query->paginate($validated['per_page'] ?? 12)->withQueryString();

        return response()->json($products->through(fn (Product $product) => $this->formatProduct($product)));
    }

    public function show(Product $product): JsonResponse
    {
        $product->load([
            'brand:id,name',
            'category:id,name',
            'attributeValues.attribute',
        ])->loadAvg('reviews', 'rating');

        return response()->json([
            'data' => $this->formatProduct($product, true),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        if (!(bool) $request->user()->is_Admin) return response()->json(['message' => 'Brak uprawnień administratora.'], 403);

        $data = $request->validate($this->writeRules());
        if (isset($data['promo_price']) && $data['promo_price'] >= $data['base_price']) return response()->json(['message' => 'Cena promocyjna musi być niższa od ceny podstawowej.'], 422);
        $product = Product::create($data);
        $product->load(['brand:id,name', 'category:id,name'])->loadAvg('reviews', 'rating');
        return response()->json(['data' => $this->formatProduct($product)], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        if (!(bool) $request->user()->is_Admin) return response()->json(['message' => 'Brak uprawnień administratora.'], 403);

        $data = $request->validate($this->writeRules(true));
        if (!$data) return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        $basePrice = $data['base_price'] ?? $product->base_price;
        $promoPrice = array_key_exists('promo_price', $data) ? $data['promo_price'] : $product->promo_price;
        if ($promoPrice !== null && $promoPrice >= $basePrice) return response()->json(['message' => 'Cena promocyjna musi być niższa od ceny podstawowej.'], 422);
        $product->update($data);
        $product->load(['brand:id,name', 'category:id,name'])->loadAvg('reviews', 'rating');
        return response()->json(['data' => $this->formatProduct($product)]);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        if (!(bool) $request->user()->is_Admin) return response()->json(['message' => 'Brak uprawnień administratora.'], 403);

        \Illuminate\Support\Facades\DB::transaction(function () use ($product) {
            $product->update(['isarchival' => true, 'archivaldate' => now()]);
            \Illuminate\Support\Facades\DB::table('cart_items')->where('product_id', $product->id)->delete();
            \Illuminate\Support\Facades\DB::table('wishlist_items')->where('product_id', $product->id)->delete();
        });
        return response()->json(null, 204);
    }

    public function uploadImage(Request $request, Product $product): JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        if (!(bool) $request->user()->is_Admin) return response()->json(['message' => 'Brak uprawnień administratora.'], 403);
        $data = $request->validate(['image' => ['required', 'string', 'max:5600000']]);
        if (!preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)$/', $data['image'], $match)) {
            return response()->json(['message' => 'Podaj obraz JPEG, PNG lub WebP.'], 422);
        }
        $bytes = base64_decode($match[2], true);
        $image = $bytes !== false && strlen($bytes) <= 4194304 ? @getimagesizefromstring($bytes) : false;
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$image || !isset($extensions[$image['mime']]) || $image['mime'] !== 'image/' . $match[1]) {
            return response()->json(['message' => 'Nieprawidłowy obraz lub rozmiar przekracza 4 MB.'], 422);
        }
        $directory = public_path('images/products/api');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $filename = \Illuminate\Support\Str::uuid()->toString() . '.' . $extensions[$image['mime']];
        file_put_contents($directory . DIRECTORY_SEPARATOR . $filename, $bytes);
        $product->update(['image_url' => 'products/api/' . $filename]);
        return response()->json(['data' => ['product_id' => $product->id, 'image_url' => $product->image_url]]);
    }
    private function writeRules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        return [
            'name' => [$required, 'required', 'string', 'min:3', 'max:255'],
            'category_id' => [$required, 'required', 'integer', 'exists:categories,id'],
            'brand_id' => [$required, 'required', 'integer', 'exists:brands,id'],
            'base_price' => [$required, 'required', 'numeric', 'min:0', 'max:99999999'],
            'promo_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0', 'max:999999999'],
            'power_draw_w' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }
    private function formatProduct(Product $product, bool $withAttributes = false): array
    {
        $promoPrice = $product->promo_price !== null && $product->promo_price < $product->base_price
            ? (float) $product->promo_price
            : null;

        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'base_price' => (float) $product->base_price,
            'promo_price' => $promoPrice,
            'price' => $promoPrice ?? (float) $product->base_price,
            'stock_quantity' => (int) $product->stock_quantity,
            'power_draw_w' => $product->power_draw_w !== null ? (int) $product->power_draw_w : null,
            'image_url' => $product->image_url,
            'rating_avg' => $product->reviews_avg_rating !== null ? round((float) $product->reviews_avg_rating, 2) : null,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
            ] : null,
            'category' => $product->category ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
            ] : null,
        ];

        if ($withAttributes) {
            $data['attributes'] = $product->attributeValues
                ->map(fn ($value) => [
                    'id' => $value->id,
                    'name' => $value->attribute?->display_name ?? $value->attribute?->name,
                    'value' => $value->value,
                ])
                ->values();
        }

        return $data;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressApiController extends Controller
{
    private function owned(Request $request)
    {
        return DB::table('addresses')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->owned($request)->orderByDesc('is_default')->orderBy('id')
            ->get(['id', 'street', 'postal_code', 'city', 'is_default'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'street' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'regex:/^\\d{2}-\\d{3}$/'],
            'city' => ['required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $id = DB::transaction(function () use ($request, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $default = !empty($data['is_default']) || !$this->owned($request)->where('is_default', true)->exists();
            if ($default) $this->owned($request)->update(['is_default' => false]);
            return DB::table('addresses')->insertGetId(['user_id' => $request->user()->id,
                'street' => trim($data['street']), 'postal_code' => $data['postal_code'],
                'city' => trim($data['city']), 'is_default' => $default]);
        });
        return response()->json(['data' => $this->owned($request)->where('id', $id)->first(['id', 'street', 'postal_code', 'city', 'is_default'])], 201);
    }

    public function update(Request $request, int $address): JsonResponse
    {
        $data = $request->validate([
            'street' => ['sometimes', 'required', 'string', 'max:255'],
            'postal_code' => ['sometimes', 'required', 'string', 'regex:/^\\d{2}-\\d{3}$/'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        if (!$data) return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        if (!$this->owned($request)->where('id', $address)->exists()) return response()->json(['message' => 'Nie znaleziono adresu.'], 404);
        DB::transaction(function () use ($request, $address, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            if (!empty($data['is_default'])) $this->owned($request)->update(['is_default' => false]);
            $this->owned($request)->where('id', $address)->update($data);
        });
        return response()->json(['data' => $this->owned($request)->where('id', $address)->first(['id', 'street', 'postal_code', 'city', 'is_default'])]);
    }

    public function destroy(Request $request, int $address): JsonResponse
    {
        $deleted = $this->owned($request)->where('id', $address)->delete();
        return $deleted ? response()->json(null, 204) : response()->json(['message' => 'Nie znaleziono adresu.'], 404);
    }
}

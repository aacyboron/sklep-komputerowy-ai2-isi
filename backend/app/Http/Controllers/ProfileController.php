<?php

namespace App\Http\Controllers;

use App\Services\OrderStatusUpdater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Illuminate\Pagination\LengthAwarePaginator;

class ProfileController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $this->refreshTimedOrderStatuses($user->id);
        app(OrderStatusUpdater::class)->update();

        $address = $this->loadAddress($user->id);
        $shipmentHistory = $this->loadShipments($user->id);

        $shipments = $shipmentHistory
            ->reject(fn (array $shipment) => $shipment['is_delivered'])
            ->values();


        $orders = \App\Models\Order::where('user_id', $user->id)
            ->with('shippingMethod')
            ->latest()
            ->get();

        return view('profil', [
            'userData' => [
                'first_name' => $user->first_name ?? '',
                'last_name' => $user->last_name ?? '',
                'email' => $user->email ?? '',
                'phone' => $user->phone ?? '',
                'address_street' => $address->street ?? '',
                'address_postal_code' => $address->postal_code ?? '',
                'address_city' => $address->city ?? '',
            ],
            'shipments' => $shipments,
            'shipmentHistory' => $shipmentHistory,
            'orders' => $orders,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $passwordChanged = $request->filled('password');
        $emailChanged = $request->input('email') !== $user->email;
        $requiresCurrentPassword = $passwordChanged || $emailChanged;

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\s()-]{7,20}$/'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_postal_code' => ['nullable', 'string', 'regex:/^\d{2}-\d{3}$/'],
            'address_city' => ['nullable', 'string', 'max:100'],
            'current_password' => [
                Rule::requiredIf($requiresCurrentPassword),
                'nullable',
                'string',
                'current_password:web',
            ],
            'password' => [
                'nullable',
                'string',
                'max:255',
                'confirmed',
                Password::min(8)->mixedCase()->numbers(),
            ],
        ], [
            'first_name.required' => 'Imię jest wymagane.',
            'last_name.required' => 'Nazwisko jest wymagane.',
            'email.required' => 'Adres e-mail jest wymagany.',
            'email.email' => 'Podaj poprawny adres e-mail.',
            'email.unique' => 'Ten adres e-mail jest już zajęty.',
            'phone.regex' => 'Podaj poprawny numer telefonu.',
            'address_postal_code.regex' => 'Kod pocztowy musi mieć format 00-000.',
            'current_password.required' => 'Podaj aktualne hasło, aby zmienić hasło lub adres e-mail.',
            'current_password.current_password' => 'Aktualne hasło jest nieprawidłowe.',
            'password.min' => 'Hasło musi mieć co najmniej 8 znaków.',
            'password.max' => 'Hasło może mieć maksymalnie 255 znaków.',
            'password.mixed' => 'Hasło musi zawierać małą i wielką literę.',
            'password.numbers' => 'Hasło musi zawierać co najmniej jedną cyfrę.',
            'password.confirmed' => 'Hasło i powtórzone hasło muszą być takie same.',
        ]);

        $passwordHash = $passwordChanged
            ? Hash::make($validated['password'])
            : $user->password_hash;

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?: null,
                'password_hash' => $passwordHash,
            ]);

        $this->upsertAddress($user->id, [
            'street' => $validated['address_street'] ?: null,
            'postal_code' => $validated['address_postal_code'] ?: null,
            'city' => $validated['address_city'] ?: null,
        ]);

        if ($passwordChanged) {
            $user->password_hash = $passwordHash;
            $request->session()->regenerate();
        }

        return redirect()
            ->route('profil')
            ->with('success', 'Dane użytkownika zostały zaktualizowane.');
    }

    private function loadAddress(int $userId): ?object
    {
        return DB::table('addresses')
            ->where('user_id', $userId)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }

    private function upsertAddress(int $userId, array $addressData): void
    {
        $hasAnyAddressValue = collect($addressData)
            ->contains(fn ($value) => filled($value));

        $existingAddress = $this->loadAddress($userId);

        if (!$hasAnyAddressValue && !$existingAddress) {
            return;
        }

        if ($existingAddress) {
            DB::table('addresses')
                ->where('id', $existingAddress->id)
                ->update([
                    'street' => $addressData['street'],
                    'postal_code' => $addressData['postal_code'],
                    'city' => $addressData['city'],
                ]);

            return;
        }

        DB::table('addresses')->insert([
            'user_id' => $userId,
            'street' => $addressData['street'],
            'postal_code' => $addressData['postal_code'],
            'city' => $addressData['city'],
            'is_default' => true,
        ]);
    }

    private function loadShipments(int $userId): Collection
    {
        $orders = DB::table('orders as o')
            ->leftJoin('shipping_methods as sm', 'sm.id', '=', 'o.shipping_method_id')
            ->where('o.user_id', $userId)
            ->orderByDesc('o.created_at')
            ->get([
                'o.id',
                'o.tracking_status',
                'o.shipping_cost',
                'o.created_at',
                'o.shipping_street',
                'o.shipping_city',
                'o.shipping_postal_code',
                'o.shipping_first_name',
                'o.shipping_last_name',
                'o.shipping_phone',
                'o.payment_method',
                'o.pickup_point_info',
                'sm.name as shipping_method_name',
            ]);

        if ($orders->isEmpty()) {
            return collect();
        }

        $orderIds = $orders->pluck('id');

        $displayIdsByOrder = $orders
            ->sortBy([
                ['created_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values()
            ->mapWithKeys(fn ($order, int $index) => [
                (int) $order->id => $index + 1
            ]);

        $itemsByOrder = DB::table('order_items as oi')
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->whereIn('oi.order_id', $orderIds)
            ->orderBy('oi.id')
            ->get([
                'oi.order_id',
                'oi.product_id',
                'oi.quantity',
                'oi.unit_price',
                'p.name',
                'p.image_url',
            ])
            ->groupBy('order_id');

        return $orders->map(function ($order) use (
            $itemsByOrder,
            $displayIdsByOrder
        ) {

            $items = $itemsByOrder->get($order->id, collect());

            $firstItem = $items->first();

            $itemsTotal = $items->sum(
                fn ($item) => (float) $item->unit_price * (int) $item->quantity
            );

            $total = $itemsTotal + (float) ($order->shipping_cost ?? 0);

            $status = trim((string) ($order->tracking_status ?? ''));


            return [
                'id' => (int) $order->id,
                'display_id' => (int) ($displayIdsByOrder[(int) $order->id] ?? $order->id),
                'status' => $status !== '' ? $status : 'W realizacji',
                'is_delivered' => $this->isDeliveredStatus($status),
                'shipping_method' => $order->shipping_method_name ?: 'Brak danych',
                'created_at' => $order->created_at
                    ? \Carbon\Carbon::parse($order->created_at)->format('d.m.Y')
                    : null,
                'total' => number_format($total, 2, '.', ' '),
                'items_count' => $items->sum('quantity'),
                'image_path' => $this->resolveImagePath($firstItem->image_url ?? null),
                'first_product_name' => $firstItem->name ?? 'Zamówienie',
                'address' => trim(implode(', ', array_filter([
                    $order->shipping_street,
                    trim(implode(' ', array_filter([
                        $order->shipping_postal_code,
                        $order->shipping_city
                    ]))),
                ]))),
                'recipient' => trim(implode(' ', array_filter([
                    $order->shipping_first_name,
                    $order->shipping_last_name
                ]))),
                'phone' => $order->shipping_phone,
                'payment_method' => match ($order->payment_method) {
                    'blik' => 'BLIK',
                    'card' => 'Karta płatnicza',
                    'cod' => 'Gotówka przy odbiorze',
                    default => $order->payment_method ?: 'Brak danych',
                },
                'pickup_point' => $order->pickup_point_info,

            ];
        });
    }

    private function isDeliveredStatus(?string $status): bool
    {
        $normalized = mb_strtolower(trim((string) $status));

        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, [
            'delivered',
            'completed',
            'cancelled',
            'canceled',
            'dostarczone',
            'zrealizowane',
            'anulowane',
            'zakonczone',
            'zakończone',
            'odebrane',
        ], true);
    }

    private function refreshTimedOrderStatuses(?int $userId = null): void
    {
        if (!Schema::hasTable('orders')) {
            return;
        }

        $orders = DB::table('orders')
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->whereNotNull('created_at')
            ->get([
                'id',
                'created_at',
                'tracking_status'
            ]);

        foreach ($orders as $order) {

            $currentStatus = mb_strtolower(trim((string) $order->tracking_status));

            if (in_array($currentStatus, [
                'cancelled',
                'canceled',
                'anulowane'
            ], true)) {
                continue;
            }

            $ageInMinutes = \Carbon\Carbon::parse($order->created_at)
                ->diffInMinutes(now());

            $nextStatus = match (true) {
                $ageInMinutes >= 5 => 'Dostarczone',
                $ageInMinutes >= 1 => 'W trakcie',
                default => 'Nowe',
            };

            if ($order->tracking_status !== $nextStatus) {
                DB::table('orders')
                    ->where('id', $order->id)
                    ->update([
                        'tracking_status' => $nextStatus
                    ]);
            }
        }
    }

    private function resolveImagePath(?string $imageUrl): ?string
    {
        if (!filled($imageUrl)) {
            return null;
        }

        return asset('images/' . ltrim((string) $imageUrl, '/'));
    }
}

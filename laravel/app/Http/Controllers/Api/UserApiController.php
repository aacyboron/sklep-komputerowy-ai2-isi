<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserApiController extends Controller
{
    private function authorizeAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user()) return response()->json(['message' => 'Zaloguj się.'], 401);
        if (!(bool) $request->user()->is_Admin) return response()->json(['message' => 'Brak uprawnień administratora.'], 403);
        return null;
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => $user->phone,
            'is_admin' => (bool) $user->is_Admin,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        if ($error = $this->authorizeAdmin($request)) return $error;
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'is_admin' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:id_desc,name,email'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $users = User::query()->when(!empty($data['search']), function ($query) use ($data) {
            $term = '%' . mb_strtolower($data['search']) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(email) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$term]);
            });
        });
        if (isset($data['is_admin'])) $users->where('is_Admin', $data['is_admin']);
        match ($data['sort'] ?? 'id_desc') {
            'name' => $users->orderBy('first_name')->orderBy('last_name')->orderBy('id'),
            'email' => $users->orderBy('email')->orderBy('id'),
            default => $users->orderByDesc('id'),
        };
        $users = $users->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($users->through(fn (User $user) => $this->formatUser($user)));
    }

    public function show(Request $request, User $user): JsonResponse
    {
        if ($error = $this->authorizeAdmin($request)) return $error;
        return response()->json(['data' => $this->formatUser($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($error = $this->authorizeAdmin($request)) return $error;
        $request->merge(['email' => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : $request->input('email')]);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'first_name' => ['required', 'string', 'min:2', 'max:100'],
            'last_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'password' => ['required', 'string', 'max:255', Password::min(8)->mixedCase()->numbers()],
        ]);
        $user = User::create([
            'email' => $data['email'], 'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
            'phone' => $data['phone'] ?? null, 'password_hash' => Hash::make($data['password']), 'is_Admin' => false,
        ]);
        return response()->json(['data' => $this->formatUser($user)], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        if ($error = $this->authorizeAdmin($request)) return $error;
        if ($request->has('email') && is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'email' => ['sometimes', 'required', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'first_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'is_admin' => ['sometimes', 'boolean'],
        ]);
        if (!$data) return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        if (array_key_exists('is_admin', $data)) {
            if ((int) $request->user()->id === (int) $user->id && !$data['is_admin']) {
                return response()->json(['message' => 'Nie możesz odebrać uprawnień własnemu kontu.'], 403);
            }
            $data['is_Admin'] = (bool) $data['is_admin'];
            unset($data['is_admin']);
        }
        $user->update($data);
        return response()->json(['data' => $this->formatUser($user)]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($error = $this->authorizeAdmin($request)) return $error;
        if ($user->is_Admin || (int) $user->id === (int) $request->user()->id) {
            return response()->json(['message' => 'Nie można usunąć konta administratora.'], 403);
        }
        if (DB::table('orders')->where('user_id', $user->id)->exists() || DB::table('reviews')->where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'Nie można usunąć użytkownika z zamówieniami lub opiniami.'], 409);
        }
        $user->delete();
        return response()->json(null, 204);
    }
}

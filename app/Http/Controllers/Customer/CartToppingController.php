<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Topping;
use App\Models\ToppingSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartToppingController extends Controller
{
    /**
     * List the active toppings that can be added to a menu.
     *
     * The response is shaped for the customer cart modal: each topping has
     * `name` and every size exposes `id`, `size`, `quantity`, `unit` and the
     * authoritative `price` from the database.
     */
    public function available(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'menu_id' => ['required', 'integer', 'exists:menus,id_menu'],
        ]);

        $toppings = Topping::query()
            ->where('is_available', true)
            ->whereHas('menus', function ($query) use ($validated) {
                $query->where('menus.id_menu', $validated['menu_id']);
            })
            ->whereHas('sizes')
            ->with(['sizes' => function ($query) {
                $query->orderByRaw("CASE size WHEN 'small' THEN 1 WHEN 'medium' THEN 2 WHEN 'large' THEN 3 ELSE 4 END");
            }])
            ->orderBy('name')
            ->get();

        return response()->json($toppings->map(function (Topping $topping) {
            return [
                'id' => $topping->id,
                'name' => $topping->name,
                'is_available' => (bool) $topping->is_available,
                'sizes' => $topping->sizes->map(function (ToppingSize $size) {
                    return [
                        'id' => $size->id,
                        'size' => $size->size,
                        'quantity' => (float) $size->quantity,
                        'unit' => $size->unit,
                        'price' => (float) $size->price,
                    ];
                })->values(),
            ];
        })->values());
    }

    /**
     * Save (or clear) the toppings selected for one cart item.
     *
     * The client only sends topping size ids. Every id is re-validated against
     * the database: the size must exist, its topping must be active and the
     * topping must be linked to the menu of the cart item. Prices are always
     * read from the database, never from the request.
     */
    public function update(Request $request, string $cartItem): JsonResponse
    {
        $validated = $request->validate([
            'size_ids' => ['nullable', 'array'],
            'size_ids.*' => ['integer', 'distinct', 'exists:topping_sizes,id'],
        ]);

        $cart = session()->get('cart', []);

        if (! isset($cart[$cartItem])) {
            return response()->json([
                'message' => 'Cart item tidak ditemukan.',
            ], 404);
        }

        if (Auth::check()) {
            $user = Auth::user();
            $userId = $user->id_user ?? $user->id;

            if (! empty($cart[$cartItem]['db_id'])) {
                $owned = CartItem::where('id', $cart[$cartItem]['db_id'])
                    ->where('user_id', $userId)
                    ->exists();

                if (! $owned) {
                    return response()->json([
                        'message' => 'Keranjang tidak ditemukan.',
                    ], 404);
                }
            }
        }

        $menuId = $cart[$cartItem]['menu_id'] ?? $cart[$cartItem]['id_menu'] ?? null;

        if (! $menuId) {
            return response()->json([
                'message' => 'Menu ID tidak ditemukan pada cart.',
            ], 422);
        }

        $sizeIds = array_map(fn ($id) => (int) $id, $request->input('size_ids', []));

        $sizes = ToppingSize::with('topping')
            ->whereIn('id', $sizeIds)
            ->get();

        foreach ($sizes as $size) {
            $topping = $size->topping;

            if (! $topping || ! $topping->is_available) {
                return response()->json([
                    'message' => 'Topping tidak tersedia.',
                ], 422);
            }

            $linked = $topping->menus()
                ->where('menus.id_menu', $menuId)
                ->exists();

            if (! $linked) {
                return response()->json([
                    'message' => 'Topping tidak tersedia untuk menu ini.',
                ], 422);
            }
        }

        $cart[$cartItem]['toppings'] = $sizes->map(function (ToppingSize $size) {
            return [
                'id_topping' => (int) $size->topping_id,
                'id_topping_size' => (int) $size->id,
                'name' => $size->topping?->name ?? 'Topping',
                'size' => $size->size,
                'size_quantity' => (float) $size->quantity,
                'unit' => $size->unit,
                'price' => (float) $size->price,
                'addons' => 1,
            ];
        })->values()->toArray();

        session()->put('cart', $cart);

        return response()->json([
            'success' => true,
            'toppings' => $cart[$cartItem]['toppings'],
            'message' => 'Topping berhasil diperbarui.',
        ]);
    }
}

<?php

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Role;
use App\Models\Topping;
use App\Models\ToppingSize;
use App\Models\User;
use App\Services\CartSessionService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (! function_exists('berco_test_user')) {
    function berco_test_user(string $roleName = 'Customer'): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::create([
            'name' => 'Test '.$roleName.' '.Str::lower(Str::random(8)),
            'username' => 'user_'.Str::lower(Str::random(10)),
            'email' => 'test_'.Str::random(12).'@example.com',
            'password' => bcrypt('password123'),
            'id_role' => $role->id_role,
        ]);
    }
}

if (! function_exists('berco_test_menu')) {
    function berco_test_menu(string $name = 'Americano', float $price = 20000, int $stock = 50): Menu
    {
        $category = Category::firstOrCreate(
            ['slug' => 'berco-test-category'],
            ['nama_kategori' => 'Berco Test Category', 'icon' => 'fas fa-coffee']
        );

        return Menu::create([
            'nama_menu' => $name,
            'id_kategori' => $category->id,
            'harga' => $price,
            'hpp' => (int) round($price * 0.4),
            'stok' => $stock,
            'status_tersedia' => 1,
            'has_temperature_option' => false,
        ]);
    }
}

if (! function_exists('berco_test_topping')) {
    /**
     * Create a topping with small/medium/large sizes and link it to $menu.
     */
    function berco_test_topping(Menu $menu, string $name = 'Jelly', bool $active = true, array $prices = [3000, 4000, 5000]): Topping
    {
        $topping = Topping::create([
            'name' => $name,
            'is_available' => $active,
        ]);

        $sizes = [
            'small' => $prices[0],
            'medium' => $prices[1],
            'large' => $prices[2],
        ];

        foreach ($sizes as $size => $price) {
            $topping->sizes()->create([
                'size' => $size,
                'quantity' => 10,
                'unit' => 'g',
                'price' => $price,
            ]);
        }

        $topping->menus()->sync([$menu->id_menu]);

        return $topping;
    }
}

if (! function_exists('berco_add_to_cart')) {
    function berco_add_to_cart(User $user, Menu $menu, int $quantity = 1, ?string $temperature = null): array
    {
        $response = test()->actingAs($user)->postJson(route('cart.add'), [
            'product_id' => $menu->id_menu,
            'quantity' => $quantity,
            'temperature' => $temperature,
        ]);

        $response->assertOk();

        return $response->json();
    }
}

it('admin create page renders with the correct field names', function () {
    $admin = berco_test_user('Admin');
    berco_test_menu('Americano', 20000);

    $this->actingAs($admin)
        ->get(route('admin.toppings.create'))
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="sizes[small][price]"', false)
        ->assertSee('name="sizes[medium][price]"', false)
        ->assertSee('name="sizes[large][price]"', false)
        ->assertSee('name="menu_ids[]"', false)
        ->assertDontSee('nama_topping', false)
        ->assertDontSee('status_tersedia', false)
        ->assertDontSee('layouts.admin', false);
});

it('admin creates a topping with three independent prices', function () {
    $admin = berco_test_user('Admin');
    $menu = berco_test_menu('Americano', 20000);

    $response = $this->actingAs($admin)->post(route('admin.toppings.store'), [
        'name' => 'Jelly',
        'is_available' => 1,
        'menu_ids' => [$menu->id_menu],
        'sizes' => [
            'small' => ['quantity' => 10, 'unit' => 'g', 'price' => 3000],
            'medium' => ['quantity' => 10, 'unit' => 'g', 'price' => 4000],
            'large' => ['quantity' => 10, 'unit' => 'g', 'price' => 5000],
        ],
    ]);

    $response->assertRedirect(route('admin.toppings.index'));
    $response->assertSessionHas('success');

    $topping = Topping::where('name', 'Jelly')->firstOrFail();

    expect($topping->menus()->count())->toBe(1);

    $rows = DB::table('topping_sizes')
        ->where('topping_id', $topping->id)
        ->get();

    expect($rows)->toHaveCount(3);

    $prices = $rows->pluck('price', 'size');

    expect((float) $prices['small'])->toBe(3000.0);
    expect((float) $prices['medium'])->toBe(4000.0);
    expect((float) $prices['large'])->toBe(5000.0);

    $small = $rows->firstWhere('size', 'small');

    expect((float) $small->quantity)->toBe(10.0);
    expect($small->unit)->toBe('g');
});

it('admin edit page loads and shows the stored prices', function () {
    $admin = berco_test_user('Admin');
    $menu = berco_test_menu();
    $topping = berco_test_topping($menu, 'Jelly', true, [3000, 4000, 5000]);

    $this->actingAs($admin)
        ->get(route('admin.toppings.edit', $topping))
        ->assertOk()
        ->assertSee('3000', false)
        ->assertSee('4000', false)
        ->assertSee('5000', false)
        ->assertSee('name="name"', false)
        ->assertSee('name="sizes[small][price]"', false);
});

it('admin update changes one price without touching the others', function () {
    $admin = berco_test_user('Admin');
    $menu = berco_test_menu();
    $topping = berco_test_topping($menu, 'Jelly', true, [3000, 4000, 5000]);

    $response = $this->actingAs($admin)->put(route('admin.toppings.update', $topping), [
        'name' => 'Jelly Premium',
        'is_available' => 1,
        'menu_ids' => [$menu->id_menu],
        'sizes' => [
            'small' => ['quantity' => 10, 'unit' => 'g', 'price' => 3000],
            'medium' => ['quantity' => 10, 'unit' => 'g', 'price' => 4500],
            'large' => ['quantity' => 10, 'unit' => 'g', 'price' => 5000],
        ],
    ]);

    $response->assertRedirect(route('admin.toppings.index'));
    $response->assertSessionHas('success');

    $topping->refresh();

    expect($topping->name)->toBe('Jelly Premium');
    expect((float) $topping->sizes->firstWhere('size', 'small')->price)->toBe(3000.0);
    expect((float) $topping->sizes->firstWhere('size', 'medium')->price)->toBe(4500.0);
    expect((float) $topping->sizes->firstWhere('size', 'large')->price)->toBe(5000.0);
    expect($topping->sizes)->toHaveCount(3);
});

it('admin validation rejects an empty name and negative prices', function () {
    $admin = berco_test_user('Admin');
    $menu = berco_test_menu();

    $response = $this->actingAs($admin)->post(route('admin.toppings.store'), [
        'name' => '',
        'is_available' => 1,
        'menu_ids' => [$menu->id_menu],
        'sizes' => [
            'small' => ['quantity' => 10, 'unit' => 'g', 'price' => -1],
            'medium' => ['quantity' => 10, 'unit' => 'g', 'price' => 4000],
            'large' => ['quantity' => 10, 'unit' => 'g', 'price' => 5000],
        ],
    ]);

    $response->assertRedirect();
    $response->assertSessionHasErrors(['name', 'sizes.small.price']);

    expect(Topping::count())->toBe(0);
});

it('admin can deactivate a topping and it disappears from the customer list', function () {
    $admin = berco_test_user('Admin');
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu();
    $topping = berco_test_topping($menu, 'Jelly');

    $this->actingAs($admin)->patch(route('admin.toppings.availability', $topping))
        ->assertRedirect();

    expect($topping->fresh()->is_available)->toBeFalse();

    $this->actingAs($customer)
        ->getJson(route('cart.toppings.available', ['menu_id' => $menu->id_menu]))
        ->assertOk()
        ->assertJsonCount(0);
});

it('customer endpoint lists only active toppings linked to the chosen menu', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $otherMenu = berco_test_menu('Other Menu', 15000);

    berco_test_topping($menu, 'Jelly', true, [3000, 4000, 5000]);
    berco_test_topping($menu, 'Hidden', false, [1000, 1000, 1000]);
    berco_test_topping($otherMenu, 'Other Topping', true, [2000, 2000, 2000]);

    $response = $this->actingAs($customer)->getJson(route('cart.toppings.available', [
        'menu_id' => $menu->id_menu,
    ]));

    $response->assertOk();

    $payload = $response->json();

    expect($payload)->toHaveCount(1);
    expect($payload[0]['name'])->toBe('Jelly');
    expect($payload[0]['sizes'])->toHaveCount(3);

    $prices = array_map(fn ($size) => (float) $size['price'], $payload[0]['sizes']);

    expect($prices)->toBe([3000.0, 4000.0, 5000.0]);
    expect(array_column($payload[0]['sizes'], 'size'))->toBe(['small', 'medium', 'large']);
});

it('customer endpoint returns an empty list for a menu without toppings', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Plain Menu', 12000);

    $this->actingAs($customer)
        ->getJson(route('cart.toppings.available', ['menu_id' => $menu->id_menu]))
        ->assertOk()
        ->assertJsonCount(0);
});

it('customer saves a topping and the cart subtotal includes its price', function () {
    // Stabilkan jam agar diskon pagi otomatis (06:00-11:00) tidak membuat
    // grand_total tidak deterministik pada jam jalannya uji.
    Carbon::setTestNow('2026-12-26 14:00:00');

    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba', true, [3000, 4000, 5000]);
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    expect($itemKey)->not->toBeNull();

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'toppings');

    $this->get(route('cart.index'))
        ->assertOk()
        ->assertSee('Boba')
        ->assertSee('Rp 3.000', false);

    $totals = app(CartSessionService::class)->getTotals();

    expect($totals['subtotal'])->toBe(23000.0);
    expect($totals['grand_total'])->toBe(23000.0);
});

it('customer removes a topping and the subtotal returns to the menu price', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [],
    ])->assertOk()->assertJsonCount(0, 'toppings');

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(20000.0);

    $this->get(route('cart.index'))
        ->assertOk()
        ->assertSee('Rp 20.000', false);
});

it('customer price manipulation is ignored and the database price is used', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
        // Forged values a browser could attach to the request.
        'price' => 0,
        'harga' => 0,
        'sizes' => ['small' => ['price' => 0]],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);
});

it('customer rejects inactive, unlinked, or nonexistent topping sizes', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $otherMenu = berco_test_menu('Other Menu', 15000);

    $unlinked = berco_test_topping($otherMenu, 'Other Topping');
    $inactive = berco_test_topping($menu, 'Hidden', false);

    $unlinkedSize = $unlinked->sizes->firstWhere('size', 'small');
    $inactiveSize = $inactive->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$unlinkedSize->id],
    ])->assertStatus(422);

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$inactiveSize->id],
    ])->assertStatus(422);

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [999999],
    ])->assertStatus(422);

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(20000.0);
});

it('customer cannot modify another customer cart item', function () {
    $owner = berco_test_user('Customer');
    $intruder = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($owner, $menu, 1);
    $cartItem = CartItem::where('menu_id', $menu->id_menu)->firstOrFail();

    $this->actingAs($intruder)
        ->withSession([
            'cart' => [
                $added['item_key'] => [
                    'menu_id' => $menu->id_menu,
                    'db_id' => $cartItem->id,
                    'quantity' => 1,
                    'temperature' => null,
                    'toppings' => [],
                ],
            ],
        ])
        ->postJson(route('cart.toppings.update', $added['item_key']), [
            'size_ids' => [$small->id],
        ])
        ->assertStatus(404);
});

it('subtotal recalculates when the menu quantity changes', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->patchJson(route('cart.update', $itemKey), ['action' => 'increase'])
        ->assertOk()
        ->assertJsonPath('item_subtotal', 43000)
        ->assertJsonPath('subtotal', 43000);

    $this->patchJson(route('cart.update', $itemKey), ['action' => 'decrease'])
        ->assertOk()
        ->assertJsonPath('item_subtotal', 23000)
        ->assertJsonPath('subtotal', 23000);
});

it('subtotal sums multiple toppings and drops only the removed one', function () {
    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $boba = berco_test_topping($menu, 'Boba', true, [3000, 4000, 5000]);
    $cheese = berco_test_topping($menu, 'Cheese', true, [2000, 2500, 3000]);

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [
            $boba->sizes->firstWhere('size', 'small')->id,
            $cheese->sizes->firstWhere('size', 'medium')->id,
        ],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(25500.0);

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$boba->sizes->firstWhere('size', 'small')->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);
});

it('checkout and order persistence use the topping-inclusive subtotal', function () {
    Carbon::setTestNow('2026-12-26 14:00:00');

    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->get(route('checkout'))
        ->assertOk()
        ->assertSee('23.000', false)
        ->assertSee('Boba', false);

    $this->postJson(route('order.store'), [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Test Customer',
        'customer_phone' => '081234567890',
    ])
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();

    expect((float) $order->subtotal)->toBe(23000.0);
    expect((float) $order->total_harga)->toBe(23000.0);

    $item = $order->items()->firstOrFail();

    expect((float) $item->subtotal)->toBe(23000.0);
    expect($item->toppings)->toHaveCount(1);
    expect((float) $item->toppings->first()->harga)->toBe(3000.0);
    expect((int) $item->toppings->first()->quantity)->toBe(1);

    $this->get(route('order.receipt', $order))
        ->assertOk()
        ->assertSee('Boba', false)
        ->assertSee('23.000', false);
});

it('ordered topping price is snapshotted and unaffected by later catalogue changes', function () {
    Carbon::setTestNow('2026-12-26 14:00:00');

    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Americano', 20000);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 1);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->postJson(route('order.store'), [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Test Customer',
        'customer_phone' => '081234567890',
    ])->assertOk();

    $order = Order::latest('id_order')->firstOrFail();
    $order->load('items.toppings');

    expect((float) $order->items->first()->subtotal)->toBe(23000.0);
    expect((float) $order->items->first()->toppings->first()->harga)->toBe(3000.0);

    // Catalogue price changes after the sale must not rewrite history.
    $small->update(['price' => 9999]);

    $order->refresh();
    $order->load('items.toppings');

    expect((float) $order->items->first()->subtotal)->toBe(23000.0);
    expect((float) $order->items->first()->toppings->first()->harga)->toBe(3000.0);
});

it('ordering deducts menu stock by quantity and not by topping quantity', function () {
    Carbon::setTestNow('2026-12-26 14:00:00');

    $customer = berco_test_user('Customer');
    $menu = berco_test_menu('Iced Tea', 15000, 5);
    $topping = berco_test_topping($menu, 'Boba');
    $small = $topping->sizes->firstWhere('size', 'small');

    $added = berco_add_to_cart($customer, $menu, 2);
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->postJson(route('order.store'), [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Test Customer',
        'customer_phone' => '081234567890',
    ])->assertOk();

    expect($menu->fresh()->stok)->toBe(3);
});

it('deleting a topping removes its sizes without leaving orphan rows', function () {
    $menu = berco_test_menu();
    $topping = berco_test_topping($menu, 'Jelly');

    $topping->delete();

    expect(ToppingSize::where('topping_id', $topping->id)->count())->toBe(0);
    expect(Topping::find($topping->id))->toBeNull();
});

it('topping sizes are unique per topping and size', function () {
    $menu = berco_test_menu();
    $topping = berco_test_topping($menu, 'Jelly');

    expect(fn () => $topping->sizes()->create([
        'size' => 'small',
        'quantity' => 10,
        'unit' => 'g',
        'price' => 3000,
    ]))->toThrow(QueryException::class);

    expect(ToppingSize::where('topping_id', $topping->id)->count())->toBe(3);
});

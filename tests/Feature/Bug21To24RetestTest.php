<?php

use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Role;
use App\Models\Topping;
use App\Models\User;
use App\Services\CartSessionService;
use Carbon\Carbon;
use Illuminate\Support\Str;

if (! function_exists('bug21_menu')) {
    function bug21_menu(string $name = 'Americano', float $price = 20000, int $stock = 50): Menu
    {
        $category = Category::firstOrCreate(
            ['slug' => 'bug21-test-category'],
            ['nama_kategori' => 'BUG21 Test Category', 'icon' => 'fas fa-coffee']
        );

        return Menu::create([
            'nama_menu' => $name,
            'id_kategori' => $category->id,
            'harga' => $price,
            'hpp' => (int) round($price * 0.4),
            'stok' => $stock,
            'status_tersedia' => 1,
            'has_temperature_option' => true,
        ]);
    }
}

if (! function_exists('bug21_topping')) {
    function bug21_topping(Menu $menu, string $name = 'Boba', bool $active = true, array $prices = [3000, 4000, 5000]): Topping
    {
        $topping = Topping::create([
            'name' => $name,
            'is_available' => $active,
        ]);

        foreach (['small' => $prices[0], 'medium' => $prices[1], 'large' => $prices[2]] as $size => $price) {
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

if (! function_exists('bug21_user')) {
    function bug21_user(string $roleName = 'Customer'): User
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

if (! function_exists('bug21_add')) {
    function bug21_add(User $user, Menu $menu, int $quantity = 1, ?string $temperature = null): array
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

beforeEach(fn () => Carbon::setTestNow('2026-12-26 14:00:00'));
afterEach(fn () => Carbon::setTestNow());

function bug21_checkout_payload(): array
{
    return [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Test Customer',
        'customer_phone' => '081234567890',
    ];
}

// ---------------------------------------------------------------------------
// BUG-21 — saving without changes must keep the saved topping
// ---------------------------------------------------------------------------

it('BUG-21 re-checks the saved topping and keeps Rp23.000 when saving unchanged', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk()->assertJsonPath('success', true);

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    // The cart page must pass the saved size ids to the modal so the
    // checkbox can be rendered checked.
    $html = $this->get(route('cart.index'))->getContent();
    expect($html)->toContain("openToppingModal('{$itemKey}', {$menu->id_menu}, [{$small->id}])");
    expect($html)->toContain('const isChecked = selectedIds.has(Number(size.id))');

    // Simulate the browser sending exactly the checked set after reopening
    // the modal without touching it.
    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk()->assertJsonPath('success', true);

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);
    expect($this->get(route('cart.index'))->getContent())->toContain('Boba');
});

it('BUG-21 keeps Boba when Jelly Medium is added and then removed', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $jelly = bug21_topping($menu, 'Jelly', true, [3000, 4500, 5000]);
    $bobaSmall = $boba->sizes->firstWhere('size', 'small');
    $jellyMedium = $jelly->sizes->firstWhere('size', 'medium');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$bobaSmall->id, $jellyMedium->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(27500.0);

    $html = $this->get(route('cart.index'))->getContent();
    expect($html)->toContain("openToppingModal('{$itemKey}', {$menu->id_menu}, ".json_encode([$bobaSmall->id, $jellyMedium->id]).')');

    // Remove only Jelly, keep Boba.
    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$bobaSmall->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    $items = app(CartSessionService::class)->getCartItems();
    expect($items->first()->toppings)->toHaveCount(1);
    expect($items->first()->toppings[0]['name'])->toBe('Boba');
});

// ---------------------------------------------------------------------------
// BUG-22 — adding the same menu from the menu page must keep toppings
// ---------------------------------------------------------------------------

it('BUG-22 preserves the topping when the same menu is added again', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $first = bug21_add($customer, $menu, 1, 'Ice');
    $this->postJson(route('cart.toppings.update', $first['item_key']), [
        'size_ids' => [$small->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    // Same menu + same temperature, as when the customer returns to the
    // menu page and adds Americano Ice again.
    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
    ])->assertOk();

    $totals = app(CartSessionService::class)->getTotals();

    expect($totals['total_quantity'])->toBe(2);
    expect($totals['items_count'])->toBe(1);
    expect($totals['subtotal'])->toBe(43000.0);

    $items = app(CartSessionService::class)->getCartItems();
    expect($items)->toHaveCount(1);
    expect($items->first()->quantity)->toBe(2);
    expect($items->first()->toppings)->toHaveCount(1);
    expect($items->first()->toppings[0]['name'])->toBe('Boba');
});

it('BUG-22 keeps the cart + and - controls accurate with a topping', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    $this->patchJson(route('cart.update', $itemKey), ['action' => 'increase'])
        ->assertOk()
        ->assertJsonPath('quantity', 2)
        ->assertJsonPath('subtotal', 43000);

    $this->patchJson(route('cart.update', $itemKey), ['action' => 'decrease'])
        ->assertOk()
        ->assertJsonPath('quantity', 1)
        ->assertJsonPath('subtotal', 23000);
});

// ---------------------------------------------------------------------------
// BUG-23 — unavailable toppings must never be charged at checkout
// ---------------------------------------------------------------------------

it('BUG-23 blocks checkout when a topping is deactivated and never charges it', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    // Admin deactivates Boba while the customer still has it in the cart.
    $admin = bug21_user('Admin');
    $this->actingAs($admin)->patch(route('admin.toppings.availability', $boba))->assertRedirect();

    expect($boba->fresh()->is_available)->toBeFalse();

    $cartHtml = $this->get(route('cart.index'))->getContent();
    expect($cartHtml)->toContain('Sebagian topping tidak tersedia');

    $response = $this->postJson(route('order.store'), bug21_checkout_payload());

    $response->assertStatus(422)->assertJsonPath('success', false);
    expect($response->json('message'))->toContain('tidak tersedia');
    expect(Order::count())->toBe(0);

    // Switch back to the customer before modifying their cart; the admin
    // request above changed the authenticated user for this test.
    $this->actingAs($customer);

    // Customer removes the unavailable topping, then checkout succeeds
    // without charging it.
    $this->postJson(route('cart.toppings.update', $itemKey), ['size_ids' => []])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(20000.0);

    $this->postJson(route('order.store'), bug21_checkout_payload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();
    expect((float) $order->subtotal)->toBe(20000.0);
    expect($order->items()->first()->toppings)->toHaveCount(0);
});

it('BUG-23 blocks checkout when the topping is detached from the menu', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    // Admin detaches Boba from Americano while it stays active.
    $boba->menus()->detach($menu->id_menu);

    $response = $this->postJson(route('order.store'), bug21_checkout_payload());

    $response->assertStatus(422)->assertJsonPath('success', false);
    expect(Order::count())->toBe(0);

    $this->postJson(route('cart.toppings.update', $itemKey), ['size_ids' => []])->assertOk();
    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(20000.0);

    $this->postJson(route('order.store'), bug21_checkout_payload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();
    expect((float) $order->subtotal)->toBe(20000.0);
    expect($order->items()->first()->toppings)->toHaveCount(0);
});

// ---------------------------------------------------------------------------
// BUG-24 — receipt snapshots topping name and size
// ---------------------------------------------------------------------------

it('BUG-24 keeps Boba Small on an old receipt after the topping is renamed', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $this->postJson(route('cart.toppings.update', $added['item_key']), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->postJson(route('order.store'), bug21_checkout_payload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();
    expect((float) $order->subtotal)->toBe(23000.0);

    // Admin renames the topping in the catalogue.
    $boba->update(['name' => 'Jelly']);

    $this->get(route('order.receipt', $order))
        ->assertOk()
        ->assertSee('Boba', false)
        ->assertSee('small', false)
        ->assertSee('3.000', false)
        ->assertDontSee('Jelly', false);
});

it('BUG-24 keeps Boba Small on an old receipt after the topping is deleted', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $this->postJson(route('cart.toppings.update', $added['item_key']), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->postJson(route('order.store'), bug21_checkout_payload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();

    // Admin removes Boba from the catalogue entirely.
    $boba->delete();

    $this->get(route('order.receipt', $order))
        ->assertOk()
        ->assertSee('Boba', false)
        ->assertSee('small', false)
        ->assertSee('3.000', false);
});

// ---------------------------------------------------------------------------
// Regression: BUG-19 and BUG-20
// ---------------------------------------------------------------------------

it('BUG-19 removing a topping returns the subtotal to the menu price', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $itemKey = $added['item_key'];

    $this->postJson(route('cart.toppings.update', $itemKey), [
        'size_ids' => [$small->id],
    ])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(23000.0);

    $this->postJson(route('cart.toppings.update', $itemKey), ['size_ids' => []])->assertOk();

    expect(app(CartSessionService::class)->getTotals()['subtotal'])->toBe(20000.0);
    expect($this->get(route('cart.index'))->getContent())->toContain('Rp 20.000');
});

it('BUG-20 keeps the ordered topping price when the catalogue price changes', function () {
    $customer = bug21_user();
    $menu = bug21_menu();
    $boba = bug21_topping($menu, 'Boba');
    $small = $boba->sizes->firstWhere('size', 'small');

    $added = bug21_add($customer, $menu, 1, 'Ice');
    $this->postJson(route('cart.toppings.update', $added['item_key']), [
        'size_ids' => [$small->id],
    ])->assertOk();

    $this->postJson(route('order.store'), bug21_checkout_payload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $order = Order::latest('id_order')->firstOrFail();
    $order->load('items.toppings');

    expect((float) $order->subtotal)->toBe(23000.0);
    expect((float) $order->items->first()->toppings->first()->harga)->toBe(3000.0);

    // Catalogue price changes after the sale.
    $small->update(['price' => 4000]);

    $order->refresh();
    $order->load('items.toppings');

    expect((float) $order->subtotal)->toBe(23000.0);
    expect((float) $order->items->first()->toppings->first()->harga)->toBe(3000.0);

    $this->get(route('order.receipt', $order))
        ->assertOk()
        ->assertSee('3.000', false)
        ->assertDontSee('4.000', false);
});

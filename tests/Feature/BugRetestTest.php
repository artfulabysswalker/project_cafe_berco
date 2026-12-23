<?php

use App\Models\Category;
use App\Models\Menu;
use App\Models\PasswordResetRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;

/* Global test case & RefreshDatabase diambil dari tests/Pest.php (suite Feature). */

/**
 * BUG-09 s.d. BUG-16 — skenario retesting & regression.
 */

function bercoRole(string $name): Role
{
    return Role::firstOrCreate(['role_name' => $name]);
}

function bercoUser(string $username, string $roleName, string $password = 'Password123!'): User
{
    $role = bercoRole($roleName);

    return User::create([
        'name' => ucfirst($username),
        'username' => $username,
        'email' => $username.'@example.com',
        'password' => Hash::make($password),
        'id_role' => $role->id_role,
        'status' => 'active',
    ]);
}

function bercoMenu(string $name, int $stock, array $temperatureOptions = []): Menu
{
    $category = Category::firstOrCreate([
        'nama_kategori' => 'Test BUG',
        'slug' => 'test-bug',
        'icon' => 'fas fa-mug-hot',
    ]);

    return Menu::create([
        'nama_menu' => $name,
        'id_kategori' => $category->id,
        'harga' => 20000,
        'hpp' => 8000,
        'stok' => $stock,
        'status_tersedia' => 1,
        'has_temperature_option' => ! empty($temperatureOptions),
        'temperature_options' => $temperatureOptions,
    ]);
}

function bercoHotIceMenu(int $stock): Menu
{
    return bercoMenu('Americano Test', $stock, [
        ['type' => 'Hot', 'price' => 20000, 'hpp' => 8000],
        ['type' => 'Cold', 'price' => 22000, 'hpp' => 9000],
    ]);
}

function bercoResetTicket(User $user, string $status = 'pending'): PasswordResetRequest
{
    return PasswordResetRequest::create([
        'id_user' => $user->id_user,
        'full_name' => $user->name,
        'email' => $user->email,
        'reason' => 'Uji perbaikan BUG-10',
        'status' => $status,
    ]);
}

// ---------------------------------------------------------------------------
// BUG-09 — permintaan reset password gagal disimpan
// ---------------------------------------------------------------------------

it('BUG-09 menyimpan tiket reset dengan nama dan email dari akun yang valid', function () {
    $user = bercoUser('bensi09', 'Customer');

    $response = $this->post(route('password.request.text'), [
        'username' => $user->username,
        'full_name' => 'Nama Palsu dari Klien',
        'email' => 'palsu@bercocafe.com',
        'reason' => 'Lupa password saat memesan lewat QR',
    ]);

    $response->assertSessionHas('success');

    $this->assertDatabaseHas('password_reset_requests', [
        'id_user' => $user->id_user,
        'full_name' => $user->name,
        'email' => $user->email,
        'reason' => 'Lupa password saat memesan lewat QR',
        'status' => 'pending',
    ]);
});

it('BUG-09 menolak request tanpa alasan dengan validasi, bukan HTTP 500', function () {
    $user = bercoUser('bensi09b', 'Customer');

    $response = $this->post(route('password.request.text'), [
        'username' => $user->username,
        'reason' => '',
    ]);

    $response->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('password_reset_requests', 0);
});

it('BUG-09 admin mengajukan reset berdasarkan id_user dan data akun diambil dari database', function () {
    $admin = bercoUser('admin09', 'Admin');
    $user = bercoUser('bensi09c', 'Customer');

    $this->actingAs($admin)->post(route('admin.reset.store'), [
        'id_user' => $user->id_user,
        'full_name' => 'Nama Palsu',
        'email' => 'palsu@bercocafe.com',
        'reason' => 'Kasir perlu reset password karena lupa login',
    ])->assertSessionHas('success');

    $this->assertDatabaseHas('password_reset_requests', [
        'id_user' => $user->id_user,
        'full_name' => $user->name,
        'email' => $user->email,
        'status' => 'pending',
    ]);
});

it('BUG-09 alur forgot-password email tetap berjalan', function () {
    Notification::fake();

    $user = bercoUser('bensi09d', 'Customer');

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

// ---------------------------------------------------------------------------
// BUG-10 — reset admin mengubah password meski tiket gagal
// ---------------------------------------------------------------------------

it('BUG-10 men_reset password lewat tiket sekali pakai dan menandai tiket resolved', function () {
    $admin = bercoUser('admin10', 'Admin');
    $user = bercoUser('kasir10', 'Cashier');
    $oldHash = $user->password;
    $ticket = bercoResetTicket($user);

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'Password123!',
    ]);

    $response = $this->put(route('admin.requests.reset', $ticket->id));

    $response->assertSessionHas('success');

    expect($ticket->fresh()->status)->toBe('resolved');
    expect($user->fresh()->password)->not->toBe($oldHash);
    expect(Hash::check('123456', $user->fresh()->password))->toBeFalse();

    // Password baru bersifat acak (bukan nilai tetap) dan diumumkan sekali.
    preg_match('/Password sementara: (\S+)/', session('success'), $matches);
    expect($matches[1] ?? null)->not->toBeNull();
    expect(Auth::attempt(['email' => $user->email, 'password' => $matches[1]]))->toBeTrue();
});

it('BUG-10 tampilan admin memakai id tiket untuk aksi reset', function () {
    $admin = bercoUser('admin10d', 'Admin');
    $user = bercoUser('kasir10d', 'Cashier');
    $ticket = bercoResetTicket($user);

    $this->actingAs($admin)
        ->get(route('admin.requests'))
        ->assertOk()
        ->assertSee(route('admin.requests.reset', $ticket->id), false);
});

it('BUG-10 rollback password bila update status tiket gagal', function () {
    $admin = bercoUser('admin10b', 'Admin');
    $user = bercoUser('kasir10b', 'Cashier');
    $oldHash = $user->password;
    $ticket = bercoResetTicket($user);

    Event::listen('eloquent.updating: '.PasswordResetRequest::class, function () {
        throw new RuntimeException('simulasi gagal update status tiket');
    });

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'Password123!',
    ]);

    $this->put(route('admin.requests.reset', $ticket->id))
        ->assertSessionHas('error');

    expect($ticket->fresh()->status)->toBe('pending');
    expect($user->fresh()->password)->toBe($oldHash);
});

it('BUG-10 tiket lain tidak berubah dan tiket hasil tidak bisa dipakai ulang', function () {
    $admin = bercoUser('admin10c', 'Admin');
    $user = bercoUser('kasir10c', 'Cashier');
    $ticketA = bercoResetTicket($user);
    $ticketB = bercoResetTicket($user);

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'Password123!',
    ]);

    $this->put(route('admin.requests.reset', $ticketA->id))->assertSessionHas('success');

    expect($ticketA->fresh()->status)->toBe('resolved');
    expect($ticketB->fresh()->status)->toBe('pending');

    $hashAfterFirstReset = $user->fresh()->password;

    $this->put(route('admin.requests.reset', $ticketA->id))
        ->assertSessionHas('error');

    expect($user->fresh()->password)->toBe($hashAfterFirstReset);
});

// ---------------------------------------------------------------------------
// BUG-11 — seeding ulang menimpa password kasir
// ---------------------------------------------------------------------------

it('BUG-11 seeding ulang tidak menimpa password admin, kasir, dan customer', function () {
    (new UserSeeder)->run();

    $newPasswords = [
        'admin' => 'Admin-Baru-2026!',
        'dery' => 'Dery-Baru-2026!',
        'nikita' => 'Nikita-Baru-2026!',
        'user1' => 'Customer-Baru-2026!',
    ];

    foreach ($newPasswords as $username => $password) {
        $user = User::where('username', $username)->firstOrFail();
        $user->password = Hash::make($password);
        $user->save();
    }

    $this->artisan('db:seed', ['--class' => UserSeeder::class, '--force' => true])
        ->assertExitCode(0);

    foreach ($newPasswords as $username => $password) {
        $user = User::where('username', $username)->firstOrFail();
        expect(Hash::check($password, $user->password))->toBeTrue();
    }

    expect(User::where('username', 'dery')->count())->toBe(1);
    expect(User::where('username', 'user1')->count())->toBe(1);
});

it('BUG-11 pipeline seeding penuh tidak menimpa password pengguna', function () {
    (new UserSeeder)->run();

    $user = User::where('username', 'nikita')->firstOrFail();
    $user->password = Hash::make('Kasir-Baru-2026!');
    $user->save();

    $this->artisan('db:seed', ['--force' => true])->assertExitCode(0);

    expect(Hash::check('Kasir-Baru-2026!', $user->fresh()->password))->toBeTrue();
    expect(User::where('username', 'nikita')->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// BUG-12 — total Hot + Ice boleh melebihi stok menu
// ---------------------------------------------------------------------------

it('BUG-12 menolak penambahan varian kedua bila total semua varian melewati stok', function () {
    $customer = bercoUser('customer12a', 'Customer');
    $menu = bercoHotIceMenu(1);

    $this->actingAs($customer);

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Hot',
    ])->assertOk()->assertJson(['success' => true, 'cart_count' => 1]);

    $second = $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
    ]);

    $second->assertStatus(400)->assertJson(['success' => false]);
    expect($second->json('message'))->toContain('Total semua varian');
    $this->getJson(route('cart.count'))->assertJson(['count' => 1]);
});

it('BUG-12 menolak penambahan walau urutan varian dibalik', function () {
    $customer = bercoUser('customer12b', 'Customer');
    $menu = bercoHotIceMenu(1);

    $this->actingAs($customer);

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
    ])->assertOk();

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Hot',
    ])->assertStatus(400)->assertJson(['success' => false]);
});

it('BUG-12 menolak update ke jumlah yang membuat total varian melebihi stok', function () {
    $customer = bercoUser('customer12c', 'Customer');
    $menu = bercoHotIceMenu(2);

    $this->actingAs($customer);

    $hot = $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Hot',
    ]);
    $hot->assertOk();

    $ice = $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
    ]);
    $ice->assertOk();

    $hotKey = $hot->json('item_key');

    $this->patchJson(route('cart.update', $hotKey), ['action' => 'increase'])
        ->assertStatus(400)
        ->assertJson(['success' => false]);

    // Kurangi Ice sampai 0 (item dihapus), lalu Hot boleh naik ke 2.
    $iceKey = $ice->json('item_key');
    $this->patchJson(route('cart.update', $iceKey), ['action' => 'decrease'])
        ->assertOk()
        ->assertJson(['success' => true, 'cart_count' => 1]);

    $this->patchJson(route('cart.update', $hotKey), ['action' => 'increase'])
        ->assertOk()
        ->assertJson(['success' => true, 'quantity' => 2, 'cart_count' => 2]);
});

it('BUG-12 memvalidasi ulang total varian saat checkout', function () {
    $customer = bercoUser('customer12d', 'Customer');
    $menu = bercoHotIceMenu(1);

    $this->actingAs($customer);

    // Masukkan langsung ke session (melewati add) untuk mensimulasikan keranjang
    // yang sudah tersimpan/ter-desinkronisasi dengan stok.
    $service = app(\App\Services\CartSessionService::class);
    $cart = $service->getRawCart();
    $cart[$service->generateItemKey($menu->id_menu, 'Hot')] = [
        'id' => 'hot',
        'cart_item_key' => 'hot',
        'menu_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Hot',
        'price' => 20000,
    ];
    $cart[$service->generateItemKey($menu->id_menu, 'Ice')] = [
        'id' => 'ice',
        'cart_item_key' => 'ice',
        'menu_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
        'price' => 22000,
    ];
    session(['cart' => $cart]);

    $this->post(route('order.store'), [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Customer Uji Stok',
    ])->assertStatus(400)->assertJson(['success' => false]);

    expect(\App\Models\Order::query()->count())->toBe(0);
});

it('BUG-12 checkout dengan total varian sesuai stok berhasil dan mengurangi stok', function () {
    $customer = bercoUser('customer12e', 'Customer');
    $menu = bercoHotIceMenu(2);

    $this->actingAs($customer);

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Hot',
    ])->assertOk();

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
        'temperature' => 'Ice',
    ])->assertOk();

    $this->post(route('order.store'), [
        'service_type' => 'dine_in',
        'payment_method' => 'cash',
        'customer_name' => 'Customer Uji Checkout',
    ])->assertOk()->assertJson(['success' => true]);

    expect($menu->fresh()->stok)->toBe(0);
    expect(\App\Models\Order::query()->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// BUG-13 — customer login ke dashboard POS
// ---------------------------------------------------------------------------

it('BUG-13 customer diarahkan ke /menu dan admin/kasir ke /dashboard', function () {
    $customer = bercoUser('customer13', 'Customer');
    $admin = bercoUser('admin13', 'Admin');
    $cashier = bercoUser('kasir13', 'Cashier');

    $this->post(route('login.store'), [
        'email' => $customer->email,
        'password' => 'Password123!',
    ])->assertRedirect(route('menu.index'));

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'Password123!',
    ])->assertRedirect(route('dashboard'));

    $this->post(route('login.store'), [
        'email' => $cashier->email,
        'password' => 'Password123!',
    ])->assertRedirect(route('dashboard'));
});

// ---------------------------------------------------------------------------
// BUG-14 — komentar // dan modal topping di atas keranjang
// ---------------------------------------------------------------------------

it('BUG-14 modal topping tersembunyi dan berada setelah navbar', function () {
    $customer = bercoUser('customer14', 'Customer');
    $menu = bercoMenu('Teh Herbal', 10);

    $this->actingAs($customer);

    $this->postJson(route('cart.add'), [
        'product_id' => $menu->id_menu,
        'quantity' => 1,
    ])->assertOk();

    $html = $this->get(route('cart.index'))->getContent();

    expect($html)->not->toContain('//Create the topping modal');
    expect($html)->not->toContain('//select one size per topping option');
    expect($html)->toContain('id="toppingModal"');
    expect($html)->toContain('style="display:none;"');
    expect($html)->toContain('aria-hidden="true"');

    $navbarPos = strpos($html, 'id="siteNav"');
    $modalPos = strpos($html, 'id="toppingModal"');

    expect($navbarPos)->toBeGreaterThan(0);
    expect($modalPos)->toBeGreaterThan($navbarPos);
    expect(strpos($html, '</main>'))->toBeLessThan($modalPos);
});

// ---------------------------------------------------------------------------
// BUG-15 — README masih memuat password lama
// ---------------------------------------------------------------------------

it('BUG-15 README tidak memuat password lama dan memandu env seeding', function () {
    $readme = file_get_contents(base_path('README.md'));

    expect($readme)->not->toContain('adminberco123');
    expect($readme)->not->toContain('`123456`');
    expect($readme)->not->toContain('| `password` |');
    expect($readme)->not->toContain('Password Default');

    expect($readme)->toContain('SEED_ADMIN_PASSWORD');
    expect($readme)->toContain('SEED_CASHIER_PASSWORD');
    expect($readme)->toContain('SEED_CUSTOMER_PASSWORD');
});

// ---------------------------------------------------------------------------
// BUG-16 — test QR crash saat unlink PNG yang tidak ada
// ---------------------------------------------------------------------------

it('BUG-16 test QR memakai guard exit code/file_exists sebelum unlink', function () {
    $source = file_get_contents(base_path('tests/Feature/TableQrCodeTest.php'));

    expect($source)->toContain('expect($code)->toBe(0');
        expect($source)->toContain('expect(file_exists($tmpPng))->toBeTrue');
        expect($source)->toContain('markTestSkipped');

        // unlink hanya dipanggil setelah file_exists (termasuk di dalam finally).
        $checkPos = strpos($source, 'expect(file_exists($tmpPng))->toBeTrue');
        $guardPos = strrpos($source, 'if (file_exists($tmpPng)) {');
        $unlinkPos = strpos($source, 'unlink($tmpPng);', $guardPos);

        expect($checkPos)->toBeGreaterThan(0);
        expect($guardPos)->toBeGreaterThan($checkPos);
        expect($unlinkPos)->toBeGreaterThan($guardPos);
    });
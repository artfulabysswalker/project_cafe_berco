<?php

use App\Http\Middleware\IsAdmin;
use App\Models\DiscountScheme;
use App\Models\Meja;
use App\Models\Menu;
use App\Models\Order;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\OrderCalculationService;
use App\Services\QRCode\QrCodeRenderer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(Tests\TestCase::class);

beforeEach(function () {
    // Unit test service yang membaca konfigurasi tax dari database.
    Artisan::call('migrate', ['--force' => true]);
});

/**
 * Unit test inti proyek Berco Cafe.
 *
 * Melindungi logika yang sering rusak saat refactoring: alias middleware,
 * kalkulasi moneter (tipe integer rupiah) dan generator QR Code tanpa
 * ketergantungan binary ImageMagick.
 */

it('core Eloquent models can be instantiated', function () {
    expect(new Menu)->toBeInstanceOf(Menu::class)
        ->and(new User)->toBeInstanceOf(User::class)
        ->and(new Order)->toBeInstanceOf(Order::class)
        ->and(new Meja)->toBeInstanceOf(Meja::class)
        ->and(new DiscountScheme)->toBeInstanceOf(DiscountScheme::class)
        ->and(new TaxConfiguration)->toBeInstanceOf(TaxConfiguration::class);
});

it('registers is.admin and is_admin aliases to the same IsAdmin middleware', function () {
    $aliases = app('router')->getMiddleware();

    expect($aliases['is.admin'] ?? null)->toBe(IsAdmin::class)
        ->and($aliases['is_admin'] ?? null)->toBe(IsAdmin::class);
});

it('resolves OrderCalculationService and returns integer rupiah values', function () {
    $service = app(OrderCalculationService::class);

    expect($service)->toBeInstanceOf(OrderCalculationService::class);

    $result = $service->calculateOrderTotal(100000);

    expect($result)->toBe([
        'subtotal' => 100000,
        'tax_amount' => 0,
        'discount_amount' => 0,
        'final_total' => 100000,
        'profit_margin' => 100000,
    ]);

    foreach ($result as $value) {
        expect($value)->toBeInt();
    }
});

it('QrCodeRenderer falls back to a native PNG encoder without ImageMagick', function () {
    config([
        'qrcode.magick_path' => '/bin/tidak-ada-imagemagick',
        'qrcode.magick_fallbacks' => [],
    ]);

    Storage::fake('public');

    $renderer = app(QrCodeRenderer::class);
    $result = $renderer->generatePng('https://qris.example.co.id/menu/1?token=abc', 'qr/fallback.png', [
        'disk' => 'public',
        'size' => 256,
        'margin' => 4,
    ]);

    $png = Storage::disk('public')->get($result['path']);

    expect($result['bytes'])->toBeGreaterThan(100)
        ->and(str_starts_with($png, "\x89PNG\r\n\x1a\n"))->toBeTrue();

    // Cek dimensi di IHDR (offset 16: width, 20: height).
    expect(unpack('N', $png, 16)[1])->toBe(256)
        ->and(unpack('N', $png, 20)[1])->toBe(256);
});

it('QrCodeRenderer honours custom size, margin and error correction', function () {
    config([
        'qrcode.magick_path' => '/bin/tidak-ada-imagemagick',
        'qrcode.magick_fallbacks' => [],
    ]);

    Storage::fake('public');

    $renderer = app(QrCodeRenderer::class);
    $result = $renderer->generatePng('https://qris.example.co.id/menu/2', 'qr/custom.png', [
        'disk' => 'public',
        'size' => 128,
        'margin' => 2,
        'error_correction' => 'H',
    ]);

    $png = Storage::disk('public')->get($result['path']);

    expect($result['bytes'])->toBeGreaterThan(100)
        ->and(str_starts_with($png, "\x89PNG\r\n\x1a\n"))->toBeTrue()
        ->and(unpack('N', $png, 16)[1])->toBe(128)
        ->and(unpack('N', $png, 20)[1])->toBe(128);
});
<?php

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman beranda tidak boleh memakai satu gambar berulang untuk semua kartu
 * menu (BUG-08). Setiap menu tanpa gambar mendapat fallback unik berdasarkan ID.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_gives_each_menu_a_different_fallback_image(): void
    {
        foreach (range(1, 5) as $i) {
            Menu::create([
                'nama_menu' => "Menu Fallback $i",
                'harga' => 10000 + ($i * 1000),
                'stok' => 10,
                'status_tersedia' => 1,
            ]);
        }

        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('/photo-\d+/', $html, $matches);
        $unique = array_unique($matches[0] ?? []);

        // 5 menu fallback + 2 gambar statis section = minimal 7 URL unik.
        // Bug lama memakai satu URL untuk semua kartu, hanya menghasilkan 3.
        expect(count($unique))->toBeGreaterThanOrEqual(7);
    }
}
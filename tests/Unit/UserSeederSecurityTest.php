<?php

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(Tests\TestCase::class, RefreshDatabase::class);

/**
 * BUG-05: seeder tidak boleh menanamkan password lemah yang dapat ditebak.
 */
beforeEach(function () {
    (new UserSeeder)->run();
});

it('tidak menanamkan password lemah yang dikenal pada akun resmi', function () {
    $weakPasswords = ['123456', 'password', 'adminberco123'];

    $users = User::whereIn('username', ['admin', 'dery', 'robin', 'nikita', 'user1'])->get();

    expect($users)->toHaveCount(5);

    foreach ($users as $user) {
        expect($weakPasswords)->not->toContain($user->password)
            ->and($user->password)->toStartWith('$2y$');
    }
});

it('password lemah lama tidak dapat digunakan untuk login', function () {
    $attempts = [
        ['dery@bercocafe.com', '123456'],
        ['robin@bercocafe.com', '123456'],
        ['nikita@bercocafe.com', '123456'],
        ['user1@bercocafe.com', 'password'],
        ['admin@bercocafe.com', 'adminberco123'],
    ];

    foreach ($attempts as [$email, $password]) {
        expect(Auth::attempt(['email' => $email, 'password' => $password]))->toBeFalse();
    }
});

it('pipeline seeding penuh tidak menanamkan password lemah', function () {
    $weakPasswords = ['123456', 'password', 'adminberco123'];

    $this->artisan('db:seed', ['--force' => true])->assertExitCode(0);

    $users = User::whereIn('username', ['admin', 'dery', 'robin', 'nikita', 'user1'])->get();

    expect($users)->toHaveCount(5);

    foreach ($users as $user) {
        expect($weakPasswords)->not->toContain($user->password)
            ->and($user->password)->toStartWith('$2y$');
    }
});
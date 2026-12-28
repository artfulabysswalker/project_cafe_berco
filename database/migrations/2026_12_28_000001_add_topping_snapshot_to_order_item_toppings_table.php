<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add immutable snapshots of the topping name and size so a receipt keeps
     * showing what the customer actually ordered, even after the catalogue
     * is renamed or the topping is removed.
     */
    public function up(): void
    {
        Schema::table('order_item_toppings', function (Blueprint $table) {
            $table->string('nama_topping')->nullable();
            $table->string('ukuran')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_item_toppings', function (Blueprint $table) {
            $table->dropColumn(['nama_topping', 'ukuran']);
        });
    }
};

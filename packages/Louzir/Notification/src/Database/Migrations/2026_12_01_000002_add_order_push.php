<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            // False when the visitor only accepted news of an order.
            $table->boolean('offers')->default(true)->after('locale');
        });

        // Devices of guest orders. Orders of an account follow the devices signed in to it.
        Schema::create('push_order_devices', function (Blueprint $table) {
            $table->integer('order_id')->unsigned();
            $table->foreignId('push_subscription_id')->constrained()->cascadeOnDelete();

            $table->primary(['order_id', 'push_subscription_id']);
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_order_devices');
        Schema::table('push_subscriptions', fn (Blueprint $table) => $table->dropColumn('offers'));
    }
};

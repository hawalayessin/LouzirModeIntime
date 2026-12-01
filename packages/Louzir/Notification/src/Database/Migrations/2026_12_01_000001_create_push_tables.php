<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('p256dh', 100);
            $table->string('auth', 40);
            $table->integer('channel_id')->unsigned();
            $table->integer('customer_id')->unsigned()->nullable();
            $table->string('locale', 20);
            $table->timestamps();

            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });

        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->integer('channel_id')->unsigned();
            $table->integer('admin_id')->unsigned()->nullable();
            $table->json('title');
            $table->json('body');
            $table->string('url')->default('/');
            $table->string('image')->nullable();
            $table->string('audience', 20)->default('all');
            $table->timestamps();

            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();
        });

        Schema::create('push_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('push_message_id')->constrained()->cascadeOnDelete();
            // Statistics outlive the subscription.
            $table->foreignId('push_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->char('token', 40)->unique();
            $table->string('status', 12)->default('pending');
            $table->timestamp('clicked_at')->nullable();
            $table->timestamps();

            $table->unique(['push_message_id', 'push_subscription_id']);
            $table->index(['push_message_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_deliveries');
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_subscriptions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('email')->unique();
            $table->string('api_key')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('order_number')->unique();
            $table->string('idempotency_key')->unique();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone', 20)->nullable();
            $table->json('shipping_address');
            $table->unsignedBigInteger('amount_paise');
            $table->string('currency', 3)->default('INR');
            $table->string('status')->default('pending')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway')->index();
            $table->string('gateway_order_id')->index();
            $table->string('gateway_payment_id')->nullable()->index();
            $table->unsignedBigInteger('amount_paise');
            $table->string('status')->default('initiated')->index();
            $table->boolean('signature_verified')->default(false);
            $table->json('raw_response')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('direction'); // payment | shipping
            $table->string('provider');  // razorpay, cashfree, phonepe, zaakpay, shiprocket, ekart
            $table->string('event_id');
            $table->string('event_type');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('signature_valid')->default(false);
            $table->string('status')->default('received')->index();
            $table->text('error_message')->nullable();
            $table->json('headers')->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['direction', 'provider', 'event_id']);
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider')->index(); // shiprocket | ekart
            $table->string('awb_number')->unique();
            $table->string('courier_name');
            $table->string('status')->default('created')->index();
            $table->json('tracking_events')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('merchants');
    }
};

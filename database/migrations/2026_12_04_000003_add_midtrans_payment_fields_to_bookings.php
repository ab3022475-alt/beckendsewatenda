<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_gateway_order_id')->nullable()->unique();
            $table->text('payment_url')->nullable();
            $table->string('payment_gateway_status')->nullable();
            $table->timestamp('payment_paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['payment_gateway_order_id']);
            $table->dropColumn([
                'payment_gateway_order_id',
                'payment_url',
                'payment_gateway_status',
                'payment_paid_at',
            ]);
        });
    }
};

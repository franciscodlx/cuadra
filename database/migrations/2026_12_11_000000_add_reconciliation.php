<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conciliación inteligente (ADR 0010): pagos sin dueño, origen de cada cargo y devoluciones resueltas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->string('payment_request_id')->nullable()->change();
            // cobro | referencia | a mano
            $table->string('source', 16)->default('cobro');
        });

        Schema::table('slots', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_at')->nullable();
        });

        // Dinero confirmado que no casó con ningún cobro. Llave = transactionId (como el libro).
        Schema::create('stray_payments', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedInteger('amount_cents');
            $table->string('channel', 16);
            $table->unsignedBigInteger('paid_at');
            $table->char('num_ref', 7)->nullable();
            $table->string('concept', 200)->nullable();
            $table->string('tracking_key', 64)->nullable();
            $table->string('reason', 140);
            $table->string('status', 16)->index();
            $table->string('pool_id')->nullable()->index();
            $table->string('slot_id')->nullable();
            $table->string('resolution', 140)->nullable();
            $table->unsignedBigInteger('received_at');
            $table->unsignedBigInteger('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stray_payments');
        Schema::table('slots', fn (Blueprint $table) => $table->dropColumn('refunded_at'));
        Schema::table('charges', fn (Blueprint $table) => $table->dropColumn('source'));
    }
};

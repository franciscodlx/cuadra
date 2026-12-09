<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema de Cuadra. Las fechas son segundos Unix (UTC) en enteros: comparaciones exactas en SQLite.
 * Las llaves únicas son la última barrera de la idempotencia (ADR 0002).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pools', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('kind', 16);
            $table->string('title', 80);
            $table->text('description')->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('goal_cents')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedInteger('unit_price_cents')->nullable();
            $table->unsignedInteger('hold_seconds')->default(0);
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('completed_at')->nullable();
        });

        Schema::create('slots', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('pool_id');
            $table->unsignedInteger('position');
            $table->string('label', 60);
            $table->string('note', 140)->nullable();
            $table->unsignedInteger('units');
            $table->unsignedInteger('amount_due_cents');
            $table->unsignedInteger('paid_cents');
            $table->string('status', 16);
            $table->char('reference', 7);
            $table->unsignedBigInteger('held_until')->nullable();
            $table->unsignedBigInteger('paid_at')->nullable();
            $table->unsignedInteger('units_served')->default(0);
            $table->unsignedBigInteger('created_at');
            $table->foreign('pool_id')->references('id')->on('pools')->cascadeOnDelete();
            $table->unique(['pool_id', 'position']);
            $table->index(['status', 'held_until']);
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('pool_id');
            $table->string('slot_id');
            $table->string('channel', 16);
            $table->unsignedInteger('amount_cents');
            $table->char('num_ref', 7);
            $table->string('codi_qr_id')->nullable()->unique();
            $table->string('provider_transaction_id')->nullable()->unique();
            $table->string('payment_link_id')->nullable()->unique();
            $table->text('qr_string')->nullable();
            $table->text('payment_url')->nullable();
            $table->string('phone_masked', 16)->nullable();
            $table->boolean('paid')->default(false);
            $table->unsignedBigInteger('expires_at');
            $table->unsignedBigInteger('created_at');
            $table->foreign('slot_id')->references('id')->on('slots')->cascadeOnDelete();
            $table->index(['slot_id', 'channel', 'paid']);
            $table->index('expires_at');
        });

        // Libro de cargos: la llave es el transactionId de Pey. Un cargo se cumple una sola vez.
        Schema::create('charges', function (Blueprint $table) {
            $table->string('transaction_id')->primary();
            $table->string('payment_request_id');
            $table->string('pool_id');
            $table->string('slot_id');
            $table->unsignedInteger('amount_cents');
            $table->string('channel', 16);
            $table->unsignedBigInteger('paid_at');
            $table->unsignedBigInteger('recorded_at');
            $table->index('pool_id');
        });

        // Bandeja de entrada: cada entrega de webhook se procesa una vez (por webhook-id).
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->string('delivery_id')->primary();
            $table->string('event_type');
            $table->string('outcome', 16);
            $table->string('pool_id')->nullable()->index();
            $table->unsignedInteger('repeats')->default(0);
            $table->unsignedBigInteger('received_at');
        });

        // Bitácora de hechos publicados: la pantalla se pone al día al reconectar.
        Schema::create('pool_events', function (Blueprint $table) {
            $table->id();
            $table->string('pool_id');
            $table->string('type', 40);
            $table->json('payload');
            $table->unsignedBigInteger('occurred_at');
            $table->index(['pool_id', 'id']);
        });

        // Estado del simulador de Pey (ADR 0004). Nunca se usa en modo live.
        Schema::create('sim_charges', function (Blueprint $table) {
            $table->string('ref')->primary();
            $table->string('channel', 4);
            $table->unsignedInteger('amount_cents');
            $table->string('concept');
            $table->string('num_ref', 7);
            $table->json('metadata');
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('created_at');
        });

        Schema::create('sim_transactions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('ref');
            $table->unsignedInteger('amount_cents');
            $table->json('metadata');
            $table->unsignedBigInteger('paid_at');
            $table->index('ref');
        });
    }

    public function down(): void
    {
        foreach (['sim_transactions', 'sim_charges', 'pool_events', 'webhook_deliveries', 'charges', 'payment_requests', 'slots', 'pools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('sprejem');
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 40);
            $table->timestamps();
        });

        Schema::create('bicycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bicycle_id')->constrained();
            $table->string('status', 24)->index();
            $table->text('reported_issue');
            $table->date('expected_on')->nullable();
            $table->text('diagnosis')->nullable();
            $table->string('decision', 12)->nullable();
            $table->string('decision_channel', 16)->nullable();
            $table->timestamps();
        });

        Schema::create('estimate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('description', 160);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('unit_cents');
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 24);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('bicycles');
        Schema::dropIfExists('customers');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};

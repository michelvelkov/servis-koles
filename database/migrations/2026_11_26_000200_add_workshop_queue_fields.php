<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('')->change();
        });

        Schema::table('service_orders', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('estimate_revision')->default(0);
        });

        Schema::table('order_events', function (Blueprint $table) {
            $table->string('note', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->dropColumn('note');
        });

        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn('estimate_revision');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('sprejem')->change();
        });
    }
};

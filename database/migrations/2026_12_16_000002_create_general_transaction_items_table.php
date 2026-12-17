<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('general_transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('general_transaction_id')->constrained('general_transactions')->cascadeOnDelete();
            $table->string('remark', 1000)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('general_transaction_items');
    }
};

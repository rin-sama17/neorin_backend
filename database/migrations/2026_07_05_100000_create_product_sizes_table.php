<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_sizes', function (Blueprint $table) {
         $table->id();
            $table->foreignId('size_id')
                ->constrained('sizes')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('product_id')->constrained("products")->onDelete("cascade")->onUpdate("cascade");
            $table->unsignedBigInteger('price');
            $table->unsignedInteger('stock')->default(0);
            $table->text('image')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['product_id', 'size_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_sizes');
    }
};

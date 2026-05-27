<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('category');
                $table->decimal('price', 10, 2);
                $table->string('image')->nullable();
                $table->integer('stock')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by');
                $table->timestamps();

                $table->foreign('created_by')->references('id')->on('users');
                $table->index(['category', 'is_active']);
                $table->index('created_by');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('products');
    }
};
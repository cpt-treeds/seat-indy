<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_indy_types', function (Blueprint $table): void {
            $table->unsignedBigInteger('type_id')->primary();
            $table->string('name', 255)->index();
            $table->unsignedBigInteger('group_id')->nullable()->index();
            $table->boolean('published')->default(false)->index();
        });

        Schema::create('seat_indy_blueprints', function (Blueprint $table): void {
            $table->unsignedBigInteger('blueprint_type_id')->primary();
        });

        Schema::create('seat_indy_blueprint_materials', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('blueprint_type_id')->index();
            $table->string('activity', 32)->index();
            $table->unsignedBigInteger('type_id')->index();
            $table->unsignedBigInteger('quantity');
            $table->index(['blueprint_type_id', 'activity']);
        });

        Schema::create('seat_indy_blueprint_products', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('blueprint_type_id')->index();
            $table->string('activity', 32)->index();
            $table->unsignedBigInteger('type_id')->index();
            $table->unsignedBigInteger('quantity');
            $table->index(['blueprint_type_id', 'activity', 'type_id'], 'seat_indy_product_recipe_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_indy_blueprint_products');
        Schema::dropIfExists('seat_indy_blueprint_materials');
        Schema::dropIfExists('seat_indy_blueprints');
        Schema::dropIfExists('seat_indy_types');
    }
};

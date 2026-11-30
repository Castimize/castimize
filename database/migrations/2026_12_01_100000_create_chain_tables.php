<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chain_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('wp_key')->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('hs_code_description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('chain_sizes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('length', 8, 2);
            $table->string('unit', 2)->default('cm');
            $table->decimal('weight_grams', 8, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('chain_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chain_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chain_size_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('price');
            $table->string('currency_code', 3)->default('USD');
            $table->timestamps();

            $table->unique(['material_id', 'chain_type_id', 'chain_size_id'], 'chain_prices_unique_combination');
        });

        Schema::create('manufacturer_chain_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manufacturer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chain_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chain_size_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('costs');
            $table->string('currency_code', 3)->default('USD');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['manufacturer_id', 'material_id', 'chain_type_id', 'chain_size_id'], 'manufacturer_chain_costs_unique_combination');
        });

        Schema::table('uploads', function (Blueprint $table) {
            $table->string('product_type')->default('model')->after('id')->index();
            $table->unsignedBigInteger('parent_upload_id')->nullable()->after('product_type')->index();
            $table->unsignedBigInteger('chain_type_id')->nullable()->after('parent_upload_id');
            $table->unsignedBigInteger('chain_size_id')->nullable()->after('chain_type_id');

            $table->foreign('parent_upload_id')->references('id')->on('uploads')->nullOnDelete();
            $table->foreign('chain_type_id')->references('id')->on('chain_types')->nullOnDelete();
            $table->foreign('chain_size_id')->references('id')->on('chain_sizes')->nullOnDelete();
        });

        Schema::table('uploads', function (Blueprint $table) {
            $table->string('file_name')->nullable()->change();
            $table->float('model_volume_cc')->nullable()->change();
            $table->float('model_x_length')->nullable()->change();
            $table->float('model_y_length')->nullable()->change();
            $table->float('model_z_length')->nullable()->change();
            $table->float('model_box_volume')->nullable()->change();
            $table->float('model_surface_area_cm2')->nullable()->change();
        });

        Schema::table('order_queue', function (Blueprint $table) {
            $table->unsignedBigInteger('manufacturer_chain_cost_id')->nullable()->after('manufacturer_cost_id');
            $table->foreign('manufacturer_chain_cost_id')->references('id')->on('manufacturer_chain_costs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_queue', function (Blueprint $table) {
            $table->dropForeign(['manufacturer_chain_cost_id']);
            $table->dropColumn('manufacturer_chain_cost_id');
        });

        Schema::table('uploads', function (Blueprint $table) {
            $table->dropForeign(['parent_upload_id']);
            $table->dropForeign(['chain_type_id']);
            $table->dropForeign(['chain_size_id']);
            $table->dropColumn(['product_type', 'parent_upload_id', 'chain_type_id', 'chain_size_id']);
        });

        Schema::dropIfExists('manufacturer_chain_costs');
        Schema::dropIfExists('chain_prices');
        Schema::dropIfExists('chain_sizes');
        Schema::dropIfExists('chain_types');
    }
};

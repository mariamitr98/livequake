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
        Schema::create('earthquakes', function (Blueprint $table) {
            $table->id();

            // USGS identifier
            $table->string('usgs_id', 100)->unique();

            // Earthquake information
            $table->decimal('magnitude', 5, 2)->nullable();
            $table->string('place', 255)->nullable();

            // Geographic coordinates
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->decimal('depth', 8, 3);

            // Additional Informations
            $table->boolean('tsunami');
            $table->integer('significance');
            $table->string('status', 30);
            $table->text('url');
            

            // Timestamps
            $table->timestampTz('occurred_at', 3)->index();
            $table->timestampTz('usgs_updated_at', 3);

            // Laravel timestamps
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('earthquakes');
    }
};

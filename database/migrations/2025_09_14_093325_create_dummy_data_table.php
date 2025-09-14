<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Truck Industries
        Schema::create('truck_industries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->nullable();
            $table->timestamps();
        });

        // Drivers
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('license_number')->unique();
            $table->string('phone')->nullable();
            $table->foreignId('truck_industry_id')->constrained('truck_industries');
            $table->timestamps();
        });

        // Vehicles
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['Truck', 'Trailer']);
            $table->string('plate_number')->unique();
            $table->integer('capacity_kg');
            $table->foreignId('truck_industry_id')->constrained('truck_industries');
            $table->timestamps();
        });

        // Routes
        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->string('origin');
            $table->string('destination');
            $table->integer('distance_km');
            $table->timestamps();
        });

        // Loads
        Schema::create('loads', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->integer('weight_kg');
            $table->foreignId('assigned_driver_id')->nullable()->constrained('drivers');
            $table->foreignId('assigned_truck_id')->nullable()->constrained('vehicles');
            $table->foreignId('assigned_trailer_id')->nullable()->constrained('vehicles');
            $table->foreignId('route_id')->nullable()->constrained('routes');
            $table->enum('status', ['Pending', 'In Transit', 'Delivered'])->default('Pending');
            $table->timestamps();
        });

        // Seeder
        DB::table('truck_industries')->insert([
            ['name' => 'SpeedyTrans Inc', 'location' => 'Los Angeles, CA', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Rapid Haul LLC', 'location' => 'Dallas, TX', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('drivers')->insert([
            ['name' => 'John Smith', 'license_number' => 'CA123456', 'phone' => '555-1234', 'truck_industry_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Mike Johnson', 'license_number' => 'TX654321', 'phone' => '555-5678', 'truck_industry_id' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('vehicles')->insert([
            ['type' => 'Truck', 'plate_number' => 'CA01TRK001', 'capacity_kg' => 15000, 'truck_industry_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'Trailer', 'plate_number' => 'CA01TRL002', 'capacity_kg' => 25000, 'truck_industry_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'Truck', 'plate_number' => 'TX01TRK003', 'capacity_kg' => 18000, 'truck_industry_id' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'Trailer', 'plate_number' => 'TX01TRL004', 'capacity_kg' => 30000, 'truck_industry_id' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('routes')->insert([
            ['origin' => 'Los Angeles', 'destination' => 'San Francisco', 'distance_km' => 600, 'created_at' => now(), 'updated_at' => now()],
            ['origin' => 'Dallas', 'destination' => 'Houston', 'distance_km' => 380, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('loads')->insert([
            ['description' => 'Electronics Delivery', 'weight_kg' => 12000, 'assigned_driver_id' => 1, 'assigned_truck_id' => 1, 'assigned_trailer_id' => 2, 'route_id' => 1, 'status' => 'Pending', 'created_at' => now(), 'updated_at' => now()],
            ['description' => 'Furniture Transport', 'weight_kg' => 25000, 'assigned_driver_id' => 2, 'assigned_truck_id' => 3, 'assigned_trailer_id' => 4, 'route_id' => 2, 'status' => 'In Transit', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('loads');
        Schema::dropIfExists('routes');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('truck_industries');
    }
};

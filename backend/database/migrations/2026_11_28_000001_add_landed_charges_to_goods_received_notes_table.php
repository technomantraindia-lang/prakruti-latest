<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->decimal('marketing_charge', 12, 2)->default(0)->after('inward_handling_charge');
            $table->decimal('storage_charge', 12, 2)->default(0)->after('marketing_charge');
            $table->decimal('monogram_charge', 12, 2)->default(0)->after('storage_charge');
            $table->decimal('local_charge', 12, 2)->default(0)->after('monogram_charge');
            $table->decimal('other_charge', 12, 2)->default(0)->after('local_charge');
            $table->json('extra_landed_charges')->nullable()->after('other_charge');
        });
    }

    public function down(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->dropColumn([
                'marketing_charge',
                'storage_charge',
                'monogram_charge',
                'local_charge',
                'other_charge',
                'extra_landed_charges',
            ]);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('vendor_markups')->insert([
            'vendor_code' => 'BR',
            'name' => 'Blackrock',
            'markup' => null,
            'applied_markup' => null,
            'applied_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('vendor_markups')->where('vendor_code', 'BR')->delete();
    }
};

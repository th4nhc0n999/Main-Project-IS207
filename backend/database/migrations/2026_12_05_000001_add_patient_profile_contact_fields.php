<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_profiles', function (Blueprint $table) {
            $table->string('province', 150)->nullable();
            $table->string('district', 150)->nullable();
            $table->string('ward', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('ethnicity', 100)->nullable();
            $table->string('occupation', 150)->nullable();
            $table->string('email', 254)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patient_profiles', fn (Blueprint $table) => $table->dropColumn([
            'province', 'district', 'ward', 'address', 'ethnicity', 'occupation', 'email',
        ]));
    }
};

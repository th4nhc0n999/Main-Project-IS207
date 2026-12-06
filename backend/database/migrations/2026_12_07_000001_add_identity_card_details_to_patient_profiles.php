<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_profiles', function (Blueprint $table) {
            $table->string('identity_card_issue_place', 200)->nullable();
            $table->date('identity_card_expiry_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patient_profiles', fn (Blueprint $table) => $table->dropColumn([
            'identity_card_issue_place', 'identity_card_expiry_date',
        ]));
    }
};

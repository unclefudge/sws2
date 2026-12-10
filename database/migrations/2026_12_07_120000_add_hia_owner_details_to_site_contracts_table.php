<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_contracts', function (Blueprint $table) {
            // The owner type is kept as a string so the exact values expected by HIA
            // can be confirmed during the live test before enforcing a fixed set.
            $table->string('owner1_type')->nullable();
            $table->string('owner1_organisation')->nullable();
            $table->string('owner1_acn')->nullable();

            $table->string('owner2_type')->nullable();
            $table->string('owner2_organisation')->nullable();
            $table->string('owner2_acn')->nullable();

            foreach ([3, 4] as $owner) {
                $table->string("owner{$owner}_type")->nullable();
                $table->string("owner{$owner}_organisation")->nullable();
                $table->string("owner{$owner}_title")->nullable();
                $table->string("owner{$owner}_name")->nullable();
                $table->string("owner{$owner}_firstname")->nullable();
                $table->string("owner{$owner}_lastname")->nullable();
                $table->string("owner{$owner}_mobile")->nullable();
                $table->string("owner{$owner}_email")->nullable();
                $table->string("owner{$owner}_abn")->nullable();
                $table->string("owner{$owner}_acn")->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('site_contracts', function (Blueprint $table) {
            $table->dropColumn([
                'owner1_type', 'owner1_organisation', 'owner1_acn',
                'owner2_type', 'owner2_organisation', 'owner2_acn',
                'owner3_type', 'owner3_organisation', 'owner3_title', 'owner3_name',
                'owner3_firstname', 'owner3_lastname', 'owner3_mobile', 'owner3_email',
                'owner3_abn', 'owner3_acn',
                'owner4_type', 'owner4_organisation', 'owner4_title', 'owner4_name',
                'owner4_firstname', 'owner4_lastname', 'owner4_mobile', 'owner4_email',
                'owner4_abn', 'owner4_acn',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_enquiry_form_settings', function (Blueprint $table) {
            $table->id();
            $table->string('form_key')->unique();
            $table->text('standard_message');
            $table->text('temporary_message')->nullable();
            $table->dateTime('temporary_start_at')->nullable();
            $table->dateTime('temporary_end_at')->nullable();
            $table->timestamps();
        });

        $now = now();
        $holidayMessage = 'Your form has been submitted successfully. Thank you. Our normal process is for a member of the Cape Cod team to contact you within 2-3 working days. However, due to the Construction industry holiday period, please note that contact may not occur until the week commencing Monday 18 January 2027. We apologise for any inconvenience';

        DB::table('website_enquiry_form_settings')->insert([
            [
                'form_key' => 'request_designer_visit',
                'standard_message' => 'Thank you for your enquiry. We will be in touch shortly.',
                'temporary_message' => $holidayMessage,
                'temporary_start_at' => '2026-12-11 00:00:00',
                'temporary_end_at' => '2027-01-18 00:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'form_key' => 'request_fixed_price_quotation',
                'standard_message' => 'Thank you for your fixed price quotation request. We will be in touch shortly.',
                'temporary_message' => $holidayMessage,
                'temporary_start_at' => '2026-12-11 00:00:00',
                'temporary_end_at' => '2027-01-18 00:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('website_enquiry_form_settings');
    }
};

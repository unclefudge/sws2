<?php

namespace App\Models\Misc;

use Illuminate\Database\Eloquent\Model;

class WebsiteEnquiryFormSetting extends Model
{
    protected $table = 'website_enquiry_form_settings';
    protected $fillable = ['form_key', 'standard_message', 'temporary_message', 'temporary_start_at', 'temporary_end_at',];
    protected $casts = ['temporary_start_at' => 'datetime', 'temporary_end_at' => 'datetime',];

    /**
     * Return the configured success message, using the standard message
     * whenever the temporary message is not currently scheduled.
     */
    public static function messageFor(string $formKey, string $default): string
    {
        $setting = static::where('form_key', $formKey)->first();

        if (!$setting) {
            return $default;
        }

        $now = now();
        $temporaryMessageIsActive = $setting->temporary_message
            && $setting->temporary_start_at
            && $setting->temporary_end_at
            && $now->greaterThanOrEqualTo($setting->temporary_start_at)
            && $now->lessThan($setting->temporary_end_at);

        return $temporaryMessageIsActive ? $setting->temporary_message : ($setting->standard_message ?: $default);
    }
}

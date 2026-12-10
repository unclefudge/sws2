<?php

namespace App\Models\Site;

use App\Services\FileBank;
use Illuminate\Database\Eloquent\Model;

class SiteContract extends Model
{

    protected $table = 'site_contracts';
    protected $fillable = [
        'site_id', 'owner1_type', 'owner1_organisation', 'owner1_title', 'owner1_name', 'owner1_firstname', 'owner1_lastname', 'owner1_mobile', 'owner1_email', 'owner1_abn', 'owner1_acn',
        'owner2_type', 'owner2_organisation', 'owner2_title', 'owner2_name', 'owner2_firstname', 'owner2_lastname', 'owner2_mobile', 'owner2_email', 'owner2_abn', 'owner2_acn',
        'owner3_type', 'owner3_organisation', 'owner3_title', 'owner3_name', 'owner3_firstname', 'owner3_lastname', 'owner3_mobile', 'owner3_email', 'owner3_abn', 'owner3_acn',
        'owner4_type', 'owner4_organisation', 'owner4_title', 'owner4_name', 'owner4_firstname', 'owner4_lastname', 'owner4_mobile', 'owner4_email', 'owner4_abn', 'owner4_acn',
        'owner_address', 'owner_suburb', 'owner_state', 'owner_postcode', 'contract_price', 'contract_net', 'contract_gst', 'deposit',
        'land_lot', 'land_dp', 'land_title', 'land_address', 'land_suburb', 'land_state', 'land_postcode', 'stages',
        'building_period', 'initial_period', 'warranty_amount', 'special_conditions', 'special_conditions_full', 'hia_contract_id', 'hia_template_id', 'hia_pdf', 'hia_xml', 'status', 'notes'];
    protected $casts = ['stages' => 'array'];

    public function site()
    {
        return $this->belongsTo('App\Models\Site\Site', 'site_id');
    }


    public function getAttachmentUrlAttribute(): string
    {
        if (!$this->attachment)
            return '';

        return FileBank::url("site/{$this->site_id}/docs/{$this->attachment}");
    }


    /**
     * Get the owner of record   (getter)
     *
     * @return string;
     */
    public function getOwnedByAttribute()
    {
        return $this->site->company;
    }
}

<?php

// Defines the persisted business summary. Google remains the source for the detailed profile.

namespace App\Models;

use CodeIgniter\Model;

class BusinessModel extends Model
{
    protected $table            = 'businesses';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'google_account_id',
        'google_location_id',
        'location_name',
        'primary_category',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
        'phone_number',
        'website_url',
        'regular_hours',
        'profile_description',
        'sync_status',
        'last_sync_at',
        'sync_error',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validation
    protected $validationRules = [
        'google_account_id'  => 'required|is_natural_no_zero',
        'google_location_id' => 'required|max_length[128]',
        'location_name'      => 'required|max_length[255]',
        'sync_status'        => 'in_list[synced,pending,error]',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class PostDestinationModel extends Model
{
    protected $table            = 'post_destinations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'post_id',
        'business_id',
        'google_post_id',
        'status',
        'error_message',
        'published_at',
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
        'post_id'     => 'required|is_natural_no_zero',
        'business_id' => 'required|is_natural_no_zero',
        'status'      => 'in_list[pending,published,failed]',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;
}

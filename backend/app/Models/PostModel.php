<?php

namespace App\Models;

use CodeIgniter\Model;

class PostModel extends Model
{
    protected $table            = 'posts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'summary',
        'call_to_action_type',
        'call_to_action_url',
        'media_type',
        'media_url',
        'scheduled_at',
        'status',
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
        'summary'    => 'required|min_length[5]',
        'media_type' => 'in_list[NONE,PHOTO,VIDEO]',
        'status'     => 'in_list[draft,scheduled,publishing,published,failed,cancelled]',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;
}

<?php

// Persists encrypted Google credentials and the workspace owner for each authorized connection.

namespace App\Models;

use CodeIgniter\Model;

class GoogleAccountModel extends Model
{
    protected $table            = 'google_accounts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'google_account_id',
        'owner_sub',
        'email',
        'name',
        'avatar_url',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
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
        'google_account_id' => 'required|max_length[128]',
        'email'             => 'required|valid_email|max_length[255]',
        'access_token'      => 'required',
        'status'            => 'permit_empty|in_list[active,expired,revoked]',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;
}


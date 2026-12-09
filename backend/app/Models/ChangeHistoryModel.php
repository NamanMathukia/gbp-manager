<?php

// Records audit values and holds the status of Google-confirmed profile changes.

namespace App\Models;

use CodeIgniter\Model;

class ChangeHistoryModel extends Model
{
    protected $table            = 'change_history';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'business_id',
        'google_account_id',
        'action_type',
        'entity_type',
        'entity_id',
        'field_name',
        'previous_value',
        'new_value',
        'status',
        'error_details',
        'google_confirmation',
        'confirmed_at',
        'created_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    // Dates
    protected $useTimestamps = false; // Manually stamped in created_at

    // Validation
    protected $validationRules = [
        'action_type' => 'required|max_length[64]',
        'entity_type' => 'required|max_length[64]',
        'status'      => 'in_list[success,failed,pending]',
        'created_at'  => 'required',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Record an audit trail log entry.
     */
    public function record(array $entry): bool
    {
        if (empty($entry['created_at'])) {
            $entry['created_at'] = gmdate('Y-m-d H:i:s');
        }

        // Sanitize foreign keys to avoid MySQL FK constraint violations
        if (empty($entry['google_account_id']) || !is_numeric($entry['google_account_id']) || (int) $entry['google_account_id'] <= 0) {
            $entry['google_account_id'] = null;
        } else {
            $entry['google_account_id'] = (int) $entry['google_account_id'];
        }

        if (empty($entry['business_id']) || !is_numeric($entry['business_id']) || (int) $entry['business_id'] <= 0) {
            $entry['business_id'] = null;
        } else {
            $entry['business_id'] = (int) $entry['business_id'];
        }

        return (bool) $this->insert($entry);
    }
}

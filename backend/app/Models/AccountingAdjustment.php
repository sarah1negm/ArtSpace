<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingAdjustment extends Model
{
    use HasUuids;

    protected $fillable = ['staff_member_id', 'kind', 'label', 'amount_minor'];

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(AccountingStaffMember::class, 'staff_member_id');
    }
}

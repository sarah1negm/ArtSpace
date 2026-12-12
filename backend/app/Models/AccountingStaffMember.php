<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingStaffMember extends Model
{
    use HasUuids;

    protected $table = 'accounting_staff';
    protected $fillable = ['name', 'staff_role', 'title', 'base_salary_minor'];

    public function adjustments(): HasMany
    {
        return $this->hasMany(AccountingAdjustment::class, 'staff_member_id');
    }
}

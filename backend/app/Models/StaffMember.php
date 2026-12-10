<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffMember extends Model
{
    protected $fillable = ['name', 'role', 'title', 'base_salary_minor'];

    public function adjustments(): HasMany
    {
        return $this->hasMany(StaffAdjustment::class)->orderBy('id');
    }

    /** Net salary in piasters: base + allowances - deductions. Needs the adjustments loaded. */
    public function netMinor(): int
    {
        return $this->base_salary_minor
            + $this->adjustments->where('kind', 'allowance')->sum('amount_minor')
            - $this->adjustments->where('kind', 'deduction')->sum('amount_minor');
    }
}

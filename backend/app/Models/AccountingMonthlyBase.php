<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountingMonthlyBase extends Model
{
    protected $primaryKey = 'month';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = ['month', 'tuition_minor', 'studio_minor', 'gallery_gross_minor', 'operating_minor'];
}

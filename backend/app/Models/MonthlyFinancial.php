<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyFinancial extends Model
{
    protected $fillable = ['month', 'tuition_minor', 'studio_minor', 'operating_minor'];
}

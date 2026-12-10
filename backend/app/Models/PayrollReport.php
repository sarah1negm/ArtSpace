<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollReport extends Model
{
    protected $fillable = ['month', 'generated_on', 'generated_by', 'report'];

    protected function casts(): array
    {
        return ['report' => 'array'];
    }
}

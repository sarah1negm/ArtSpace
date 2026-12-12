<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    protected $fillable = ['department', 'month', 'type', 'label', 'amount_minor'];
}

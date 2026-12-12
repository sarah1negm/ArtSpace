<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AccountingLedgerEntry extends Model
{
    use HasUuids;

    protected $fillable = ['month', 'type', 'label', 'amount_minor'];
}

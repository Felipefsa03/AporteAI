<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Prospect extends Model
{
    use SoftDeletes;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'phone_e164',
        'display_name',
        'funnel_status',
        'interest_note',
        'source',
        'converted_investor_id',
        'first_contact_at',
        'last_contact_at',
        'opted_out_at',
    ];

    protected $casts = [
        'first_contact_at' => 'immutable_datetime',
        'last_contact_at' => 'immutable_datetime',
        'opted_out_at' => 'immutable_datetime',
    ];
}

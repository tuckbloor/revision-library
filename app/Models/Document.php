<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $casts = [
        'temporary' => 'boolean',
        'restricted' => 'boolean',
        'deleted' => 'boolean',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaptureIndicateur extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['valeur' => 'float'];
}

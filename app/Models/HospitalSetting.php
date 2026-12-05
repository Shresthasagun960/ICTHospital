<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HospitalSetting extends Model
{
    protected $table = 'hospital_setting';

    protected $fillable = ['key', 'value', 'updated_by'];
}

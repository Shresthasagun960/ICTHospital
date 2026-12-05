<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    use HasFactory;

    protected $table = 'patient';
    public $timestamps = false;

    protected $fillable = [
        'img_url',
        'name',
        'email',
        'doctor',
        'address',
        'phone',
        'sex',
        'birthdate',
        'age',
        'bloodgroup',
        'ion_user_id',
        'patient_id',
        'add_date',
        'registration_time',
        'how_added',
        'father_name',
        'patient_type_id',
        'cnic',
        'guardian_relation',
        'guardian_mrn',
        'mlc',
        'old_mrn',
        'employee_no',
        'alt_phone',
        'city',
    ];

    public static function nextPatientId(): string
    {
        $highest = static::query()
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(patient_id AS UNSIGNED)) AS n')
            ->value('n');

        return str_pad((string) (((int) $highest) + 1), 6, '0', STR_PAD_LEFT);
    }

    public function account(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PatientAccount::class, 'patient_id');
    }

    public function deposits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PatientDeposit::class, 'patient_id');
    }
}

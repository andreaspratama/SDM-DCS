<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeavePeriod extends Model
{
    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function employeeLeaves(): HasMany
    {
        return $this->hasMany(EmployeeAnnualLeave::class);
    }

    public function specialLeaves(): HasMany
    {
        return $this->hasMany(EmployeeSpecialLeave::class);
    }
}
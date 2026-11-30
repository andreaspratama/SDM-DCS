<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeSpecialLeave extends Model
{
    protected $fillable = [
        'employee_id',
        'leave_period_id',
        'allowance_days',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(LeavePeriod::class, 'leave_period_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(
            SpecialLeaveTransaction::class,
            'employee_special_leave_id'
        );
    }
}

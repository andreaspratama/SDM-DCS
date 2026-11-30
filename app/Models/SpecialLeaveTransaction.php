<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialLeaveTransaction extends Model
{
    public const TYPE_DEBIT = 'debit';

    public const TYPE_CREDIT = 'credit';

    protected $fillable = [
        'employee_special_leave_id',
        'attendance_permission_id',
        'type',
        'days',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
        ];
    }

    public function employeeSpecialLeave(): BelongsTo
    {
        return $this->belongsTo(
            EmployeeSpecialLeave::class,
            'employee_special_leave_id'
        );
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(
            AttendancePermission::class,
            'attendance_permission_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

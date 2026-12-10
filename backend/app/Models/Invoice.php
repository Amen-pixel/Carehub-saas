<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'organization_id',
        'patient_id',
        'appointment_id',
        'created_by',
        'number',
        'issued_at',
        'due_date',
        'total_amount_xof',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'total_amount_xof' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function amountPaidXof(): int
    {
        return (int) $this->payments()
            ->where('status', Payment::STATUS_SUCCESSFUL)
            ->sum('amount_xof');
    }

    public function remainingXof(): int
    {
        return max(0, (int) $this->total_amount_xof - $this->amountPaidXof());
    }

    public function recomputeStatus(): void
    {
        if ($this->status === 'cancelled') {
            return;
        }

        $paid = $this->amountPaidXof();
        $this->status = match (true) {
            $paid >= (int) $this->total_amount_xof => 'paid',
            $paid > 0 => 'partially_paid',
            default => 'issued',
        };
    }
}

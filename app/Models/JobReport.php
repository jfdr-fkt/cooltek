<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table 8.10 job_reports (job report and payment record). */
class JobReport extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'report_id';

    protected $fillable = [
        'booking_id',
        'started_at',
        'finished_at',
        'findings',
        'work_done',
        'assessed_price',
        'payment_method',
        'amount_paid',
        'payment_reference',
    ];

    protected $hidden = ['payment_reference'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'assessed_price' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'payment_reference' => 'encrypted',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }
}

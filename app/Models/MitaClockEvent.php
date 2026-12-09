<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MitaClockEvent extends Model
{
    protected $table = 'mitaclock_events';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'clock_employee_id', 'occurred_at', 'payload', 'registro_hora_id'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}

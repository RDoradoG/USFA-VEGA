<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    protected $table = 'pagos';

    protected $fillable = [
        'monto',
        'numero_factura',
        'idPersona',
        'lead_id',
        'fecha_pago'
    ];

    protected $casts = [
        'fecha_pago' => 'date:d/m/Y'
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}

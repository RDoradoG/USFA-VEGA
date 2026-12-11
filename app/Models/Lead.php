<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Casts\Attribute;

class Lead extends Model
{
    use HasFactory;

    protected $table = 'leads';

    public const STATE_REGISTERED_ID = 6;

    protected $fillable = [
        'nombre',
        'apellidos',
        'codigo_pais',
        'celular',
        'genero',
        'ciudad',
        'sede_id',
        'carrera_simbolo_id',
        'horario_id',
        'estado_id',
        'usuario_id',
        'fuente_id',
        'promocion_id',
        'interes_nivel',
        'fecha_registro',
        'ultimo_contacto',
        'observaciones',
        'id_reserva',
        'semestre'
    ];

    protected $casts = [
        'fecha_registro' => 'datetime',
        'ultimo_contacto' => 'datetime'
    ];

    protected $with = ['estado', 'sede', 'carreraSimbolo', 'asesor'];

    protected $appends = ['full_name', 'carrera_id'];

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn () => trim(implode(' ', array_filter([
                $this->nombre,
                $this->apellidos
            ])))
        );
    }

    // 🔗 Relaciones
    public function asesor()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function promocion()
    {
        return $this->belongsTo(Promocion::class, 'promocion_id');
    }

    public function estado()
    {
        return $this->belongsTo(Estado::class);
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function carreraSimbolo()
    {
        return $this->belongsTo(CarreraSimbolo::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class);
    }

    public function horario()
    {
        return $this->belongsTo(Horario::class);
    }

    public function fuente()
    {
        return $this->belongsTo(Fuente::class);
    }

    public function seguimientos()
    {
        return $this->hasMany(Seguimiento::class);
    }

    public function recordatorios()
    {
        return $this->hasMany(Recordatorio::class);
    }

    public function historyLeads()
    {
        return $this->hasMany(HistoryLead::class);
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class);
    }

    // 🧠 Scopes útiles
    public function scopeSinContacto($query)
    {
        return $query->whereNull('ultimo_contacto');
    }

    public function scopeAsignados($query, $userId)
    {
        return $query->where('usuario_id', $userId);
    }

    // 🧠 Accesor
    public function getTieneContactoAttribute()
    {
        return !is_null($this->ultimo_contacto);
    }

    protected function carreraId(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->carreraSimbolo?->carrera_id
        );
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TarifaFacturacion extends Model
{
    use HasFactory;

    public const MODALIDAD_HORAS_PLANIFICADAS = 'horas_planificadas';
    public const MODALIDAD_HORAS_REALES = 'horas_reales';

    protected $table = 'tarifas_facturacion';

    protected $fillable = [
        'proyecto_id',
        'actividad_id',
        'precio_hora',
        'modalidad',
        'fecha_inicio',
        'fecha_fin',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'precio_hora' => 'decimal:2',
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(Actividad::class, 'actividad_id');
    }

    public static function resolverVigente(
        int $proyectoId,
        int $actividadId,
        string $fecha
    ): ?self {
        return self::query()
            ->where('proyecto_id', $proyectoId)
            ->where('actividad_id', $actividadId)
            ->whereDate('fecha_inicio', '<=', $fecha)
            ->where(function ($query) use ($fecha) {
                $query->whereNull('fecha_fin')
                    ->orWhereDate('fecha_fin', '>=', $fecha);
            })
            ->first();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un passage au garage : ce qui a été fait, à quel kilométrage, pour combien,
 * et quand revenir.
 */
class VehicleMaintenance extends Model
{
    public const TYPES = [
        'oil_change' => 'Vidange',
        'tires' => 'Pneus',
        'brakes' => 'Freins',
        'timing_belt' => 'Courroie de distribution',
        'service' => 'Révision',
        'repair' => 'Réparation',
        'bodywork' => 'Carrosserie',
        'other' => 'Autre',
    ];

    protected $fillable = [
        'vehicle_id', 'type', 'performed_on', 'mileage', 'cost_dzd', 'garage', 'note',
        'next_due_on', 'next_due_mileage', 'created_by',
    ];

    protected function casts(): array
    {
        return ['performed_on' => 'date', 'next_due_on' => 'date'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un papier du véhicule qui expire : assurance, contrôle technique, vignette.
 *
 * Un renouvellement est une NOUVELLE ligne, jamais une modification de
 * l'ancienne : l'historique des polices et de leur coût reste lisible, et le
 * papier en vigueur est simplement le plus récent de son type.
 */
class VehicleDocument extends Model
{
    public const TYPE_INSURANCE = 'insurance';
    public const TYPE_TECHNICAL_INSPECTION = 'technical_inspection';
    public const TYPE_TAX_STICKER = 'tax_sticker';
    public const TYPE_OTHER = 'other';

    public const TYPES = [
        self::TYPE_INSURANCE => 'Assurance',
        self::TYPE_TECHNICAL_INSPECTION => 'Contrôle technique',
        self::TYPE_TAX_STICKER => 'Vignette',
        self::TYPE_OTHER => 'Autre document',
    ];

    protected $fillable = [
        'vehicle_id', 'type', 'provider', 'reference', 'starts_on', 'expires_on',
        'cost_dzd', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'expires_on' => 'date'];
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

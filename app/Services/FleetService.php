<?php

namespace App\Services;

use App\Models\Agency;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleMaintenance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Le tableau de flotte d'une agence (2026-12-01) : où est chaque voiture
 * aujourd'hui, ce qui expire, ce qui doit passer au garage, ce qu'elle
 * rapporte et ce qu'elle coûte.
 *
 * Tout est calculé à la lecture, rien n'est stocké : une alerte enregistrée
 * survivrait au renouvellement qui l'a rendue fausse. Une flotte d'agence
 * algérienne compte quelques dizaines de voitures — trois requêtes chargent
 * tout, le reste se fait en PHP.
 *
 * Les dates se comparent par `whereDate` : SQLite (la base des tests) range
 * une colonne `date` sous la forme « 2026-12-01 00:00:00 », qu'une comparaison
 * de texte avec « 2026-12-01 » place APRÈS le jour lui-même. Une location qui
 * commençait aujourd'hui disparaissait du tableau.
 */
class FleetService
{
    /** Un papier ou un entretien qui tombe dans ce délai passe en alerte. */
    public const ALERT_DAYS = 30;

    /** Une vidange à moins de ce nombre de kilomètres passe en alerte. */
    public const ALERT_KM = 1000;

    /** Statuts d'une réservation qui occupent réellement la voiture. */
    private const OCCUPYING = [
        Booking::STATUS_CONFIRMED,
        Booking::STATUS_IN_PROGRESS,
        Booking::STATUS_COMPLETED,
    ];

    /** @return array<string, mixed> */
    public function overview(Agency $agency): array
    {
        $today = Carbon::today();
        $vehicles = $this->vehicles($agency);
        $ids = $vehicles->pluck('id');

        // Une fenêtre de trente jours en arrière couvre l'occupation ; les
        // locations en cours ou à venir aujourd'hui y sont aussi.
        $from = $today->copy()->subDays(29);
        $bookings = Booking::whereIn('vehicle_id', $ids)
            ->whereIn('status', self::OCCUPYING)
            ->whereDate('end_date', '>=', $from->toDateString())
            ->whereDate('start_date', '<=', $today->toDateString())
            ->get();

        // Les retours en retard : une location partie qui aurait dû rentrer.
        // Elle peut avoir commencé avant la fenêtre, d'où une requête à part.
        $late = Booking::whereIn('vehicle_id', $ids)
            ->where('status', Booking::STATUS_IN_PROGRESS)
            ->whereDate('end_date', '<', $today->toDateString())
            ->get();
        $bookings = $bookings->concat($late)->unique('id');

        $blocks = AvailabilityBlock::whereIn('vehicle_id', $ids)
            ->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())
            ->get();

        $rows = $vehicles->map(function (Vehicle $vehicle) use ($bookings, $blocks, $today, $from) {
            $own = $bookings->where('vehicle_id', $vehicle->id);

            return [
                'id' => $vehicle->id,
                'title' => $vehicle->title(),
                'plate_number' => $vehicle->plate_number,
                'current_mileage' => $vehicle->current_mileage,
                'listing_status' => $vehicle->status,
                'state' => $this->state($own, $blocks->where('vehicle_id', $vehicle->id), $today),
                'insurance_expires_on' => $this->current($vehicle, VehicleDocument::TYPE_INSURANCE)?->expires_on?->toDateString(),
                'inspection_expires_on' => $this->current($vehicle, VehicleDocument::TYPE_TECHNICAL_INSPECTION)?->expires_on?->toDateString(),
                'next_maintenance' => $this->nextMaintenance($vehicle),
                'occupancy' => $this->occupancy($own, $from, $today),
                'alerts' => $this->alerts($vehicle, $own, $today),
            ];
        })->values();

        $alerts = $rows->flatMap(fn ($row) => collect($row['alerts'])
            ->map(fn ($alert) => $alert + ['vehicle_id' => $row['id'], 'vehicle' => $row['title'], 'plate_number' => $row['plate_number']]))
            // Le plus grave d'abord, puis le plus proche.
            ->sortBy([['level', 'asc'], ['due', 'asc']])
            ->values();

        $states = $rows->countBy(fn ($row) => $row['state']['key']);

        return [
            'kpis' => [
                'vehicles' => $rows->count(),
                'rented' => (int) ($states['rented'] ?? 0) + (int) ($states['late'] ?? 0),
                'available' => (int) ($states['available'] ?? 0),
                'immobilised' => (int) ($states['garage'] ?? 0) + (int) ($states['unavailable'] ?? 0),
                'occupancy' => $rows->count() ? (int) round($rows->avg('occupancy')) : 0,
                'revenue_month' => $this->revenue($agency, $today->copy()->startOfMonth(), $today->copy()->endOfMonth()),
                'costs_month' => $this->costs($ids, $today->copy()->startOfMonth(), $today->copy()->endOfMonth()),
                'danger' => $alerts->where('level', 'danger')->count(),
                'warning' => $alerts->where('level', 'warning')->count(),
                'missing_insurance' => $rows->whereNull('insurance_expires_on')->count(),
            ],
            'vehicles' => $rows,
            'alerts' => $alerts,
            'today' => $this->today($agency, $today),
        ];
    }

    /** @return array<string, mixed> */
    public function sheet(Vehicle $vehicle): array
    {
        $vehicle->loadMissing(['documents', 'maintenances']);
        $today = Carbon::today();
        $from = $today->copy()->subDays(29);

        $bookings = $vehicle->bookings()
            ->whereIn('status', self::OCCUPYING)
            ->latest('start_date')
            ->get();

        $blocks = $vehicle->availabilityBlocks()
            ->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())
            ->get();

        $revenue = (int) $bookings->sum('total_price_dzd');
        $costs = (int) $vehicle->maintenances->sum('cost_dzd') + (int) $vehicle->documents->sum('cost_dzd');

        return [
            'state' => $this->state($bookings, $blocks, $today),
            'alerts' => $this->alerts($vehicle, $bookings, $today),
            'occupancy' => $this->occupancy($bookings, $from, $today),
            'totals' => [
                'revenue' => $revenue,
                'costs' => $costs,
                'net' => $revenue - $costs,
                'rentals' => $bookings->count(),
                'days' => (int) $bookings->sum('total_days'),
            ],
            'documents' => $vehicle->documents->sortByDesc('expires_on')->values()->map(fn (VehicleDocument $d) => [
                'id' => $d->id,
                'type' => $d->type,
                'label' => $d->label(),
                'provider' => $d->provider,
                'reference' => $d->reference,
                'starts_on' => $d->starts_on?->toDateString(),
                'expires_on' => $d->expires_on->toDateString(),
                'cost_dzd' => $d->cost_dzd,
                'note' => $d->note,
                // Seul le plus récent de son type fait foi : les anciens sont
                // l'historique, pas des papiers à renouveler.
                'is_current' => $this->current($vehicle, $d->type)?->id === $d->id,
                'days_left' => (int) $today->diffInDays($d->expires_on, false),
            ]),
            'maintenances' => $vehicle->maintenances->sortByDesc('performed_on')->values()->map(fn (VehicleMaintenance $m) => [
                'id' => $m->id,
                'type' => $m->type,
                'label' => $m->label(),
                'performed_on' => $m->performed_on->toDateString(),
                'mileage' => $m->mileage,
                'cost_dzd' => $m->cost_dzd,
                'garage' => $m->garage,
                'note' => $m->note,
                'next_due_on' => $m->next_due_on?->toDateString(),
                'next_due_mileage' => $m->next_due_mileage,
            ]),
            'bookings' => $bookings->take(20)->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference' => $b->booking_reference,
                'source' => $b->source,
                'status' => $b->status,
                'client_name' => $b->client_name,
                'start_date' => $b->start_date->toDateString(),
                'end_date' => $b->end_date->toDateString(),
                'total_days' => $b->total_days,
                'total_price_dzd' => $b->total_price_dzd,
                'distance' => $b->start_mileage !== null && $b->end_mileage !== null
                    ? $b->end_mileage - $b->start_mileage
                    : null,
            ])->values(),
        ];
    }

    /** @return Collection<int, Vehicle> */
    private function vehicles(Agency $agency): Collection
    {
        return $agency->vehicles()
            ->with(['documents', 'maintenances'])
            ->orderBy('brand')
            ->orderBy('model')
            ->get();
    }

    /**
     * Où est la voiture aujourd'hui. Une location en cours prime sur tout ;
     * une location confirmée qui commence aujourd'hui (ou devait commencer)
     * attend son départ ; un blocage manuel l'immobilise.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, AvailabilityBlock>  $blocks
     * @return array{key: string, label: string, booking_id: int|null}
     */
    private function state(Collection $bookings, Collection $blocks, Carbon $today): array
    {
        $running = $bookings->first(fn (Booking $b) => $b->status === Booking::STATUS_IN_PROGRESS);
        if ($running) {
            return $running->end_date->lt($today)
                ? ['key' => 'late', 'label' => 'Retour en retard', 'booking_id' => $running->id]
                : ['key' => 'rented', 'label' => 'En location', 'booking_id' => $running->id];
        }

        $due = $bookings->first(fn (Booking $b) => $b->status === Booking::STATUS_CONFIRMED
            && $b->start_date->lte($today) && $b->end_date->gte($today));
        if ($due) {
            return ['key' => 'departing', 'label' => 'Départ prévu', 'booking_id' => $due->id];
        }

        $block = $blocks->first();
        if ($block) {
            return $block->reason === AvailabilityBlock::REASON_MAINTENANCE
                ? ['key' => 'garage', 'label' => 'Au garage', 'booking_id' => null]
                : ['key' => 'unavailable', 'label' => 'Indisponible', 'booking_id' => null];
        }

        return ['key' => 'available', 'label' => 'Disponible', 'booking_id' => null];
    }

    private function current(Vehicle $vehicle, string $type): ?VehicleDocument
    {
        return $vehicle->documents
            ->where('type', $type)
            ->sortByDesc(fn (VehicleDocument $d) => $d->expires_on->toDateString().'-'.str_pad((string) $d->id, 10, '0', STR_PAD_LEFT))
            ->first();
    }

    /**
     * Le dernier entretien de chaque type porte la prochaine échéance : une
     * vidange faite le mois dernier remplace celle de l'an passé.
     *
     * @return Collection<int, VehicleMaintenance>
     */
    private function latestMaintenances(Vehicle $vehicle): Collection
    {
        return $vehicle->maintenances
            ->sortByDesc(fn (VehicleMaintenance $m) => $m->performed_on->toDateString().'-'.str_pad((string) $m->id, 10, '0', STR_PAD_LEFT))
            ->unique('type')
            ->values();
    }

    /** @return array{label: string, due_on: string|null, due_mileage: int|null}|null */
    private function nextMaintenance(Vehicle $vehicle): ?array
    {
        $next = $this->latestMaintenances($vehicle)
            ->filter(fn (VehicleMaintenance $m) => $m->next_due_on || $m->next_due_mileage)
            ->sortBy(fn (VehicleMaintenance $m) => $m->next_due_on?->toDateString() ?? '9999-12-31')
            ->first();

        return $next ? [
            'label' => $next->label(),
            'due_on' => $next->next_due_on?->toDateString(),
            'due_mileage' => $next->next_due_mileage,
        ] : null;
    }

    /**
     * Les alertes d'une voiture : `danger` pour ce qui est dépassé (rouler
     * sans assurance, c'est rouler hors la loi), `warning` pour ce qui tombe
     * dans les trente jours ou les mille kilomètres.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, array{level: string, kind: string, message: string, due: string}>
     */
    private function alerts(Vehicle $vehicle, Collection $bookings, Carbon $today): array
    {
        $alerts = [];

        foreach (array_keys(VehicleDocument::TYPES) as $type) {
            $doc = $this->current($vehicle, $type);
            if (! $doc) {
                continue;
            }

            $days = (int) $today->diffInDays($doc->expires_on, false);
            $date = $doc->expires_on->format('d/m/Y');

            if ($days < 0) {
                $alerts[] = ['level' => 'danger', 'kind' => 'document',
                    'message' => "{$doc->label()} expirée depuis le {$date}", 'due' => $doc->expires_on->toDateString()];
            } elseif ($days <= self::ALERT_DAYS) {
                $alerts[] = ['level' => 'warning', 'kind' => 'document',
                    'message' => "{$doc->label()} expire le {$date} (".$this->inDays($days).')', 'due' => $doc->expires_on->toDateString()];
            }
        }

        foreach ($this->latestMaintenances($vehicle) as $m) {
            if ($m->next_due_on) {
                $days = (int) $today->diffInDays($m->next_due_on, false);
                $date = $m->next_due_on->format('d/m/Y');

                if ($days < 0) {
                    $alerts[] = ['level' => 'danger', 'kind' => 'maintenance',
                        'message' => "{$m->label()} en retard depuis le {$date}", 'due' => $m->next_due_on->toDateString()];
                } elseif ($days <= self::ALERT_DAYS) {
                    $alerts[] = ['level' => 'warning', 'kind' => 'maintenance',
                        'message' => "{$m->label()} à faire le {$date} (".$this->inDays($days).')', 'due' => $m->next_due_on->toDateString()];
                }
            }

            if ($m->next_due_mileage && $vehicle->current_mileage !== null) {
                $left = $m->next_due_mileage - $vehicle->current_mileage;
                $km = number_format($m->next_due_mileage, 0, ',', ' ');

                if ($left <= 0) {
                    $alerts[] = ['level' => 'danger', 'kind' => 'maintenance',
                        'message' => "{$m->label()} dépassée : prévue à {$km} km", 'due' => $today->toDateString()];
                } elseif ($left <= self::ALERT_KM) {
                    $alerts[] = ['level' => 'warning', 'kind' => 'maintenance',
                        'message' => "{$m->label()} dans ".number_format($left, 0, ',', ' ')." km (à {$km} km)", 'due' => $today->toDateString()];
                }
            }
        }

        $late = $bookings->first(fn (Booking $b) => $b->status === Booking::STATUS_IN_PROGRESS && $b->end_date->lt($today));
        if ($late) {
            $alerts[] = ['level' => 'danger', 'kind' => 'rental',
                'message' => "Retour attendu le {$late->end_date->format('d/m/Y')} ({$late->client_name}, {$late->client_phone})",
                'due' => $late->end_date->toDateString()];
        }

        return $alerts;
    }

    /**
     * Part des trente derniers jours où la voiture était louée, en pour cent.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    private function occupancy(Collection $bookings, Carbon $from, Carbon $to): int
    {
        $days = [];

        foreach ($bookings as $b) {
            $start = $b->start_date->max($from);
            $end = $b->end_date->min($to);

            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $days[$d->toDateString()] = true;
            }
        }

        return (int) round(count($days) * 100 / ($from->diffInDays($to) + 1));
    }

    /**
     * Le chiffre du mois : toutes les locations engagées qui commencent ce
     * mois-ci, celles du site comme celles du comptoir.
     */
    private function revenue(Agency $agency, Carbon $from, Carbon $to): int
    {
        return (int) $agency->bookings()
            ->whereIn('status', self::OCCUPYING)
            ->whereDate('start_date', '>=', $from->toDateString())
            ->whereDate('start_date', '<=', $to->toDateString())
            ->sum('total_price_dzd');
    }

    /**
     * Les dépenses du mois : entretiens faits et papiers pris ce mois-ci. Un
     * papier sans date de début compte au jour où il a été saisi.
     *
     * @param  Collection<int, int>  $ids
     */
    private function costs(Collection $ids, Carbon $from, Carbon $to): int
    {
        $maintenance = VehicleMaintenance::whereIn('vehicle_id', $ids)
            ->whereDate('performed_on', '>=', $from->toDateString())
            ->whereDate('performed_on', '<=', $to->toDateString())
            ->sum('cost_dzd');

        $documents = VehicleDocument::whereIn('vehicle_id', $ids)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereDate('starts_on', '>=', $from->toDateString())->whereDate('starts_on', '<=', $to->toDateString()))
                ->orWhere(fn ($q) => $q->whereNull('starts_on')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])))
            ->sum('cost_dzd');

        return (int) $maintenance + (int) $documents;
    }

    /**
     * Les départs et retours du jour, retards compris : c'est la liste que le
     * gérant ouvre le matin.
     *
     * @return array{departures: array<int, mixed>, returns: array<int, mixed>}
     */
    private function today(Agency $agency, Carbon $today): array
    {
        $map = fn (Booking $b) => [
            'id' => $b->id,
            'reference' => $b->booking_reference,
            'source' => $b->source,
            'vehicle' => $b->vehicle?->title(),
            'plate_number' => $b->vehicle?->plate_number,
            'client_name' => $b->client_name,
            'client_phone' => $b->client_phone,
            'start_date' => $b->start_date->toDateString(),
            'end_date' => $b->end_date->toDateString(),
            'current_mileage' => $b->vehicle?->current_mileage,
            'late' => $b->status === Booking::STATUS_CONFIRMED
                ? $b->start_date->lt($today)
                : $b->end_date->lt($today),
        ];

        return [
            'departures' => $agency->bookings()
                ->with('vehicle:id,brand,model,year,plate_number,current_mileage')
                ->where('status', Booking::STATUS_CONFIRMED)
                ->whereDate('start_date', '<=', $today->toDateString())
                ->whereDate('end_date', '>=', $today->toDateString())
                ->orderBy('start_date')
                ->get()->map($map)->values()->all(),
            'returns' => $agency->bookings()
                ->with('vehicle:id,brand,model,year,plate_number,current_mileage')
                ->where('status', Booking::STATUS_IN_PROGRESS)
                ->whereDate('end_date', '<=', $today->toDateString())
                ->orderBy('end_date')
                ->get()->map($map)->values()->all(),
        ];
    }

    private function inDays(int $days): string
    {
        return match (true) {
            $days === 0 => 'aujourd’hui',
            $days === 1 => 'demain',
            default => "dans {$days} jours",
        };
    }
}

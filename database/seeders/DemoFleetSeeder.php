<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\BookingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * La flotte de démonstration (2026-12-01) : immatriculations, compteurs,
 * papiers et entretiens pour les agences approuvées.
 *
 * Volontairement imparfaite : une assurance expirée, un contrôle technique qui
 * tombe dans quinze jours, une vidange proche. Un tableau sans alerte ne
 * montrerait pas à quoi il sert.
 *
 * Ne touche qu'aux voitures qui n'ont encore aucun papier : relancé, il ne
 * double rien, et il n'écrase jamais ce qu'une vraie agence a saisi.
 */
class DemoFleetSeeder extends Seeder
{
    private const INSURERS = ['SAA', 'CAAT', 'CAAR', 'Alliance Assurances', 'AXA Algérie'];

    public function run(): void
    {
        $today = Carbon::today();

        Agency::where('status', Agency::STATUS_APPROVED)->with('vehicles')->get()
            ->each(function (Agency $agency) use ($today) {
                foreach ($agency->vehicles->values() as $i => $vehicle) {
                    if ($vehicle->documents()->exists()) {
                        continue;
                    }

                    $this->equip($vehicle, $i, $today);
                }

                $this->counterRental($agency, $today);
            });
    }

    private function equip(Vehicle $vehicle, int $i, Carbon $today): void
    {
        $wilaya = str_pad((string) ($vehicle->pickup_wilaya_id ?? 16), 2, '0', STR_PAD_LEFT);
        $mileage = 18000 + ($vehicle->id * 7919) % 90000;

        $vehicle->forceFill([
            'plate_number' => sprintf('%05d %d%02d %s', 10000 + ($vehicle->id * 3571) % 89999,
                substr((string) $vehicle->year, 0, 1) === '2' ? 1 : 0, $vehicle->year % 100, $wilaya),
            'current_mileage' => $mileage,
        ])->save();

        // Une échéance par voiture, étalée : la première est déjà dépassée,
        // la deuxième tombe ce mois-ci, les autres plus tard.
        $insuranceEnd = match ($i) {
            0 => $today->copy()->subDays(4),
            1 => $today->copy()->addDays(12),
            default => $today->copy()->addDays(40 + $i * 23),
        };

        $vehicle->documents()->create([
            'type' => 'insurance',
            'provider' => self::INSURERS[$vehicle->id % count(self::INSURERS)],
            'reference' => 'POL-'.(400000 + $vehicle->id * 37),
            'starts_on' => $insuranceEnd->copy()->subYear(),
            'expires_on' => $insuranceEnd,
            'cost_dzd' => 38000 + ($vehicle->id % 5) * 4500,
        ]);

        $vehicle->documents()->create([
            'type' => 'technical_inspection',
            'provider' => 'Centre de contrôle technique',
            'starts_on' => $today->copy()->subMonths(10),
            'expires_on' => $i === 2 ? $today->copy()->addDays(15) : $today->copy()->addMonths(2 + $i),
            'cost_dzd' => 2500,
        ]);

        $vehicle->documents()->create([
            'type' => 'tax_sticker',
            'starts_on' => $today->copy()->startOfYear(),
            // La vignette court jusqu'à la fin mars suivante.
            'expires_on' => Carbon::create($today->month >= 4 ? $today->year + 1 : $today->year, 3, 31),
            'cost_dzd' => 3000,
        ]);

        // La dernière vidange : une voiture approche de la suivante.
        $last = $mileage - ($i === 1 ? 9400 : 3000 + ($i * 1300) % 5000);
        $vehicle->maintenances()->create([
            'type' => 'oil_change',
            'performed_on' => $today->copy()->subMonths(4),
            'mileage' => $last,
            'cost_dzd' => 6500,
            'garage' => 'Garage du centre',
            'next_due_on' => $today->copy()->addMonths(8),
            'next_due_mileage' => $last + 10000,
        ]);

        if ($i % 2 === 0) {
            $vehicle->maintenances()->create([
                'type' => 'tires',
                'performed_on' => $today->copy()->subMonths(7),
                'mileage' => $last - 6000,
                'cost_dzd' => 48000,
                'garage' => 'Pneus Service',
            ]);
        }
    }

    /** Une location au comptoir en cours, sur une voiture libre aujourd'hui. */
    private function counterRental(Agency $agency, Carbon $today): void
    {
        if ($agency->bookings()->where('source', Booking::SOURCE_COUNTER)->exists()) {
            return;
        }

        $service = app(BookingService::class);

        foreach ($agency->vehicles()->orderByDesc('id')->get() as $vehicle) {
            try {
                $service->recordCounterRental($vehicle, [
                    'start_date' => $today->toDateString(),
                    'end_date' => $today->copy()->addDays(3)->toDateString(),
                    'client_name' => 'Mourad Ait Ali',
                    'client_phone' => '0661 22 33 44',
                    'total_price_dzd' => 18000,
                    'deposit_dzd' => 30000,
                    'depart_now' => true,
                    'start_mileage' => $vehicle->current_mileage,
                    'note' => 'Plein fait, sans rayure.',
                ]);

                return;
            } catch (\RuntimeException) {
                // Voiture déjà prise aujourd'hui : on essaie la suivante.
            }
        }
    }
}

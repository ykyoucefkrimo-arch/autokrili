<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleMaintenance;
use App\Services\BookingService;
use App\Services\FleetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Gestion de flotte (2026-12-01) : le tableau du matin, la fiche de chaque
 * voiture, et la location saisie au comptoir.
 *
 * Les annonces restent dans « Mes véhicules » : ici on parle de la voiture
 * elle-même — où elle est, ce qu'elle coûte, ce qui expire —, qu'elle soit en
 * ligne ou non.
 */
class FleetController extends Controller
{
    public function __construct(
        private readonly FleetService $fleet,
        private readonly BookingService $bookings,
    ) {
    }

    public function index(Request $request): Response
    {
        $agency = $request->user()->activeAgency();

        return Inertia::render('Agency/Fleet/Index', $this->fleet->overview($agency) + [
            'canWrite' => ! $agency->isSuspended(),
            'deposit' => (int) $agency->default_deposit_dzd,
            // Le tarif journalier de chaque voiture pré-remplit le prix au
            // comptoir ; l'agence le modifie si elle a négocié.
            'dailyPrices' => $agency->vehicles()
                ->join('pricing_rules', 'pricing_rules.vehicle_id', '=', 'vehicles.id')
                ->where('pricing_rules.duration_type', 'daily')
                ->pluck('pricing_rules.price_dzd', 'vehicles.id'),
        ]);
    }

    public function show(Vehicle $vehicle): Response
    {
        $this->authorize('view', $vehicle);

        return Inertia::render('Agency/Fleet/Show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'title' => $vehicle->title(),
                'plate_number' => $vehicle->plate_number,
                'current_mileage' => $vehicle->current_mileage,
                'fuel' => $vehicle->fuel,
                'transmission' => $vehicle->transmission,
                'listing_status' => $vehicle->status,
            ],
            'documentTypes' => VehicleDocument::TYPES,
            'maintenanceTypes' => VehicleMaintenance::TYPES,
            'canWrite' => ! $vehicle->agency->isSuspended(),
        ] + $this->fleet->sheet($vehicle));
    }

    /** Immatriculation et compteur, corrigés à la main. */
    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);

        $data = $request->validate([
            'plate_number' => ['nullable', 'string', 'max:20'],
            'current_mileage' => ['nullable', 'integer', 'min:0', 'max:2000000'],
        ], [], ['plate_number' => 'immatriculation', 'current_mileage' => 'kilométrage']);

        // Ici le compteur peut baisser : c'est la correction volontaire d'une
        // faute de saisie, pas un relevé.
        $vehicle->forceFill([
            'plate_number' => isset($data['plate_number']) ? mb_strtoupper(trim($data['plate_number'])) : null,
            'current_mileage' => $data['current_mileage'] ?? null,
        ])->save();

        return back()->with('success', 'Véhicule mis à jour.');
    }

    public function storeRental(Request $request): RedirectResponse
    {
        $agency = $request->user()->activeAgency();

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')
                ->where('agency_id', $agency->id)->whereNull('deleted_at')],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', 'before:+1 year'],
            'client_name' => ['required', 'string', 'max:150'],
            'client_phone' => ['required', 'string', 'max:20', 'regex:/^(\+213[\s.-]?[5-7]|0[5-7])([\s.-]?\d{2}){4}$/'],
            'driver_license_number' => ['nullable', 'string', 'max:50'],
            'total_price_dzd' => ['required', 'integer', 'min:0', 'max:100000000'],
            'deposit_dzd' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'depart_now' => ['boolean'],
            'start_mileage' => ['nullable', 'integer', 'min:0', 'max:2000000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'vehicle_id.exists' => 'Ce véhicule n’appartient pas à votre agence.',
            'start_date.after_or_equal' => 'La date de départ ne peut pas être dans le passé.',
            'client_phone.regex' => 'Le téléphone doit être au format 05 55 12 34 56.',
        ], [
            'start_date' => 'date de départ', 'end_date' => 'date de retour',
            'client_name' => 'nom du client', 'client_phone' => 'téléphone',
            'total_price_dzd' => 'prix', 'deposit_dzd' => 'caution',
        ]);

        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        $this->authorize('update', $vehicle);

        try {
            $booking = $this->bookings->recordCounterRental($vehicle, $data);
        } catch (RuntimeException $e) {
            return back()->withErrors(['rental' => $e->getMessage()]);
        }

        return back()->with('success', "Location {$booking->booking_reference} enregistrée pour {$booking->client_name}.");
    }
}

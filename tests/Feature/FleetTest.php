<?php

use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Plan;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleMaintenance;
use App\Services\BookingService;
use App\Services\FleetService;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->seed(Database\Seeders\WilayaSeeder::class);
    $this->seed(Database\Seeders\PlanSeeder::class);

    $this->agency = agencyOn(Plan::GOLD);
    $this->agency->update(['buffer_hours' => 0]);
    $this->vehicle = readyVehicle($this->agency, Vehicle::STATUS_PUBLISHED);
    $this->vehicle->update(['plate_number' => '12345 123 16', 'current_mileage' => 40000]);
});

function counterPayload(Vehicle $vehicle, array $overrides = []): array
{
    return array_merge([
        'vehicle_id' => $vehicle->id,
        'start_date' => now()->addDays(2)->toDateString(),
        'end_date' => now()->addDays(4)->toDateString(),
        'client_name' => 'Karim Bensalem',
        'client_phone' => '0661223344',
        'total_price_dzd' => 12000,
        'deposit_dzd' => 30000,
        'depart_now' => false,
    ], $overrides);
}

function overviewOf($agency): array
{
    return app(FleetService::class)->overview($agency->fresh());
}

/* --- Accès --------------------------------------------------------------- */

it('ouvre le tableau de flotte à l’agence', function () {
    actingAs($this->agency->user)
        ->get(route('agency.fleet.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Agency/Fleet/Index')
            ->where('kpis.vehicles', 1)
            ->where('vehicles.0.plate_number', '12345 123 16'));
});

it('cloisonne la flotte entre agences', function () {
    $other = agencyOn(Plan::SILVER, email: 'autre@test.dz');

    actingAs($other->user)->get(route('agency.fleet.show', $this->vehicle))->assertForbidden();
    actingAs($other->user)->post(route('agency.fleet.documents.store', $this->vehicle), [
        'type' => 'insurance', 'expires_on' => now()->addYear()->toDateString(),
    ])->assertForbidden();
    actingAs($other->user)->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle))
        ->assertSessionHasErrors('vehicle_id');

    expect(VehicleDocument::count())->toBe(0)->and(Booking::count())->toBe(0);
});

it('refuse de supprimer le papier d’une autre voiture par son identifiant', function () {
    $mine = readyVehicle($this->agency);
    $doc = $this->vehicle->documents()->create(['type' => 'insurance', 'expires_on' => now()->addYear()]);

    // Le papier appartient à la voiture 1 ; l'adresse le présente sous la voiture 2.
    actingAs($this->agency->user)
        ->delete(route('agency.fleet.documents.destroy', [$mine, $doc]))
        ->assertNotFound();

    expect(VehicleDocument::count())->toBe(1);
});

it('laisse une agence suspendue lire sa flotte sans rien écrire', function () {
    $this->agency->update(['status' => 'suspended']);

    actingAs($this->agency->user)->get(route('agency.fleet.index'))->assertOk();
    actingAs($this->agency->user)->post(route('agency.fleet.maintenances.store', $this->vehicle), [
        'type' => 'oil_change', 'performed_on' => now()->toDateString(),
    ])->assertRedirect(route('agency.pending'));

    expect(VehicleMaintenance::count())->toBe(0);
});

/* --- Alertes ------------------------------------------------------------- */

it('signale une assurance expirée comme urgente et une échéance proche comme à prévoir', function () {
    $this->vehicle->documents()->create(['type' => 'insurance', 'expires_on' => now()->subDays(3)]);
    $this->vehicle->documents()->create(['type' => 'technical_inspection', 'expires_on' => now()->addDays(20)]);
    $this->vehicle->documents()->create(['type' => 'tax_sticker', 'expires_on' => now()->addDays(200)]);

    $alerts = overviewOf($this->agency)['alerts'];

    expect($alerts)->toHaveCount(2)
        ->and($alerts[0]['level'])->toBe('danger')
        ->and($alerts[0]['message'])->toContain('Assurance expirée')
        ->and($alerts[1]['level'])->toBe('warning')
        ->and($alerts[1]['message'])->toContain('Contrôle technique');
});

it('ne retient que le papier le plus récent : un renouvellement éteint l’alerte', function () {
    $this->vehicle->documents()->create(['type' => 'insurance', 'expires_on' => now()->subDays(3)]);
    $this->vehicle->documents()->create(['type' => 'insurance', 'starts_on' => now()->subDays(3), 'expires_on' => now()->addYear()]);

    $overview = overviewOf($this->agency);

    expect($overview['alerts'])->toHaveCount(0)
        ->and($overview['vehicles'][0]['insurance_expires_on'])->toBe(now()->addYear()->toDateString());
});

it('annonce la vidange au kilométrage comme à la date', function () {
    $this->vehicle->maintenances()->create([
        'type' => 'oil_change', 'performed_on' => now()->subMonths(5), 'mileage' => 30500,
        'next_due_mileage' => 40500, 'next_due_on' => now()->addMonths(7),
    ]);

    $alerts = overviewOf($this->agency)['alerts'];
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['level'])->toBe('warning')
        ->and($alerts[0]['message'])->toContain('Vidange dans 500 km');

    $this->vehicle->update(['current_mileage' => 41000]);
    expect(overviewOf($this->agency)['alerts'][0]['level'])->toBe('danger');
});

it('ne garde que le dernier entretien de chaque type', function () {
    $this->vehicle->maintenances()->create([
        'type' => 'oil_change', 'performed_on' => now()->subYear(), 'next_due_on' => now()->subMonth(),
    ]);
    $this->vehicle->maintenances()->create([
        'type' => 'oil_change', 'performed_on' => now()->subWeek(), 'next_due_on' => now()->addYear(),
    ]);

    expect(overviewOf($this->agency)['alerts'])->toHaveCount(0);
});

it('compte les voitures en location, au garage et disponibles', function () {
    $garage = readyVehicle($this->agency);
    readyVehicle($this->agency);
    AvailabilityBlock::create([
        'vehicle_id' => $garage->id, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        'reason' => AvailabilityBlock::REASON_MAINTENANCE,
    ]);
    app(BookingService::class)->recordCounterRental($this->vehicle, counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(), 'depart_now' => true,
    ]));

    $kpis = overviewOf($this->agency)['kpis'];

    expect($kpis['vehicles'])->toBe(3)
        ->and($kpis['rented'])->toBe(1)
        ->and($kpis['immobilised'])->toBe(1)
        ->and($kpis['available'])->toBe(1);
});

it('signale un retour en retard', function () {
    $booking = app(BookingService::class)->recordCounterRental($this->vehicle, counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(), 'depart_now' => true,
    ]));
    $this->travel(2)->days();

    $overview = overviewOf($this->agency);

    expect($overview['vehicles'][0]['state']['key'])->toBe('late')
        ->and($overview['alerts'][0]['kind'])->toBe('rental')
        ->and($overview['today']['returns'][0]['id'])->toBe($booking->id);
});

/* --- Location au comptoir ------------------------------------------------ */

it('enregistre une location au comptoir, confirmée et sans compte client', function () {
    Notification::fake();

    actingAs($this->agency->user)
        ->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle))
        ->assertSessionHasNoErrors();

    $booking = Booking::sole();

    expect($booking->source)->toBe(Booking::SOURCE_COUNTER)
        ->and($booking->status)->toBe(Booking::STATUS_CONFIRMED)
        ->and($booking->client_id)->toBeNull()
        ->and($booking->total_price_dzd)->toBe(12000)
        ->and($booking->total_days)->toBe(3);

    // Personne à prévenir : le client est devant le gérant.
    Notification::assertNothingSent();
});

it('bloque les dates sur le site dès la location au comptoir', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle));

    expect(app(App\Services\AvailabilityService::class)->isAvailable(
        $this->vehicle, now()->addDays(3)->toDateString(), now()->addDays(3)->toDateString()
    ))->toBeFalse();
});

it('refuse une location au comptoir sur des dates déjà prises', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle));

    actingAs($this->agency->user)
        ->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle, ['client_name' => 'Autre']))
        ->assertSessionHasErrors('rental');

    expect(Booking::count())->toBe(1);
});

it('fait partir la voiture aussitôt et relève le compteur', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(), 'depart_now' => true, 'start_mileage' => 40250,
    ]))->assertSessionHasNoErrors();

    expect(Booking::sole()->status)->toBe(Booking::STATUS_IN_PROGRESS)
        ->and($this->vehicle->fresh()->current_mileage)->toBe(40250);
});

it('laisse les locations au comptoir hors des statistiques du site', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.rentals.store'), counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
    ]));

    $stats = app(App\Services\StatsService::class)->forAgency($this->agency->fresh(), 30);

    // Le site n'a rien vendu ; la flotte, elle, a bien encaissé.
    expect($stats['totals']['bookings'])->toBe(0)
        ->and($stats['totals']['revenue'])->toBe(0)
        ->and(overviewOf($this->agency)['kpis']['revenue_month'])->toBe(12000);
});

/* --- Compteur ------------------------------------------------------------ */

it('relève le compteur au retour et refuse un retour plus bas que le départ', function () {
    $booking = app(BookingService::class)->recordCounterRental($this->vehicle, counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(), 'depart_now' => true, 'start_mileage' => 40100,
    ]));

    actingAs($this->agency->user)
        ->post(route('agency.bookings.complete', $booking), ['mileage' => 40000])
        ->assertSessionHasErrors('booking');
    expect($booking->fresh()->status)->toBe(Booking::STATUS_IN_PROGRESS);

    actingAs($this->agency->user)
        ->post(route('agency.bookings.complete', $booking), ['mileage' => 40900])
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->end_mileage)->toBe(40900)
        ->and($this->vehicle->fresh()->current_mileage)->toBe(40900);
});

it('garde les boutons départ et retour sans kilométrage', function () {
    $booking = app(BookingService::class)->recordCounterRental($this->vehicle, counterPayload($this->vehicle, [
        'start_date' => now()->toDateString(),
    ]));

    actingAs($this->agency->user)->post(route('agency.bookings.start', $booking))->assertSessionHasNoErrors();
    actingAs($this->agency->user)->post(route('agency.bookings.complete', $booking))->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe(Booking::STATUS_COMPLETED)
        ->and($this->vehicle->fresh()->current_mileage)->toBe(40000);
});

it('fait avancer le compteur avec l’entretien, jamais reculer', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.maintenances.store', $this->vehicle), [
        'type' => 'oil_change', 'performed_on' => now()->toDateString(), 'mileage' => 41500,
        'cost_dzd' => 6500, 'next_due_mileage' => 51500,
    ])->assertSessionHasNoErrors();
    expect($this->vehicle->fresh()->current_mileage)->toBe(41500);

    actingAs($this->agency->user)->post(route('agency.fleet.maintenances.store', $this->vehicle), [
        'type' => 'tires', 'performed_on' => now()->subYear()->toDateString(), 'mileage' => 20000,
    ])->assertSessionHasNoErrors();
    expect($this->vehicle->fresh()->current_mileage)->toBe(41500);
});

it('refuse un prochain kilométrage qui ne dépasse pas le passage', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.maintenances.store', $this->vehicle), [
        'type' => 'oil_change', 'performed_on' => now()->toDateString(), 'mileage' => 41500, 'next_due_mileage' => 41000,
    ])->assertSessionHasErrors('next_due_mileage');
});

it('accepte un papier sans date de début', function () {
    actingAs($this->agency->user)->post(route('agency.fleet.documents.store', $this->vehicle), [
        'type' => 'insurance', 'provider' => 'SAA', 'expires_on' => now()->addYear()->toDateString(), 'cost_dzd' => 45000,
    ])->assertSessionHasNoErrors();

    expect(VehicleDocument::sole()->provider)->toBe('SAA');
});

it('calcule le résultat d’une voiture : locations moins dépenses', function () {
    app(BookingService::class)->recordCounterRental($this->vehicle, counterPayload($this->vehicle));
    $this->vehicle->maintenances()->create(['type' => 'oil_change', 'performed_on' => now(), 'cost_dzd' => 5000]);
    $this->vehicle->documents()->create(['type' => 'insurance', 'expires_on' => now()->addYear(), 'cost_dzd' => 40000]);

    $totals = app(FleetService::class)->sheet($this->vehicle->fresh())['totals'];

    expect($totals['revenue'])->toBe(12000)
        ->and($totals['costs'])->toBe(45000)
        ->and($totals['net'])->toBe(-33000);
});

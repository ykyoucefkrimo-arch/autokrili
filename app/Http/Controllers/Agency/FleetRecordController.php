<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleMaintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Les papiers et les entretiens d'une voiture de la flotte.
 *
 * Chaque ligne est rattachée à un véhicule ET vérifiée par lui : l'identifiant
 * d'un papier ne suffit pas à le supprimer, il faut qu'il appartienne à une
 * voiture de l'agence connectée.
 */
class FleetRecordController extends Controller
{
    public function storeDocument(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(VehicleDocument::TYPES))],
            'provider' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:80'],
            'starts_on' => ['nullable', 'date'],
            // Comparée au début seulement s'il est donné : sinon Laravel lirait
            // « starts_on » comme une date littérale et refuserait tout.
            'expires_on' => array_filter(['required', 'date', $request->filled('starts_on') ? 'after_or_equal:starts_on' : null]),
            'cost_dzd' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'expires_on.required' => 'La date d’échéance est obligatoire : c’est elle qui déclenche l’alerte.',
            'expires_on.after_or_equal' => 'L’échéance doit suivre la date de début.',
        ], ['provider' => 'assureur ou centre', 'reference' => 'numéro', 'cost_dzd' => 'coût']);

        $vehicle->documents()->create($data + [
            'cost_dzd' => $data['cost_dzd'] ?? 0,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', VehicleDocument::TYPES[$data['type']].' enregistrée.');
    }

    public function destroyDocument(Vehicle $vehicle, VehicleDocument $document): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        abort_unless($document->vehicle_id === $vehicle->id, 404);

        $document->delete();

        return back()->with('success', 'Document supprimé.');
    }

    public function storeMaintenance(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(VehicleMaintenance::TYPES))],
            'performed_on' => ['required', 'date', 'before_or_equal:today'],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:2000000'],
            'cost_dzd' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'garage' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'next_due_on' => ['nullable', 'date', 'after:performed_on'],
            'next_due_mileage' => ['nullable', 'integer', 'min:0', 'max:2000000'],
        ], [
            'performed_on.before_or_equal' => 'Un entretien s’enregistre une fois fait : la date ne peut pas être future.',
            'next_due_on.after' => 'Le prochain passage doit suivre celui-ci.',
        ], ['performed_on' => 'date', 'mileage' => 'kilométrage', 'cost_dzd' => 'coût',
            'next_due_on' => 'prochaine date', 'next_due_mileage' => 'prochain kilométrage']);

        if (isset($data['next_due_mileage'], $data['mileage']) && $data['next_due_mileage'] <= $data['mileage']) {
            throw ValidationException::withMessages([
                'next_due_mileage' => 'Le prochain kilométrage doit dépasser celui du passage.',
            ]);
        }

        DB::transaction(function () use ($vehicle, $data, $request) {
            $vehicle->maintenances()->create($data + [
                'cost_dzd' => $data['cost_dzd'] ?? 0,
                'created_by' => $request->user()->id,
            ]);

            // Le relevé du garage est le plus fiable qu'on aura : il fait
            // avancer le compteur de la voiture.
            $vehicle->recordMileage(isset($data['mileage']) ? (int) $data['mileage'] : null);
        });

        return back()->with('success', VehicleMaintenance::TYPES[$data['type']].' enregistrée.');
    }

    public function destroyMaintenance(Vehicle $vehicle, VehicleMaintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        abort_unless($maintenance->vehicle_id === $vehicle->id, 404);

        $maintenance->delete();

        return back()->with('success', 'Entretien supprimé.');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestion de flotte (2026-12-01) : l'agence suit ses voitures, pas seulement
 * ses annonces.
 *
 * - le véhicule gagne son immatriculation et son kilométrage ;
 * - ses papiers (assurance, contrôle technique, vignette…) ont une échéance ;
 * - ses entretiens gardent leur coût et annoncent le prochain, à une date ou à
 *   un kilométrage ;
 * - une réservation dit d'où elle vient (le site, ou le comptoir de l'agence)
 *   et relève le compteur au départ et au retour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            // Facultative : les annonces existantes n'en ont pas, et l'exiger
            // bloquerait la modification de chacune d'elles.
            $table->string('plate_number', 20)->nullable()->after('year');
            $table->unsignedInteger('current_mileage')->nullable()->after('plate_number');
        });

        Schema::table('bookings', function (Blueprint $table) {
            // platform | counter. Une location saisie au comptoir n'est pas une
            // demande venue du site : les statistiques de la plateforme la
            // laissent de côté, sinon le taux de conversion mentirait.
            $table->string('source', 20)->default('platform')->after('agency_id');
            $table->unsignedInteger('start_mileage')->nullable()->after('completed_at');
            $table->unsignedInteger('end_mileage')->nullable()->after('start_mileage');
        });

        Schema::create('vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            // insurance | technical_inspection | tax_sticker | other — liste
            // fermée : une échéance tapée en texte libre ne se trie pas.
            $table->string('type', 30);
            // L'assureur, le centre de contrôle… et le numéro de police.
            $table->string('provider', 120)->nullable();
            $table->string('reference', 80)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('expires_on');
            $table->unsignedInteger('cost_dzd')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'type', 'expires_on']);
        });

        Schema::create('vehicle_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            // oil_change | tires | brakes | timing_belt | service | repair | bodywork | other
            $table->string('type', 30);
            $table->date('performed_on');
            $table->unsignedInteger('mileage')->nullable();
            $table->unsignedInteger('cost_dzd')->default(0);
            $table->string('garage', 120)->nullable();
            $table->string('note', 255)->nullable();
            // Le prochain passage, à la date OU au kilométrage — le premier
            // atteint. Une vidange se fait tous les 10 000 km ou tous les ans.
            $table->date('next_due_on')->nullable();
            $table->unsignedInteger('next_due_mileage')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'type', 'performed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_maintenances');
        Schema::dropIfExists('vehicle_documents');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['source', 'start_mileage', 'end_mileage']);
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['plate_number', 'current_mileage']);
        });
    }
};

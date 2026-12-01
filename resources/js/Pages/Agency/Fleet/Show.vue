<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    vehicle: { type: Object, required: true },
    state: { type: Object, required: true },
    alerts: { type: Array, default: () => [] },
    occupancy: { type: Number, default: 0 },
    totals: { type: Object, required: true },
    documents: { type: Array, default: () => [] },
    maintenances: { type: Array, default: () => [] },
    bookings: { type: Array, default: () => [] },
    documentTypes: { type: Object, required: true },
    maintenanceTypes: { type: Object, required: true },
    canWrite: { type: Boolean, default: true },
});

const STATES = {
    available: 'bg-emerald-100 text-emerald-800',
    departing: 'bg-sky-100 text-sky-800',
    rented: 'bg-marque-100 text-marque-800',
    late: 'bg-red-100 text-red-800',
    garage: 'bg-amber-100 text-amber-800',
    unavailable: 'bg-encre-100 text-encre-700',
};
const BOOKING_STATUSES = { confirmed: 'Confirmée', in_progress: 'En cours', completed: 'Terminée' };

const da = (v) => `${Number(v ?? 0).toLocaleString('fr-DZ')} DA`;
const km = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString('fr-DZ')} km`);
const date = (iso) => (iso ? iso.split('-').reverse().join('/') : '—');
const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const input = 'mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500';

/* --- Identité ----------------------------------------------------------- */
const identity = useForm({
    plate_number: props.vehicle.plate_number ?? '',
    current_mileage: props.vehicle.current_mileage ?? '',
});
const saveIdentity = () =>
    identity
        .transform((d) => ({ ...d, current_mileage: d.current_mileage === '' ? null : d.current_mileage }))
        .put(route('agency.fleet.update', props.vehicle.id), { preserveScroll: true });

/* --- Papiers ------------------------------------------------------------ */
const addingDocument = ref(false);
const documentForm = useForm({
    type: 'insurance', provider: '', reference: '', starts_on: '', expires_on: '', cost_dzd: '', note: '',
});
const saveDocument = () =>
    documentForm.post(route('agency.fleet.documents.store', props.vehicle.id), {
        preserveScroll: true,
        onSuccess: () => {
            documentForm.reset();
            addingDocument.value = false;
        },
    });

/* Renouveler pré-remplit le type et l'assureur : un renouvellement est une
   nouvelle ligne, l'ancienne reste dans l'historique. */
const renew = (doc) => {
    documentForm.reset();
    documentForm.clearErrors();
    documentForm.type = doc.type;
    documentForm.provider = doc.provider ?? '';
    documentForm.starts_on = doc.expires_on;
    addingDocument.value = true;
};

/* --- Entretiens --------------------------------------------------------- */
const addingMaintenance = ref(false);
const maintenanceForm = useForm({
    type: 'oil_change', performed_on: todayIso, mileage: props.vehicle.current_mileage ?? '', cost_dzd: '',
    garage: '', note: '', next_due_on: '', next_due_mileage: '',
});
const saveMaintenance = () =>
    maintenanceForm.post(route('agency.fleet.maintenances.store', props.vehicle.id), {
        preserveScroll: true,
        onSuccess: () => {
            maintenanceForm.reset();
            addingMaintenance.value = false;
        },
    });

const destroy = (kind, id) => {
    if (!confirm('Supprimer cette ligne ? Son coût sortira des dépenses.')) return;
    const name = kind === 'document' ? 'agency.fleet.documents.destroy' : 'agency.fleet.maintenances.destroy';
    router.delete(route(name, [props.vehicle.id, id]), { preserveScroll: true });
};
</script>

<template>
    <Head :title="vehicle.title" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <Link :href="route('agency.fleet.index')" class="text-sm text-encre-500 hover:text-marque-600">← Ma flotte</Link>
                    <h2 class="mt-1 text-xl font-semibold leading-tight text-encre-900">{{ vehicle.title }}</h2>
                    <p class="text-sm text-encre-500">
                        {{ vehicle.plate_number || 'Immatriculation à saisir' }} · {{ km(vehicle.current_mileage) }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="rounded-full px-2.5 py-1 text-xs font-medium" :class="STATES[state.key]">{{ state.label }}</span>
                    <Link :href="route('agency.vehicles.edit', vehicle.id)" class="text-sm text-encre-600 hover:text-marque-600">
                        Modifier l’annonce
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Alertes de cette voiture -->
                <ul v-if="alerts.length" class="space-y-2">
                    <li v-for="(alert, i) in alerts" :key="i" class="flex items-center gap-3 rounded-carte border p-3 text-sm"
                        :class="alert.level === 'danger' ? 'border-red-200 bg-red-50 text-red-900' : 'border-amber-200 bg-amber-50 text-amber-900'">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="alert.level === 'danger' ? 'bg-red-600' : 'bg-amber-500'" />
                        {{ alert.message }}
                    </li>
                </ul>

                <!-- Ce que rapporte et coûte la voiture -->
                <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
                    <div class="rounded-carte bg-white p-4 shadow-carte">
                        <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Locations</p>
                        <p class="mt-1 text-xl font-bold text-encre-900">{{ da(totals.revenue) }}</p>
                        <p class="text-xs text-encre-500">{{ totals.rentals }} location(s), {{ totals.days }} jour(s)</p>
                    </div>
                    <div class="rounded-carte bg-white p-4 shadow-carte">
                        <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Dépenses</p>
                        <p class="mt-1 text-xl font-bold text-encre-900">{{ da(totals.costs) }}</p>
                        <p class="text-xs text-encre-500">Entretiens et papiers</p>
                    </div>
                    <div class="rounded-carte bg-white p-4 shadow-carte">
                        <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Résultat</p>
                        <p class="mt-1 text-xl font-bold" :class="totals.net < 0 ? 'text-red-700' : 'text-emerald-700'">{{ da(totals.net) }}</p>
                    </div>
                    <div class="rounded-carte bg-white p-4 shadow-carte">
                        <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Occupation 30 j</p>
                        <p class="mt-1 text-xl font-bold text-encre-900">{{ occupancy }} %</p>
                    </div>

                    <!-- Immatriculation et compteur -->
                    <form @submit.prevent="saveIdentity" class="col-span-2 rounded-carte bg-white p-4 shadow-carte md:col-span-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-encre-400">
                            Immatriculation
                            <input v-model="identity.plate_number" type="text" :disabled="!canWrite" placeholder="12345 123 16"
                                class="mt-1 w-full rounded-bouton border-encre-200 py-1 text-sm font-normal normal-case tracking-normal focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                        <label class="mt-2 block text-xs font-semibold uppercase tracking-wide text-encre-400">
                            Compteur (km)
                            <input v-model="identity.current_mileage" type="number" min="0" :disabled="!canWrite"
                                class="mt-1 w-full rounded-bouton border-encre-200 py-1 text-sm font-normal focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                        <p v-if="identity.errors.plate_number || identity.errors.current_mileage" class="mt-1 text-xs text-red-600">
                            {{ identity.errors.plate_number || identity.errors.current_mileage }}
                        </p>
                        <button v-if="canWrite && identity.isDirty" type="submit" :disabled="identity.processing"
                            class="mt-2 w-full rounded-bouton bg-marque-500 py-1.5 text-xs font-semibold text-white hover:bg-marque-600">
                            Enregistrer
                        </button>
                    </form>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <!-- Papiers -->
                    <section class="rounded-carte bg-white p-5 shadow-carte">
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold text-encre-900">Papiers</h3>
                            <button v-if="canWrite && !addingDocument" type="button"
                                @click="documentForm.reset(); documentForm.clearErrors(); addingDocument = true"
                                class="text-sm font-semibold text-marque-600 hover:underline">
                                + Ajouter
                            </button>
                        </div>

                        <form v-if="addingDocument" @submit.prevent="saveDocument" class="mt-3 space-y-3 rounded-bouton bg-creme p-3 text-sm">
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block">
                                    <span class="text-encre-700">Type</span>
                                    <select v-model="documentForm.type" :class="input">
                                        <option v-for="(label, key) in documentTypes" :key="key" :value="key">{{ label }}</option>
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Assureur / centre</span>
                                    <input v-model="documentForm.provider" type="text" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Début</span>
                                    <input v-model="documentForm.starts_on" type="date" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Échéance</span>
                                    <input v-model="documentForm.expires_on" type="date" required :min="documentForm.starts_on || undefined" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">N° de police / PV</span>
                                    <input v-model="documentForm.reference" type="text" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Coût (DA)</span>
                                    <input v-model="documentForm.cost_dzd" type="number" min="0" inputmode="numeric" :class="input" />
                                </label>
                            </div>
                            <p v-for="(msg, field) in documentForm.errors" :key="field" class="text-red-600">{{ msg }}</p>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="addingDocument = false" class="rounded-bouton px-3 py-1.5 text-encre-600 hover:bg-white">Annuler</button>
                                <button type="submit" :disabled="documentForm.processing"
                                    class="rounded-bouton bg-marque-500 px-3 py-1.5 font-semibold text-white hover:bg-marque-600 disabled:opacity-50">
                                    Enregistrer
                                </button>
                            </div>
                        </form>

                        <p v-if="!documents.length && !addingDocument" class="mt-3 text-sm text-encre-500">
                            Aucun papier enregistré. Saisissez au moins l’assurance : son échéance déclenchera l’alerte.
                        </p>
                        <ul v-else class="mt-3 divide-y divide-encre-100">
                            <li v-for="d in documents" :key="d.id" class="flex items-start gap-3 py-2.5 text-sm" :class="d.is_current ? '' : 'opacity-60'">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-encre-900">
                                        {{ d.label }}
                                        <span v-if="d.provider" class="font-normal text-encre-500">· {{ d.provider }}</span>
                                        <span v-if="!d.is_current" class="ml-1 text-xs font-normal text-encre-400">(remplacé)</span>
                                    </p>
                                    <p class="text-xs text-encre-500">
                                        {{ d.starts_on ? `Du ${date(d.starts_on)} au` : 'Jusqu’au' }}
                                        <span :class="d.is_current && d.days_left < 0 ? 'font-semibold text-red-700'
                                            : d.is_current && d.days_left <= 30 ? 'font-semibold text-amber-700' : ''">{{ date(d.expires_on) }}</span>
                                        <template v-if="d.reference"> · n° {{ d.reference }}</template>
                                        <template v-if="d.cost_dzd"> · {{ da(d.cost_dzd) }}</template>
                                    </p>
                                </div>
                                <template v-if="canWrite">
                                    <button v-if="d.is_current" type="button" @click="renew(d)" class="text-xs font-semibold text-marque-600 hover:underline">
                                        Renouveler
                                    </button>
                                    <button type="button" @click="destroy('document', d.id)" class="text-xs text-encre-400 hover:text-red-600" aria-label="Supprimer">✕</button>
                                </template>
                            </li>
                        </ul>
                    </section>

                    <!-- Entretiens -->
                    <section class="rounded-carte bg-white p-5 shadow-carte">
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold text-encre-900">Entretiens</h3>
                            <button v-if="canWrite && !addingMaintenance" type="button"
                                @click="maintenanceForm.reset(); maintenanceForm.clearErrors(); addingMaintenance = true"
                                class="text-sm font-semibold text-marque-600 hover:underline">
                                + Ajouter
                            </button>
                        </div>

                        <form v-if="addingMaintenance" @submit.prevent="saveMaintenance" class="mt-3 space-y-3 rounded-bouton bg-creme p-3 text-sm">
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block">
                                    <span class="text-encre-700">Type</span>
                                    <select v-model="maintenanceForm.type" :class="input">
                                        <option v-for="(label, key) in maintenanceTypes" :key="key" :value="key">{{ label }}</option>
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Fait le</span>
                                    <input v-model="maintenanceForm.performed_on" type="date" required :max="todayIso" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Compteur (km)</span>
                                    <input v-model="maintenanceForm.mileage" type="number" min="0" inputmode="numeric" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Coût (DA)</span>
                                    <input v-model="maintenanceForm.cost_dzd" type="number" min="0" inputmode="numeric" :class="input" />
                                </label>
                                <label class="col-span-2 block">
                                    <span class="text-encre-700">Garage</span>
                                    <input v-model="maintenanceForm.garage" type="text" :class="input" />
                                </label>
                            </div>
                            <p class="pt-1 text-xs font-semibold uppercase tracking-wide text-encre-400">Prochain passage — le premier atteint</p>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block">
                                    <span class="text-encre-700">Date</span>
                                    <input v-model="maintenanceForm.next_due_on" type="date" :min="maintenanceForm.performed_on" :class="input" />
                                </label>
                                <label class="block">
                                    <span class="text-encre-700">Kilométrage</span>
                                    <input v-model="maintenanceForm.next_due_mileage" type="number" min="0" inputmode="numeric" :class="input" />
                                </label>
                            </div>
                            <p v-for="(msg, field) in maintenanceForm.errors" :key="field" class="text-red-600">{{ msg }}</p>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="addingMaintenance = false" class="rounded-bouton px-3 py-1.5 text-encre-600 hover:bg-white">Annuler</button>
                                <button type="submit" :disabled="maintenanceForm.processing"
                                    class="rounded-bouton bg-marque-500 px-3 py-1.5 font-semibold text-white hover:bg-marque-600 disabled:opacity-50">
                                    Enregistrer
                                </button>
                            </div>
                        </form>

                        <p v-if="!maintenances.length && !addingMaintenance" class="mt-3 text-sm text-encre-500">
                            Aucun entretien enregistré. Notez la dernière vidange et quand faire la prochaine.
                        </p>
                        <ul v-else class="mt-3 divide-y divide-encre-100">
                            <li v-for="m in maintenances" :key="m.id" class="flex items-start gap-3 py-2.5 text-sm">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-encre-900">
                                        {{ m.label }}
                                        <span class="font-normal text-encre-500">· {{ date(m.performed_on) }}</span>
                                    </p>
                                    <p class="text-xs text-encre-500">
                                        <template v-if="m.mileage !== null">{{ km(m.mileage) }}</template>
                                        <template v-if="m.garage"> · {{ m.garage }}</template>
                                        <template v-if="m.cost_dzd"> · {{ da(m.cost_dzd) }}</template>
                                    </p>
                                    <p v-if="m.next_due_on || m.next_due_mileage" class="text-xs text-encre-600">
                                        Prochain :
                                        <template v-if="m.next_due_on">{{ date(m.next_due_on) }}</template>
                                        <template v-if="m.next_due_on && m.next_due_mileage"> ou </template>
                                        <template v-if="m.next_due_mileage">{{ km(m.next_due_mileage) }}</template>
                                    </p>
                                </div>
                                <button v-if="canWrite" type="button" @click="destroy('maintenance', m.id)"
                                    class="text-xs text-encre-400 hover:text-red-600" aria-label="Supprimer">✕</button>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Historique des locations -->
                <section class="rounded-carte bg-white p-5 shadow-carte">
                    <h3 class="font-semibold text-encre-900">Locations</h3>
                    <p v-if="!bookings.length" class="mt-3 text-sm text-encre-500">Aucune location pour ce véhicule.</p>
                    <div v-else class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-encre-100 text-left text-xs uppercase tracking-wide text-encre-400">
                                    <th class="py-2 pr-3 font-semibold">Réf.</th>
                                    <th class="px-3 py-2 font-semibold">Client</th>
                                    <th class="px-3 py-2 font-semibold">Dates</th>
                                    <th class="px-3 py-2 font-semibold">Statut</th>
                                    <th class="px-3 py-2 text-right font-semibold">Parcouru</th>
                                    <th class="py-2 pl-3 text-right font-semibold">Montant</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-encre-100">
                                <tr v-for="b in bookings" :key="b.id">
                                    <td class="whitespace-nowrap py-2 pr-3">
                                        <Link :href="route('agency.bookings.show', b.id)" class="text-marque-600 hover:underline">{{ b.reference }}</Link>
                                        <span v-if="b.source === 'counter'" class="ml-1 text-xs text-encre-400">comptoir</span>
                                    </td>
                                    <td class="px-3 py-2 text-encre-900">{{ b.client_name }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-encre-600">{{ date(b.start_date) }} → {{ date(b.end_date) }}</td>
                                    <td class="px-3 py-2 text-encre-600">{{ BOOKING_STATUSES[b.status] ?? b.status }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right text-encre-600">{{ b.distance !== null ? km(b.distance) : '—' }}</td>
                                    <td class="whitespace-nowrap py-2 pl-3 text-right font-medium text-encre-900">{{ da(b.total_price_dzd) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

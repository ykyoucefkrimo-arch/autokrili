<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    kpis: { type: Object, required: true },
    vehicles: { type: Array, default: () => [] },
    alerts: { type: Array, default: () => [] },
    today: { type: Object, required: true },
    canWrite: { type: Boolean, default: true },
    deposit: { type: Number, default: 0 },
    dailyPrices: { type: Object, default: () => ({}) },
});

const STATES = {
    available: 'bg-emerald-100 text-emerald-800',
    departing: 'bg-sky-100 text-sky-800',
    rented: 'bg-marque-100 text-marque-800',
    late: 'bg-red-100 text-red-800',
    garage: 'bg-amber-100 text-amber-800',
    unavailable: 'bg-encre-100 text-encre-700',
};

const da = (v) => `${Number(v ?? 0).toLocaleString('fr-DZ')} DA`;
const km = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString('fr-DZ')} km`);
const date = (iso) => (iso ? iso.split('-').reverse().join('/') : '—');
const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

/* Une échéance se lit à sa couleur : rouge dépassée, ambre sous trente jours. */
const dueClass = (iso) => {
    if (!iso) return 'text-encre-400';
    const days = Math.round((new Date(iso) - new Date(todayIso)) / 86400000);
    if (days < 0) return 'font-semibold text-red-700';
    if (days <= 30) return 'font-semibold text-amber-700';
    return 'text-encre-700';
};

/* --- Départs et retours du jour ----------------------------------------- */
const readings = ref({});
const move = (booking, action) =>
    router.post(
        route(`agency.bookings.${action}`, booking.id),
        readings.value[booking.id] ? { mileage: readings.value[booking.id] } : {},
        { preserveScroll: true, onSuccess: () => delete readings.value[booking.id] },
    );

/* --- Location au comptoir ----------------------------------------------- */
const renting = ref(false);
const rental = useForm({
    vehicle_id: '',
    start_date: todayIso,
    end_date: '',
    client_name: '',
    client_phone: '',
    driver_license_number: '',
    total_price_dzd: '',
    deposit_dzd: props.deposit,
    depart_now: true,
    start_mileage: '',
    note: '',
});

const days = computed(() => {
    if (!rental.start_date || !rental.end_date || rental.end_date < rental.start_date) return 0;
    return Math.round((new Date(rental.end_date) - new Date(rental.start_date)) / 86400000) + 1;
});

// Le prix se pré-remplit au tarif journalier tant que l'agence ne l'a pas
// touché : au comptoir il se négocie, mais il faut un point de départ.
const priceTouched = ref(false);
watch(() => [rental.vehicle_id, days.value], () => {
    if (priceTouched.value) return;
    const daily = props.dailyPrices[rental.vehicle_id];
    rental.total_price_dzd = daily && days.value ? daily * days.value : '';
});
watch(() => rental.vehicle_id, (id) => {
    const v = props.vehicles.find((x) => x.id === id);
    rental.start_mileage = v?.current_mileage ?? '';
});

const openRental = (vehicleId = '') => {
    rental.reset();
    rental.clearErrors();
    priceTouched.value = false;
    rental.vehicle_id = vehicleId;
    renting.value = true;
};

const submitRental = () => {
    rental
        .transform((d) => ({
            ...d,
            depart_now: d.depart_now && d.start_date === todayIso,
            start_mileage: d.depart_now && d.start_mileage !== '' ? d.start_mileage : null,
        }))
        .post(route('agency.fleet.rentals.store'), {
            preserveScroll: true,
            onSuccess: () => (renting.value = false),
        });
};

const rentable = computed(() => props.vehicles.filter((v) => !['rented', 'late'].includes(v.state.key)));

// Un papier expiré sur la voiture choisie : on prévient sans bloquer — le
// renouvellement est peut-être fait mais pas encore saisi.
const expiredPapers = computed(() =>
    (props.vehicles.find((v) => v.id === rental.vehicle_id)?.alerts ?? [])
        .filter((a) => a.level === 'danger' && a.kind === 'document'),
);
</script>

<template>
    <Head title="Ma flotte" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-encre-900">Ma flotte</h2>
                    <p class="text-sm text-encre-500">Où sont vos voitures, ce qui expire, ce qui doit passer au garage.</p>
                </div>
                <button v-if="canWrite && vehicles.length" type="button" @click="openRental()"
                    class="rounded-bouton bg-marque-500 px-4 py-2 text-sm font-semibold text-white shadow-marque hover:bg-marque-600">
                    + Location au comptoir
                </button>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <div v-if="$page.props.errors?.rental || $page.props.errors?.booking"
                    class="rounded-carte border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                    {{ $page.props.errors.rental || $page.props.errors.booking }}
                </div>

                <!-- Aucune voiture : le tableau vide ne dirait rien. -->
                <div v-if="!vehicles.length" class="rounded-carte bg-white p-10 text-center shadow-carte">
                    <p class="font-semibold text-encre-900">Aucun véhicule dans votre flotte</p>
                    <p class="mt-1 text-sm text-encre-500">Ajoutez d’abord vos voitures dans « Mes véhicules ».</p>
                    <Link :href="route('agency.vehicles.create')"
                        class="mt-4 inline-block rounded-bouton bg-marque-500 px-4 py-2 text-sm font-semibold text-white hover:bg-marque-600">
                        Ajouter un véhicule
                    </Link>
                </div>

                <template v-else>
                    <!-- Les chiffres du jour -->
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Véhicules</p>
                            <p class="mt-1 text-2xl font-bold text-encre-900">{{ kpis.vehicles }}</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">En location</p>
                            <p class="mt-1 text-2xl font-bold text-marque-600">{{ kpis.rented }}</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Disponibles</p>
                            <p class="mt-1 text-2xl font-bold text-emerald-700">{{ kpis.available }}</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Immobilisés</p>
                            <p class="mt-1 text-2xl font-bold text-amber-700">{{ kpis.immobilised }}</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Occupation 30 j</p>
                            <p class="mt-1 text-2xl font-bold text-encre-900">{{ kpis.occupancy }} %</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Locations du mois</p>
                            <p class="mt-1 text-xl font-bold text-encre-900">{{ da(kpis.revenue_month) }}</p>
                        </div>
                        <div class="rounded-carte bg-white p-4 shadow-carte">
                            <p class="text-xs font-semibold uppercase tracking-wide text-encre-400">Dépenses du mois</p>
                            <p class="mt-1 text-xl font-bold text-encre-900">{{ da(kpis.costs_month) }}</p>
                        </div>
                    </div>

                    <div class="grid gap-6 lg:grid-cols-2">
                        <!-- Alertes : ce qui demande une action passe en premier. -->
                        <section class="rounded-carte bg-white p-5 shadow-carte">
                            <div class="flex items-baseline justify-between">
                                <h3 class="font-semibold text-encre-900">Alertes</h3>
                                <p class="text-xs text-encre-500">
                                    <span v-if="kpis.danger" class="font-semibold text-red-700">{{ kpis.danger }} urgente(s)</span>
                                    <span v-if="kpis.danger && kpis.warning"> · </span>
                                    <span v-if="kpis.warning" class="font-semibold text-amber-700">{{ kpis.warning }} à prévoir</span>
                                </p>
                            </div>

                            <p v-if="!alerts.length" class="mt-3 text-sm text-emerald-700">
                                Rien à signaler : papiers et entretiens à jour sur les trente prochains jours.
                            </p>
                            <ul v-else class="mt-3 divide-y divide-encre-100">
                                <li v-for="(alert, i) in alerts" :key="i" class="flex items-start gap-3 py-2.5">
                                    <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                                        :class="alert.level === 'danger' ? 'bg-red-600' : 'bg-amber-500'" />
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm text-encre-900">{{ alert.message }}</p>
                                        <p class="text-xs text-encre-500">
                                            {{ alert.vehicle }}<template v-if="alert.plate_number"> · {{ alert.plate_number }}</template>
                                        </p>
                                    </div>
                                    <Link :href="route('agency.fleet.show', alert.vehicle_id)"
                                        class="shrink-0 text-sm font-semibold text-marque-600 hover:underline">
                                        Ouvrir
                                    </Link>
                                </li>
                            </ul>

                            <p v-if="kpis.missing_insurance" class="mt-3 rounded-bouton bg-encre-50 p-2.5 text-xs text-encre-600">
                                {{ kpis.missing_insurance }} véhicule(s) sans assurance enregistrée : sans échéance,
                                aucune alerte ne peut vous prévenir.
                            </p>
                        </section>

                        <!-- La liste du matin -->
                        <section class="rounded-carte bg-white p-5 shadow-carte">
                            <h3 class="font-semibold text-encre-900">Aujourd’hui</h3>

                            <p v-if="!today.departures.length && !today.returns.length" class="mt-3 text-sm text-encre-500">
                                Aucun départ ni retour prévu.
                            </p>

                            <div v-for="group in [
                                    { key: 'departures', title: 'Départs', action: 'start', label: 'Départ' },
                                    { key: 'returns', title: 'Retours', action: 'complete', label: 'Retour' },
                                ]" :key="group.key">
                                <template v-if="today[group.key].length">
                                    <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-encre-400">{{ group.title }}</p>
                                    <ul class="mt-1 divide-y divide-encre-100">
                                        <li v-for="b in today[group.key]" :key="b.id" class="flex flex-wrap items-center gap-2 py-2.5">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-medium text-encre-900">
                                                    {{ b.vehicle }}
                                                    <span v-if="b.plate_number" class="font-normal text-encre-500">· {{ b.plate_number }}</span>
                                                </p>
                                                <p class="text-xs text-encre-500">
                                                    {{ b.client_name }} · <a :href="`tel:${b.client_phone}`" class="hover:underline">{{ b.client_phone }}</a>
                                                    <span v-if="b.late" class="font-semibold text-red-700">
                                                        · en retard ({{ date(group.key === 'departures' ? b.start_date : b.end_date) }})
                                                    </span>
                                                    <span v-if="b.source === 'counter'"> · comptoir</span>
                                                </p>
                                            </div>
                                            <template v-if="canWrite">
                                                <input v-model="readings[b.id]" type="number" min="0" inputmode="numeric"
                                                    :placeholder="b.current_mileage ? `${Number(b.current_mileage).toLocaleString('fr-DZ')} km` : 'Compteur km'"
                                                    aria-label="Kilométrage au compteur"
                                                    class="w-32 rounded-bouton border-encre-200 py-1.5 text-sm focus:border-marque-500 focus:ring-marque-500" />
                                                <button type="button" @click="move(b, group.action)"
                                                    class="rounded-bouton bg-encre-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-encre-700">
                                                    {{ group.label }}
                                                </button>
                                            </template>
                                            <Link :href="route('agency.bookings.show', b.id)" class="text-sm text-marque-600 hover:underline">
                                                {{ b.reference }}
                                            </Link>
                                        </li>
                                    </ul>
                                </template>
                            </div>
                        </section>
                    </div>

                    <!-- Les voitures -->
                    <section class="rounded-carte bg-white shadow-carte">
                        <h3 class="px-5 pt-5 font-semibold text-encre-900">Véhicules</h3>

                        <!-- Téléphone : une carte par voiture. -->
                        <ul class="mt-3 divide-y divide-encre-100 md:hidden">
                            <li v-for="v in vehicles" :key="v.id">
                                <Link :href="route('agency.fleet.show', v.id)" class="block px-5 py-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="min-w-0 truncate font-medium text-encre-900">{{ v.title }}</p>
                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium" :class="STATES[v.state.key]">
                                            {{ v.state.label }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-encre-500">{{ v.plate_number || 'Immatriculation à saisir' }} · {{ km(v.current_mileage) }}</p>
                                    <p class="mt-1 text-xs">
                                        <span class="text-encre-500">Assurance </span><span :class="dueClass(v.insurance_expires_on)">{{ date(v.insurance_expires_on) }}</span>
                                        <span class="text-encre-500"> · CT </span><span :class="dueClass(v.inspection_expires_on)">{{ date(v.inspection_expires_on) }}</span>
                                    </p>
                                    <p v-if="v.alerts.length" class="mt-1 text-xs font-semibold"
                                        :class="v.alerts.some((a) => a.level === 'danger') ? 'text-red-700' : 'text-amber-700'">
                                        {{ v.alerts.length }} alerte(s)
                                    </p>
                                </Link>
                            </li>
                        </ul>

                        <div class="mt-3 hidden overflow-x-auto md:block">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="border-b border-encre-100 text-left text-xs uppercase tracking-wide text-encre-400">
                                        <th class="px-5 py-2 font-semibold">Véhicule</th>
                                        <th class="px-3 py-2 font-semibold">État</th>
                                        <th class="px-3 py-2 font-semibold">Compteur</th>
                                        <th class="px-3 py-2 font-semibold">Assurance</th>
                                        <th class="px-3 py-2 font-semibold">Contrôle tech.</th>
                                        <th class="px-3 py-2 font-semibold">Prochain entretien</th>
                                        <th class="px-3 py-2 font-semibold">Occupation 30 j</th>
                                        <th class="px-5 py-2" />
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-encre-100">
                                    <tr v-for="v in vehicles" :key="v.id" class="hover:bg-creme">
                                        <td class="px-5 py-3">
                                            <p class="font-medium text-encre-900">{{ v.title }}</p>
                                            <p class="text-xs" :class="v.plate_number ? 'text-encre-500' : 'text-encre-400 italic'">
                                                {{ v.plate_number || 'Immatriculation à saisir' }}
                                            </p>
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium" :class="STATES[v.state.key]">
                                                {{ v.state.label }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-encre-700">{{ km(v.current_mileage) }}</td>
                                        <td class="whitespace-nowrap px-3 py-3" :class="dueClass(v.insurance_expires_on)">{{ date(v.insurance_expires_on) }}</td>
                                        <td class="whitespace-nowrap px-3 py-3" :class="dueClass(v.inspection_expires_on)">{{ date(v.inspection_expires_on) }}</td>
                                        <td class="px-3 py-3 text-encre-700">
                                            <template v-if="v.next_maintenance">
                                                {{ v.next_maintenance.label }}
                                                <span class="block text-xs" :class="dueClass(v.next_maintenance.due_on)">
                                                    <template v-if="v.next_maintenance.due_on">{{ date(v.next_maintenance.due_on) }}</template>
                                                    <template v-if="v.next_maintenance.due_on && v.next_maintenance.due_mileage"> ou </template>
                                                    <template v-if="v.next_maintenance.due_mileage">{{ km(v.next_maintenance.due_mileage) }}</template>
                                                </span>
                                            </template>
                                            <span v-else class="text-encre-400">—</span>
                                        </td>
                                        <td class="px-3 py-3">
                                            <div class="flex items-center gap-2">
                                                <div class="h-1.5 w-20 overflow-hidden rounded-full bg-encre-100">
                                                    <div class="h-full rounded-full bg-marque-500" :style="{ width: `${v.occupancy}%` }" />
                                                </div>
                                                <span class="text-xs text-encre-600">{{ v.occupancy }} %</span>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-3 text-right">
                                            <button v-if="canWrite && !['rented', 'late'].includes(v.state.key)" type="button"
                                                @click="openRental(v.id)" class="mr-3 text-sm text-encre-600 hover:text-marque-600">
                                                Louer
                                            </button>
                                            <Link :href="route('agency.fleet.show', v.id)" class="text-sm font-semibold text-marque-600 hover:underline">
                                                Fiche
                                            </Link>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </template>
            </div>
        </div>

        <!-- Location au comptoir -->
        <div v-if="renting" class="fixed inset-0 z-50 flex items-end justify-center bg-encre-950/50 sm:items-center sm:p-4"
            @click.self="renting = false">
            <form @submit.prevent="submitRental"
                class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-carte bg-white p-5 shadow-carte-survol sm:rounded-carte">
                <h3 class="text-lg font-semibold text-encre-900">Location au comptoir</h3>
                <p class="mt-1 text-sm text-encre-500">
                    Un client venu à l’agence ou au téléphone. Les dates sont bloquées sur le site aussitôt.
                </p>

                <div v-if="rental.errors.rental || $page.props.errors?.rental"
                    class="mt-3 rounded-bouton bg-amber-50 p-2.5 text-sm text-amber-900">
                    {{ rental.errors.rental || $page.props.errors.rental }}
                </div>

                <div class="mt-4 space-y-3 text-sm">
                    <label class="block">
                        <span class="font-medium text-encre-700">Véhicule</span>
                        <select v-model="rental.vehicle_id" required
                            class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500">
                            <option value="">Choisir…</option>
                            <option v-for="v in rentable" :key="v.id" :value="v.id">
                                {{ v.title }}{{ v.plate_number ? ` · ${v.plate_number}` : '' }}
                            </option>
                        </select>
                        <span v-if="rental.errors.vehicle_id" class="text-red-600">{{ rental.errors.vehicle_id }}</span>
                    </label>
                    <p v-for="(a, i) in expiredPapers" :key="i" class="rounded-bouton bg-red-50 p-2.5 text-red-800">
                        {{ a.message }} : vérifiez qu’elle a été renouvelée avant de remettre les clés.
                    </p>

                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="font-medium text-encre-700">Départ</span>
                            <input v-model="rental.start_date" type="date" :min="todayIso" required
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                        <label class="block">
                            <span class="font-medium text-encre-700">Retour</span>
                            <input v-model="rental.end_date" type="date" :min="rental.start_date" required
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                    </div>
                    <p v-if="rental.errors.start_date || rental.errors.end_date" class="text-red-600">
                        {{ rental.errors.start_date || rental.errors.end_date }}
                    </p>

                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="font-medium text-encre-700">Nom du client</span>
                            <input v-model="rental.client_name" type="text" required autocomplete="off"
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                        <label class="block">
                            <span class="font-medium text-encre-700">Téléphone</span>
                            <input v-model="rental.client_phone" type="tel" required placeholder="05 55 12 34 56"
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                    </div>
                    <p v-if="rental.errors.client_name || rental.errors.client_phone" class="text-red-600">
                        {{ rental.errors.client_name || rental.errors.client_phone }}
                    </p>

                    <label class="block">
                        <span class="font-medium text-encre-700">N° de permis <span class="font-normal text-encre-400">(facultatif)</span></span>
                        <input v-model="rental.driver_license_number" type="text"
                            class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                    </label>

                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="font-medium text-encre-700">Prix total (DA)</span>
                            <input v-model="rental.total_price_dzd" type="number" min="0" required inputmode="numeric"
                                @input="priceTouched = true"
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                            <span v-if="days" class="text-xs text-encre-500">{{ days }} jour(s)</span>
                        </label>
                        <label class="block">
                            <span class="font-medium text-encre-700">Caution (DA)</span>
                            <input v-model="rental.deposit_dzd" type="number" min="0" inputmode="numeric"
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                    </div>
                    <p v-if="rental.errors.total_price_dzd" class="text-red-600">{{ rental.errors.total_price_dzd }}</p>

                    <div v-if="rental.start_date === todayIso" class="rounded-bouton bg-creme p-3">
                        <label class="flex items-center gap-2">
                            <input v-model="rental.depart_now" type="checkbox"
                                class="rounded border-encre-300 text-marque-500 focus:ring-marque-500" />
                            <span class="font-medium text-encre-700">Le client part maintenant avec la voiture</span>
                        </label>
                        <label v-if="rental.depart_now" class="mt-2 block">
                            <span class="text-encre-600">Compteur au départ (km)</span>
                            <input v-model="rental.start_mileage" type="number" min="0" inputmode="numeric"
                                class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                        </label>
                    </div>

                    <label class="block">
                        <span class="font-medium text-encre-700">Note <span class="font-normal text-encre-400">(facultatif)</span></span>
                        <input v-model="rental.note" type="text" placeholder="Carburant, état, accessoires…"
                            class="mt-1 w-full rounded-bouton border-encre-200 text-sm focus:border-marque-500 focus:ring-marque-500" />
                    </label>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="renting = false"
                        class="rounded-bouton border border-encre-200 px-4 py-2 text-sm text-encre-700 hover:bg-creme">
                        Annuler
                    </button>
                    <button type="submit" :disabled="rental.processing"
                        class="rounded-bouton bg-marque-500 px-4 py-2 text-sm font-semibold text-white hover:bg-marque-600 disabled:opacity-50">
                        Enregistrer la location
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>

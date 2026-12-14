@php
    $glass  = 'glass rounded-2xl';
    $select = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm [&>option]:text-slate-900';
    $input  = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm';
    $btn    = 'h-9 rounded-lg bg-sky-600 px-5 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300';
    $btnLine = 't-text inline-flex h-9 items-center justify-center rounded-lg border t-ring px-4 text-sm font-semibold transition hover:bg-[color:var(--hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight tracking-tight t-text">
            {{ __('Upgrade via Trip') }}
        </h2>
    </x-slot>

    <div x-data="tripUpgradePage()" class="py-6">
        <div class="mx-auto grid max-w-7xl gap-4 px-4 sm:px-6 lg:grid-cols-12 lg:px-8">

            {{-- Flash & Validation Alerts --}}
            @if (session('success'))
                <div class="{{ $glass }} border border-emerald-500/40 px-5 py-3 text-sm font-semibold lg:col-span-12" role="status">
                    {{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="{{ $glass }} border border-red-500/50 px-5 py-3 text-sm font-semibold lg:col-span-12" role="alert">
                    {{ session('error') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="{{ $glass }} border border-red-500/50 px-5 py-3 text-sm font-semibold lg:col-span-12" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif
            <div x-show="clientError" x-cloak class="{{ $glass }} flex items-center justify-between border border-amber-500/60 px-5 py-3 text-sm font-semibold text-amber-400 lg:col-span-12" role="alert">
                <span x-text="clientError"></span>
                <button type="button" @click="clientError = ''" class="t-muted ml-4 text-xs underline">Dismiss</button>
            </div>

            {{-- ===== Trip picker: Ferry + Trip + ETD / ETA, and Load Passengers ===== --}}
            <div class="grid gap-4 lg:col-span-12 lg:grid-cols-12">
                <div class="{{ $glass }} p-5 lg:col-span-9">
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="t-muted block w-full text-[13px] font-medium sm:w-64">
                            Ferry
                            <select x-model="vesselId" @change="onVesselChange()" class="{{ $select }}">
                                <option value="">Select Vessel</option>
                                @foreach ($vessels as $v)
                                    <option value="{{ $v->ID }}">{{ $v->VesselName }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="t-muted block w-full min-w-[14rem] flex-1 text-[13px] font-medium">
                            Trip
                            <input type="text" readonly :value="sel ? sel.trip : ''" placeholder="Press Search to select a trip"
                                   class="{{ $input }} cursor-default bg-white/5">
                        </label>

                        <button type="button" @click="openModal()" class="{{ $btn }} w-full sm:w-40">Search</button>
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label class="t-muted block text-[13px] font-medium">
                            ETD
                            <input type="text" readonly :value="sel ? sel.etd_text : ''" class="{{ $input }} cursor-default bg-white/5">
                        </label>
                        <label class="t-muted block text-[13px] font-medium">
                            ETA
                            <input type="text" readonly :value="sel ? sel.eta_text : ''" class="{{ $input }} cursor-default bg-white/5">
                        </label>
                    </div>
                </div>

                <div class="{{ $glass }} p-5 lg:col-span-3">
                    <form method="GET" action="{{ route('booking-upgrade.trip.index') }}"
                          onsubmit="window.Loader && Loader.show('Loading passengers…')">
                        <input type="hidden" name="trip_id" :value="sel ? sel.trip_id : ''">
                        <input type="hidden" name="vessel_id" :value="sel ? sel.vessel_id : ''">
                        <input type="hidden" name="etd" :value="sel ? sel.etd : ''">

                        <button type="submit"
                                :disabled="! sel"
                                :class="! sel ? 'cursor-not-allowed opacity-50' : ''"
                                class="{{ $btn }} w-full">
                            Load Passengers
                        </button>
                    </form>
                    <p class="t-muted mt-3 text-xs" x-show="! sel">Select a trip first, then press Load Passengers.</p>
                </div>
            </div>

            <hr class="t-divider lg:col-span-12" style="border-top-width:1px">

            @if ($searched && ! $departureFound)
                <div class="{{ $glass }} t-muted p-6 text-center text-sm lg:col-span-12">
                    The selected departure is no longer available. Please select a trip again.
                </div>
            @endif

            @if ($searched && $departureFound)
                <form id="upgradeForm"
                      x-ref="upgradeForm"
                      method="POST"
                      action="{{ route('booking-upgrade.trip.store') }}"
                      class="grid gap-4 lg:col-span-12">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date }}">
                    <input type="hidden" name="trip_id" value="{{ $tripId }}">
                    <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                    <input type="hidden" name="etd" value="{{ $etd }}">

                    {{-- ===== Passengers header ===== --}}
                    <div class="grid gap-3 px-1 lg:grid-cols-12">
                        <div class="lg:col-span-6">
                            <h3 class="t-text text-xl font-bold">Passengers</h3>
                            <p class="t-muted mt-0.5 text-xs">Passenger Count: {{ $passengers->count() }}</p>

                            @if ($passengers->isNotEmpty())
                                <label class="t-text mt-3 inline-flex cursor-pointer select-none items-center gap-2 text-sm font-bold">
                                    <input type="checkbox"
                                           x-model="selectAll"
                                           @change="toggleAll()"
                                           class="h-4 w-4 rounded border-slate-400 text-sky-600 focus:ring-sky-400">
                                    <span>Select All</span>
                                </label>
                            @endif
                        </div>

                        @if ($passengers->isNotEmpty())
                            <div class="grid content-start gap-2 lg:col-span-6">
                                <div class="flex gap-2">
                                    <input type="search"
                                           x-model="q"
                                           @keydown.enter.prevent
                                           placeholder="Enter QR / Customer name..."
                                           class="t-input block h-9 w-full rounded-lg px-3 text-sm">
                                    <button type="button"
                                            @click="q = ''"
                                            :disabled="q === ''"
                                            :class="q === '' ? 'cursor-not-allowed opacity-50' : ''"
                                            class="{{ $btnLine }} w-28 shrink-0"
                                            x-text="q === '' ? 'Search' : 'Clear'">Search</button>
                                </div>

                                <button type="button"
                                        @click="openConfirm()"
                                        :disabled="selectedCount === 0"
                                        :class="selectedCount === 0 ? 'cursor-not-allowed opacity-50' : ''"
                                        class="{{ $btn }} w-full">
                                    Upgrade
                                    <span x-show="selectedCount > 0" x-cloak>
                                        (<span x-text="selectedCount"></span> · ₱<span x-text="totalUpgradeFee.toFixed(2)"></span>)
                                    </span>
                                </button>
                            </div>
                        @endif
                    </div>

                    {{-- Same accommodation for all checked passengers --}}
                    @if ($passengers->where('CanUpgrade', true)->isNotEmpty())
                        <div class="{{ $glass }} flex flex-wrap items-end gap-3 px-5 py-3">
                            <label class="t-muted block w-full text-[13px] font-medium sm:w-72">
                                Upgrade all checked passengers to
                                <select x-model="bulkTarget" class="{{ $select }}">
                                    <option value="">Select Accom.</option>
                                    @foreach ($targets as $t)
                                        <option value="{{ $t->TargetSchedID }}" @disabled($t->Left === 0)>
                                            {{ $t->AccomName }} ({{ number_format($t->Fare, 2) }}){{ $t->Left !== null ? ' - ' . $t->Left . ' left' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <button type="button" @click="applyBulk()" class="{{ $btnLine }}">Apply to checked</button>
                            <span class="t-muted pb-2 text-xs">Only passengers whose fare is lower than that accommodation are changed.</span>
                        </div>
                    @endif

                    {{-- ===== Passengers table (compact) ===== --}}
                    <div class="{{ $glass }} overflow-hidden">
                        <div class="overflow-auto">
                            <table class="w-full min-w-[56rem] text-left text-xs">
                                <thead class="bg-blue-950 text-white">
                                    <tr>
                                        <th class="w-9 px-2 py-2 text-center font-bold"><span class="sr-only">Select</span></th>
                                        <th class="whitespace-nowrap px-2 py-2 font-bold">ETD</th>
                                        <th class="whitespace-nowrap px-2 py-2 font-bold">QR No</th>
                                        <th class="whitespace-nowrap px-2 py-2 font-bold">Customer Name</th>
                                        <th class="whitespace-nowrap px-2 py-2 text-center font-bold">Customer Type</th>
                                        <th class="whitespace-nowrap px-2 py-2 text-center font-bold">Accommodation</th>
                                        <th class="whitespace-nowrap px-2 py-2 text-right font-bold">Fare</th>
                                        <th class="whitespace-nowrap px-2 py-2 text-center font-bold">Status</th>
                                        <th class="w-48 px-2 py-2 font-bold">Upgrade To</th>
                                        <th class="w-24 whitespace-nowrap px-2 py-2 text-right font-bold">Upgrade Fee</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($passengers as $p)
                                        <tr x-show="matches({{ $p->ID }})"
                                            class="border-b t-divider transition hover:bg-[color:var(--hover)]"
                                            :class="rows[{{ $p->ID }}]?.checked ? 'bg-[color:var(--hover)]' : ''">

                                            {{-- Select --}}
                                            <td class="px-2 py-1 text-center">
                                                @if ($p->CanUpgrade)
                                                    <input type="checkbox"
                                                           name="selected[]"
                                                           value="{{ $p->ID }}"
                                                           x-model="rows[{{ $p->ID }}].checked"
                                                           @change="syncSelectAll()"
                                                           class="h-3.5 w-3.5 rounded border-slate-400 text-sky-600 focus:ring-sky-400">
                                                @else
                                                    <input type="checkbox" disabled class="h-3.5 w-3.5 rounded opacity-40">
                                                @endif
                                            </td>

                                            <td class="t-muted whitespace-nowrap px-2 py-1 text-[11px] leading-tight">
                                                {{ \Carbon\Carbon::parse($etd)->format('M d, Y') }}<br>{{ \Carbon\Carbon::parse($etd)->format('h:i A') }}
                                            </td>

                                            {{-- QR No: always complete, on one line --}}
                                            <td class="whitespace-nowrap px-2 py-1 font-mono text-[11px]">{{ $p->QRNo }}</td>
                                            <td class="whitespace-nowrap px-2 py-1 font-semibold">{{ $p->CustomerName }}</td>

                                            <td class="px-2 py-1 text-center">
                                                <span class="inline-block whitespace-nowrap rounded-full border t-ring px-2 py-px text-[11px] font-semibold">
                                                    {{ strtoupper($p->CustomerType ?? 'REGULAR') }}
                                                </span>
                                            </td>

                                            <td class="whitespace-nowrap px-2 py-1 text-center font-medium">{{ $p->DisplayAccom }}</td>
                                            <td class="whitespace-nowrap px-2 py-1 text-right font-semibold tabular-nums">{{ number_format($p->CurrentFare, 2) }}</td>

                                            <td class="px-2 py-1 text-center">
                                                <span class="inline-block whitespace-nowrap rounded-full border t-ring px-2 py-px text-[11px] font-semibold">
                                                    {{ $p->StatusLabel }}
                                                </span>
                                            </td>

                                            {{-- Upgrade To (higher accommodations of this departure) --}}
                                            <td class="px-2 py-1">
                                                @if ($p->CanUpgrade)
                                                    <select name="upgrades[{{ $p->ID }}][to_sched_id]"
                                                            x-model="rows[{{ $p->ID }}].toSchedId"
                                                            @change="onSchedChange({{ $p->ID }})"
                                                            class="t-input block h-7 w-full rounded-md px-2 py-0 text-xs [&>option]:text-slate-900">
                                                        <option value="">Select Accom</option>
                                                        @foreach ($p->Options as $opt)
                                                            <option value="{{ $opt->TargetSchedID }}" @disabled($opt->Left === 0)>
                                                                {{ $opt->AccomName }} ({{ number_format($opt->Fare, 2) }}){{ $opt->Left !== null ? ' - ' . $opt->Left . ' left' : '' }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <span class="t-muted text-[11px]">{{ $p->Reason }}</span>
                                                @endif
                                            </td>

                                            {{-- Upgrade Fee --}}
                                            <td class="whitespace-nowrap px-2 py-1 text-right font-semibold tabular-nums">
                                                @if ($p->CanUpgrade)
                                                    <span x-text="getUpgradeFee({{ $p->ID }}).toFixed(2)">0.00</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="t-muted p-6 text-center text-sm">
                                                No passengers found on this departure.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </form>
            @endif

        </div>

        {{-- ===== Select Trip popup ===== --}}
        <div x-show="modalOpen"
             x-cloak
             @keydown.escape.window="modalOpen = false"
             class="fixed inset-0 z-[70] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="selectTripTitle">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="modalOpen = false"></div>

            <div class="glass relative flex max-h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 id="selectTripTitle" class="t-text text-base font-bold">Select Trip</h3>
                    <button type="button" @click="modalOpen = false" aria-label="Close"
                            class="t-muted rounded-lg p-1 transition hover:bg-[color:var(--hover)]">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                <form @submit.prevent="searchTrips()" class="mt-3 flex flex-wrap items-end gap-3">
                    <label class="t-muted block w-full text-[13px] font-medium sm:w-56">
                        Ferry
                        <select x-model="mVessel" class="{{ $select }}">
                            <option value="">All Vessels</option>
                            @foreach ($vessels as $v)
                                <option value="{{ $v->ID }}">{{ $v->VesselName }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="t-muted block w-full text-[13px] font-medium sm:w-72">
                        Trip
                        <select x-model="mTrip" class="{{ $select }}">
                            <option value="">All Routes</option>
                            @foreach ($routes as $r)
                                <option value="{{ $r->ID }}">{{ $r->TripLocation }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="t-muted block w-full text-[13px] font-medium sm:w-44">
                        Date
                        <input type="date" x-model="mDate" required class="{{ $input }}">
                    </label>

                    <button type="submit" :disabled="searching" :class="searching ? 'cursor-wait opacity-60' : ''" class="{{ $btn }} w-full sm:w-32">
                        <span x-text="searching ? 'Searching…' : 'Search'">Search</span>
                    </button>
                </form>

                <p x-show="modalError" x-cloak class="mt-3 text-xs font-semibold text-amber-400" x-text="modalError"></p>

                <div class="mt-4 min-h-0 flex-1 overflow-auto rounded-xl border t-ring">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-blue-950 text-white">
                            <tr>
                                <th class="px-4 py-3 font-bold">
                                    <button type="button" @click="sortBy('trip')" class="inline-flex items-center gap-1 font-bold">Trip <span class="text-xs opacity-70" x-text="sortMark('trip')"></span></button>
                                </th>
                                <th class="px-4 py-3 font-bold">
                                    <button type="button" @click="sortBy('etd')" class="inline-flex items-center gap-1 font-bold">ETD <span class="text-xs opacity-70" x-text="sortMark('etd')"></span></button>
                                </th>
                                <th class="px-4 py-3 font-bold">
                                    <button type="button" @click="sortBy('vessel')" class="inline-flex items-center gap-1 font-bold">Vessel <span class="text-xs opacity-70" x-text="sortMark('vessel')"></span></button>
                                </th>
                                <th class="px-4 py-3 font-bold">
                                    <button type="button" @click="sortBy('is_roro')" class="inline-flex items-center gap-1 font-bold">Is RoRo <span class="text-xs opacity-70" x-text="sortMark('is_roro')"></span></button>
                                </th>
                                <th class="px-4 py-3 font-bold">
                                    <button type="button" @click="sortBy('is_active')" class="inline-flex items-center gap-1 font-bold">Is Active <span class="text-xs opacity-70" x-text="sortMark('is_active')"></span></button>
                                </th>
                                <th class="px-4 py-3 text-center font-bold">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="row in sortedResults" :key="row.trip_id + '|' + row.vessel_id + '|' + row.etd">
                                <tr class="border-b t-divider transition hover:bg-[color:var(--hover)]">
                                    <td class="px-4 py-2.5" x-text="row.trip"></td>
                                    <td class="whitespace-nowrap px-4 py-2.5" x-text="row.etd_text"></td>
                                    <td class="px-4 py-2.5" x-text="row.vessel"></td>
                                    <td class="px-4 py-2.5" x-text="row.is_roro ? 'True' : 'False'"></td>
                                    <td class="px-4 py-2.5" x-text="row.is_active ? 'True' : 'False'"></td>
                                    <td class="px-4 py-2 text-center">
                                        <button type="button"
                                                @click="pick(row)"
                                                :disabled="! row.is_active"
                                                :class="! row.is_active ? 'cursor-not-allowed opacity-50' : ''"
                                                class="t-text h-8 rounded-lg border t-ring px-4 text-xs font-semibold transition hover:bg-[color:var(--hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                                            Select
                                        </button>
                                    </td>
                                </tr>
                            </template>

                            <tr x-show="searching && results.length === 0" x-cloak>
                                <td colspan="6" class="t-muted p-6 text-center text-sm">Searching…</td>
                            </tr>
                            <tr x-show="! searching && searched && results.length === 0" x-cloak>
                                <td colspan="6" class="t-muted p-6 text-center text-sm">No departures found for that date.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ===== Confirm Upgrade popup (with payment details) ===== --}}
        <div x-show="confirmOpen"
             x-cloak
             @keydown.escape.window="confirmOpen = false"
             class="fixed inset-0 z-[70] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="confirmUpgradeTitle">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="confirmOpen = false"></div>

            <div class="glass relative flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 id="confirmUpgradeTitle" class="t-text text-base font-bold">Confirm Passenger Upgrade?</h3>
                    <button type="button" @click="confirmOpen = false" aria-label="Close"
                            class="t-muted rounded-lg p-1 transition hover:bg-[color:var(--hover)]">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                <p class="t-muted mt-1.5 text-sm">
                    Please review the passenger(s) below before confirming. Total Upgrade Fee:
                    <span class="t-text font-bold">₱<span x-text="totalUpgradeFee.toFixed(2)"></span></span>
                </p>

                <div class="mt-4 min-h-0 overflow-auto rounded-xl border t-ring">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-blue-950 text-white">
                            <tr>
                                <th class="px-3 py-2 font-bold">QR No</th>
                                <th class="px-3 py-2 font-bold">Customer Name</th>
                                <th class="px-3 py-2 font-bold">From</th>
                                <th class="px-3 py-2 font-bold">Upgrade To</th>
                                <th class="px-3 py-2 text-right font-bold">Upgrade Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="item in selectedPassengers" :key="item.id">
                                <tr class="border-b t-divider last:border-b-0">
                                    <td class="whitespace-nowrap px-3 py-2 font-mono" x-text="item.qrNo"></td>
                                    <td class="whitespace-nowrap px-3 py-2 font-semibold" x-text="item.name"></td>
                                    <td class="whitespace-nowrap px-3 py-2" x-text="item.fromAccom"></td>
                                    <td class="whitespace-nowrap px-3 py-2 font-medium" x-text="item.toAccomName"></td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-semibold" x-text="item.fee.toFixed(2)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- payment details: they belong to the upgrade form (form="upgradeForm") --}}
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <label class="t-muted block text-[13px] font-medium">
                        Payment Type
                        <select name="upgrade_payment_type" form="upgradeForm" class="{{ $select }}">
                            @foreach ($paymentTypes as $pt)
                                <option value="{{ $pt->ID }}">{{ $pt->PaymentType }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="t-muted block text-[13px] font-medium">
                        OR / Ref No.
                        <input type="text" name="upgrade_ref_no" form="upgradeForm" maxlength="100" placeholder="Optional" class="{{ $input }}">
                    </label>

                    <label class="t-muted block text-[13px] font-medium">
                        Remarks
                        <input type="text" name="upgrade_remarks" form="upgradeForm" maxlength="500" placeholder="Optional" class="{{ $input }}">
                    </label>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="confirmOpen = false" class="{{ $btnLine }}">Cancel</button>
                    <button type="button" @click="submitUpgrade()" class="{{ $btn }} px-4">Confirm Upgrade</button>
                </div>
            </div>
        </div>
    </div>

    @php
        // only passengers that can be upgraded get a row state; every passenger gets a search text
        $rowInit = $passengers->where('CanUpgrade', true)->mapWithKeys(fn ($p) => [
            $p->ID => [
                'checked'   => false,
                'qrNo'      => $p->QRNo,
                'name'      => $p->CustomerName,
                'fromAccom' => $p->DisplayAccom,
                'fare'      => (float) $p->CurrentFare,
                'toSchedId' => '',
                'opts'      => $p->Options->where('Left', '!==', 0)->pluck('TargetSchedID')->map(fn ($i) => (string) $i)->values()->all(),
            ],
        ]);

        $hay = $passengers->mapWithKeys(fn ($p) => [
            $p->ID => strtolower($p->CustomerName . ' ' . $p->QRNo),
        ]);

        $targetInfo = $targets->mapWithKeys(fn ($t) => [
            (string) $t->TargetSchedID => ['name' => $t->AccomName, 'fare' => (float) $t->Fare, 'left' => $t->Left],
        ]);
    @endphp

    <script>
        function tripUpgradePage() {
            return {
                /* ---- trip picker ---- */
                sel: {{ Js::from($selected) }},                    // the departure shown in the Trip / ETD / ETA boxes
                vesselId: {{ Js::from($selected ? (string) $selected['vessel_id'] : '') }},
                clientError: '',

                modalOpen: false,
                mVessel: '',
                mTrip: '',
                mDate: '',
                results: [],
                searching: false,
                searched: false,
                modalError: '',
                searchToken: 0,
                sortKey: 'etd',
                sortDir: 'asc',
                tripsUrl: {{ Js::from(route('booking-upgrade.trip.departures')) }},

                /* ---- passengers ---- */
                q: '',
                selectAll: false,
                confirmOpen: false,
                bulkTarget: '',
                rows: {{ Js::from($rowInit) }},
                hay: {{ Js::from($hay) }},
                targets: {{ Js::from($targetInfo) }},

                today() {
                    return new Date().toLocaleDateString('en-CA');      // YYYY-MM-DD
                },

                // changing the ferry clears the chosen trip
                onVesselChange() {
                    this.sel = null;
                },

                openModal() {
                    this.mVessel = this.vesselId;
                    this.mTrip   = this.sel ? String(this.sel.trip_id) : '';
                    this.mDate   = this.sel ? this.sel.date : this.today();
                    this.results = [];
                    this.searched = false;
                    this.modalError = '';
                    this.modalOpen = true;
                    this.searchTrips();
                },

                async searchTrips() {
                    if (!this.mDate) { this.modalError = 'Select a date.'; return; }

                    const token = ++this.searchToken;
                    this.searching = true;
                    this.modalError = '';
                    try {
                        const qs = new URLSearchParams({ date: this.mDate, trip_id: this.mTrip || 0, vessel_id: this.mVessel || 0 });
                        const res = await fetch(this.tripsUrl + '?' + qs, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        if (!res.ok) throw new Error();
                        const json = await res.json();
                        if (token !== this.searchToken) return;       // a newer search replaced this one
                        this.results = json.trips;
                        this.searched = true;
                    } catch (e) {
                        if (token === this.searchToken) this.modalError = 'Could not load the trips. Please try again.';
                    }
                    if (token === this.searchToken) this.searching = false;
                },

                sortBy(key) {
                    if (this.sortKey === key) this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                    else { this.sortKey = key; this.sortDir = 'asc'; }
                },

                sortMark(key) {
                    return this.sortKey === key ? (this.sortDir === 'asc' ? '▲' : '▼') : '↕';
                },

                get sortedResults() {
                    const k = this.sortKey, dir = this.sortDir === 'asc' ? 1 : -1;
                    return [...this.results].sort((a, b) => {
                        const x = a[k], y = b[k];
                        if (typeof x === 'boolean') return (Number(x) - Number(y)) * dir;
                        return String(x).localeCompare(String(y)) * dir;
                    });
                },

                pick(row) {
                    if (!row.is_active) return;
                    this.sel = row;
                    this.vesselId = String(row.vessel_id);
                    this.modalOpen = false;
                },

                /* ---- passenger list ---- */
                matches(id) {
                    const q = this.q.trim().toLowerCase();
                    return !q || (this.hay[id] || '').includes(q);
                },

                // rows that are on screen and can be upgraded
                visibleIds() {
                    return Object.keys(this.rows).filter(id => this.matches(id));
                },

                toggleAll() {
                    this.visibleIds().forEach(id => { this.rows[id].checked = this.selectAll; });
                    this.clientError = '';
                },

                syncSelectAll() {
                    const ids = this.visibleIds();
                    this.selectAll = ids.length > 0 && ids.every(id => this.rows[id].checked);
                    this.clientError = '';
                },

                onSchedChange(id) {
                    const row = this.rows[id];
                    this.clientError = '';
                    if (!row) return;
                    row.checked = row.toSchedId !== '';
                    this.syncSelectAll();
                },

                // same accommodation for every checked passenger it is an upgrade for
                applyBulk() {
                    this.clientError = '';
                    if (!this.bulkTarget) { this.clientError = 'Select the accommodation to upgrade to first.'; return; }

                    let done = 0, skipped = 0;
                    Object.keys(this.rows).forEach(id => {
                        const r = this.rows[id];
                        if (!r.checked) return;
                        if (r.opts.includes(this.bulkTarget)) { r.toSchedId = this.bulkTarget; done++; }
                        else skipped++;
                    });

                    if (done === 0 && skipped === 0) this.clientError = 'Check at least one passenger first.';
                    else if (skipped > 0) this.clientError = skipped + ' checked passenger(s) were left unchanged: that accommodation is not an upgrade for them (or has no seats).';
                },

                getUpgradeFee(id) {
                    const row = this.rows[id];
                    if (!row || !row.toSchedId) return 0;
                    const t = this.targets[row.toSchedId];
                    if (!t) return 0;
                    return Math.max(0, Number(t.fare) - Number(row.fare || 0));
                },

                get selectedCount() {
                    return Object.values(this.rows).filter(r => r.checked).length;
                },

                get selectedPassengers() {
                    return Object.keys(this.rows)
                        .filter(id => this.rows[id].checked)
                        .map(id => {
                            const r = this.rows[id];
                            const t = this.targets[r.toSchedId];
                            return {
                                id,
                                qrNo: r.qrNo,
                                name: r.name,
                                fromAccom: r.fromAccom,
                                toAccomName: t ? t.name : '—',
                                fee: this.getUpgradeFee(id),
                            };
                        });
                },

                get totalUpgradeFee() {
                    return Object.keys(this.rows).reduce((sum, id) => {
                        return this.rows[id].checked ? sum + this.getUpgradeFee(id) : sum;
                    }, 0);
                },

                openConfirm() {
                    this.clientError = '';
                    if (this.selectedCount === 0) return;

                    if (Object.values(this.rows).some(r => r.checked && !r.toSchedId)) {
                        this.clientError = 'Please select a target accommodation ("Upgrade To") for every checked passenger.';
                        return;
                    }

                    // seats: passengers going to the same accommodation must fit in what is left
                    const wanted = {};
                    Object.values(this.rows).forEach(r => {
                        if (r.checked && r.toSchedId) wanted[r.toSchedId] = (wanted[r.toSchedId] || 0) + 1;
                    });
                    for (const sid of Object.keys(wanted)) {
                        const t = this.targets[sid];
                        if (t && t.left !== null && wanted[sid] > t.left) {
                            this.clientError = 'Not enough seats in ' + t.name + ': ' + wanted[sid] + ' selected, ' + t.left + ' left.';
                            return;
                        }
                    }

                    this.confirmOpen = true;
                },

                submitUpgrade() {
                    this.confirmOpen = false;
                    window.Loader && Loader.show('Processing upgrade…');
                    this.$refs.upgradeForm.submit();
                }
            };
        }
    </script>
</x-app-layout>
@php
    $glass  = 'glass rounded-2xl';
    $select = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm [&>option]:text-slate-900';
    $input  = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight tracking-tight t-text">
            {{ __('Upgrade via QRNo') }}
        </h2>
    </x-slot>

    <div x-data="qrnoUpgradePage()" class="py-6">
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

            {{-- Search Card --}}
            <div class="{{ $glass }} p-5 lg:col-span-12">
                <form method="GET" action="{{ route('booking-upgrade.qrno.index') }}"
                      onsubmit="window.Loader && Loader.show('Searching booking…')"
                      class="flex flex-wrap items-end gap-4">
                    <label class="t-muted block w-full text-[13px] font-medium sm:w-96">
                        QR Number
                        <input type="text"
                               name="qr_no"
                               value="{{ $qrNo }}"
                               autofocus
                               required
                               placeholder="Enter or scan QRNo (e.g. QR-PGOS363-20230404-Ec69vfB)"
                               class="{{ $input }} font-mono">
                    </label>

                    <button type="submit"
                            class="h-9 rounded-lg bg-sky-600 px-5 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                        Search
                    </button>

                    @if ($qrNo !== '')
                        <a href="{{ route('booking-upgrade.qrno.index') }}"
                           class="t-text inline-flex h-9 items-center rounded-lg border t-ring px-4 text-sm font-semibold transition hover:bg-[color:var(--hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                            Clear
                        </a>
                    @endif
                </form>
            </div>

            @if ($qrNo !== '')
                <form x-ref="upgradeForm"
                      method="POST"
                      action="{{ route('booking-upgrade.qrno.store') }}"
                      class="grid gap-4 lg:col-span-12">
                    @csrf
                    <input type="hidden" name="qr_no" value="{{ $qrNo }}">

                    {{-- Toolbar: Passenger Count & Select All --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 px-1">
                        <div class="flex items-center gap-4">
                            <span class="t-text text-sm font-bold">
                                Passenger Count: {{ $passengers->count() }}
                            </span>

                            @if ($passengers->isNotEmpty())
                                <label class="t-text inline-flex cursor-pointer select-none items-center gap-2 text-sm font-semibold">
                                    <input type="checkbox"
                                           x-model="selectAll"
                                           @change="toggleAll()"
                                           class="h-4 w-4 rounded border-slate-400 text-sky-600 focus:ring-sky-400">
                                    <span>Select All</span>
                                </label>
                            @endif
                        </div>

                        @if ($passengers->isNotEmpty())
                            <div class="t-text text-sm font-bold">
                                Selected: <span x-text="selectedCount">0</span>
                                <span class="t-muted mx-2">|</span>
                                Total Upgrade Fee: <span class="text-sky-500">₱<span x-text="totalUpgradeFee.toFixed(2)">0.00</span></span>
                            </div>
                        @endif
                    </div>

                    {{-- Passengers Table Card --}}
                    <div class="{{ $glass }} overflow-hidden">
                        <div class="overflow-auto">
                            <table class="w-full min-w-[68rem] text-left text-sm">
                                <thead class="bg-blue-950 text-white">
                                    <tr>
                                        <th class="w-16 px-4 py-3 text-center font-bold">Select</th>
                                        <th class="px-4 py-3 font-bold">ETD</th>
                                        <th class="px-4 py-3 font-bold">QR No</th>
                                        <th class="px-4 py-3 font-bold">Customer Name</th>
                                        <th class="px-4 py-3 text-center font-bold">Type</th>
                                        <th class="px-4 py-3 text-center font-bold">Accommodation</th>
                                        <th class="px-4 py-3 text-right font-bold">Fare</th>
                                        <th class="px-4 py-3 text-center font-bold">Status</th>
                                        <th class="w-56 px-4 py-3 font-bold">Upgrade To</th>
                                        <th class="w-36 px-4 py-3 text-right font-bold">Upgrade Fee</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($passengers as $p)
                                        @php
                                            $currentFare = (float) $p->CurrentBookedFare;
                                            // Same ETD, TripID, VesselID active schedule options
                                            $schedOptions = $scheduleOptionsBySchedId[(int) $p->SchedID] ?? collect();
                                            $canUpgrade = $schedOptions->isNotEmpty() && in_array((int) $p->Status, [1, 4, 6]);
                                            $etdFormatted = $p->ETD
                                                ? \Carbon\Carbon::parse($p->ETD)->format('M d, Y h:i A')
                                                : '—';
                                        @endphp
                                        <tr class="border-b t-divider transition hover:bg-[color:var(--hover)]"
                                            :class="rows[{{ $p->ID }}]?.checked ? 'bg-[color:var(--hover)]' : ''">

                                            {{-- Select --}}
                                            <td class="px-4 py-2.5 text-center">
                                                @if ($canUpgrade)
                                                    <input type="checkbox"
                                                           name="selected[]"
                                                           value="{{ $p->ID }}"
                                                           x-model="rows[{{ $p->ID }}].checked"
                                                           @change="syncSelectAll()"
                                                           class="h-4 w-4 rounded border-slate-400 text-sky-600 focus:ring-sky-400">
                                                @else
                                                    <input type="checkbox" disabled class="h-4 w-4 rounded opacity-40">
                                                @endif
                                            </td>

                                            {{-- ETD --}}
                                            <td class="t-muted whitespace-nowrap px-4 py-2.5">{{ $etdFormatted }}</td>

                                            {{-- QR No --}}
                                            <td class="max-w-[175px] break-all px-4 py-2.5 font-mono text-xs">{{ $p->QRNo }}</td>

                                            {{-- Customer Name --}}
                                            <td class="whitespace-nowrap px-4 py-2.5 font-semibold">{{ $p->CustomerName }}</td>

                                            {{-- CustomerType --}}
                                            <td class="px-4 py-2.5 text-center">
                                                <span class="inline-block rounded-full border t-ring px-2.5 py-0.5 text-xs font-semibold">
                                                    {{ strtoupper($p->CustomerType ?? 'REGULAR') }}
                                                </span>
                                            </td>

                                            {{-- Accommodation --}}
                                            <td class="whitespace-nowrap px-4 py-2.5 text-center font-medium">{{ $p->DisplayAccom }}</td>

                                            {{-- Fare --}}
                                            <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold">{{ number_format($currentFare, 2) }}</td>

                                            {{-- Status --}}
                                            <td class="px-4 py-2.5 text-center">
                                                <span class="inline-block rounded-full border t-ring px-2.5 py-0.5 text-xs font-semibold">
                                                    {{ $p->StatusLabel }}
                                                </span>
                                            </td>

                                            {{-- Upgrade To (Same ETD, TripID, VesselID) --}}
                                            <td class="px-4 py-2">
                                                @if ($canUpgrade)
                                                    <select name="upgrades[{{ $p->ID }}][to_sched_id]"
                                                            x-model="rows[{{ $p->ID }}].toSchedId"
                                                            @change="onSchedChange({{ $p->ID }})"
                                                            class="t-input block h-9 w-full rounded-lg px-2.5 text-xs [&>option]:text-slate-900">
                                                        <option value="">Select Accom.</option>
                                                        @foreach ($schedOptions as $opt)
                                                            <option value="{{ $opt->TargetSchedID }}">
                                                                {{ $opt->AccomName }} ({{ number_format((float) $opt->Fare, 2) }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <span class="t-muted text-xs">No other accom. on trip</span>
                                                @endif
                                            </td>

                                            {{-- Upgrade Fee --}}
                                            <td class="px-4 py-2">
                                                <input type="text"
                                                       readonly
                                                       :value="getUpgradeFee({{ $p->ID }})"
                                                       class="t-input block h-9 w-full cursor-default rounded-lg bg-white/5 px-2.5 text-right text-xs font-semibold">
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="t-muted p-6 text-center text-sm">
                                                No passengers found for QR No <span class="t-text font-mono font-semibold">{{ $qrNo }}</span>.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Payment Details & Action Card --}}
                    @if ($passengers->isNotEmpty())
                        <div class="{{ $glass }} flex flex-wrap items-end justify-between gap-4 p-5">
                            <div class="flex flex-wrap items-end gap-4">
                                <label class="t-muted block w-full text-[13px] font-medium sm:w-52">
                                    Payment Type
                                    <select name="upgrade_payment_type" class="{{ $select }}">
                                        @foreach ($paymentTypes as $pt)
                                            <option value="{{ $pt->ID }}">{{ $pt->PaymentType }}</option>
                                        @endforeach
                                    </select>
                                </label>

                                <label class="t-muted block w-full text-[13px] font-medium sm:w-48">
                                    OR / Ref No.
                                    <input type="text"
                                           name="upgrade_ref_no"
                                           placeholder="Optional"
                                           class="{{ $input }}">
                                </label>

                                <label class="t-muted block w-full text-[13px] font-medium sm:w-64">
                                    Remarks
                                    <input type="text"
                                           name="upgrade_remarks"
                                           placeholder="Optional"
                                           class="{{ $input }}">
                                </label>
                            </div>

                            <div class="flex items-center gap-3">
                                <div class="text-right">
                                    <div class="t-muted text-xs font-medium">Total Upgrade Fee</div>
                                    <div class="t-text text-lg font-bold">
                                        ₱<span x-text="totalUpgradeFee.toFixed(2)">0.00</span>
                                    </div>
                                </div>

                                <a href="{{ route('booking-upgrade.qrno.index') }}"
                                   class="t-text inline-flex h-9 items-center rounded-lg border t-ring px-4 text-sm font-semibold transition hover:bg-[color:var(--hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                                    Cancel
                                </a>

                                <button type="button"
                                        @click="openConfirm()"
                                        :disabled="selectedCount === 0"
                                        :class="selectedCount === 0 ? 'opacity-50 cursor-not-allowed' : ''"
                                        class="h-9 rounded-lg bg-sky-600 px-5 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                                    Upgrade
                                </button>
                            </div>
                        </div>
                    @endif
                </form>
            @endif

        </div>

        {{-- Downgrade Not Applicable Prompt Modal --}}
        <div x-show="downgradeModalOpen"
             x-cloak
             @keydown.escape.window="downgradeModalOpen = false"
             class="fixed inset-0 z-[75] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="downgradeModalTitle">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="downgradeModalOpen = false"></div>

            <div class="glass relative w-full max-w-md overflow-hidden rounded-2xl p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 id="downgradeModalTitle" class="text-base font-bold text-amber-400">Downgrading Not Applicable</h3>
                    <button type="button" @click="downgradeModalOpen = false" aria-label="Close"
                            class="t-muted rounded-lg p-1 transition hover:bg-[color:var(--hover)]">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                <p class="t-text mt-2.5 text-sm leading-relaxed" x-text="downgradeMessage"></p>

                <div class="mt-5 flex justify-end">
                    <button type="button"
                            @click="downgradeModalOpen = false"
                            class="h-9 rounded-lg bg-sky-600 px-5 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                        OK
                    </button>
                </div>
            </div>
        </div>

        {{-- Confirm Upgrade Modal --}}
        <div x-show="confirmOpen"
             x-cloak
             @keydown.escape.window="confirmOpen = false"
             class="fixed inset-0 z-[70] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="confirmUpgradeTitle">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="confirmOpen = false"></div>

            <div class="glass relative flex max-h-[85vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl p-5">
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

                {{-- Selected Passengers Summary Table --}}
                <div class="mt-4 overflow-auto rounded-xl border t-ring">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-blue-950 text-white">
                            <tr>
                                <th class="px-3 py-2 font-bold">QR No</th>
                                <th class="px-3 py-2 font-bold">Customer Name</th>
                                <th class="px-3 py-2 text-center font-bold">Customer Type</th>
                                <th class="px-3 py-2 font-bold">Upgrade To</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="item in selectedPassengers" :key="item.id">
                                <tr class="border-b t-divider last:border-b-0">
                                    <td class="whitespace-nowrap px-3 py-2 font-mono" x-text="item.qrNo"></td>
                                    <td class="whitespace-nowrap px-3 py-2 font-semibold" x-text="item.name"></td>
                                    <td class="px-3 py-2 text-center">
                                        <span class="inline-block rounded-full border t-ring px-2 py-0.5 text-[11px] font-semibold"
                                              x-text="item.customerType"></span>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 font-medium" x-text="item.toAccomName"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button"
                            @click="confirmOpen = false"
                            class="t-text h-9 rounded-lg border t-ring px-4 text-sm font-semibold transition hover:bg-[color:var(--hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                        Cancel
                    </button>
                    <button type="button"
                            @click="submitUpgrade()"
                            class="h-9 rounded-lg bg-sky-600 px-4 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                        Confirm Upgrade
                    </button>
                </div>
            </div>
        </div>
    </div>

    @php
        $rowInit = $passengers->mapWithKeys(function ($p) {
            return [
                $p->ID => [
                    'checked'      => false,
                    'qrNo'         => $p->QRNo,
                    'name'         => $p->CustomerName,
                    'customerType' => strtoupper($p->CustomerType ?? 'REGULAR'),
                    'currentAccom' => $p->DisplayAccom,
                    'fare'         => (float) $p->CurrentBookedFare,
                    'toSchedId'    => '',
                ],
            ];
        });

        $flatSchedOptions = collect($scheduleOptionsBySchedId)->flatten(1);
        $schedFares = $flatSchedOptions->pluck('Fare', 'TargetSchedID')->map(fn ($v) => (float) $v);
        $schedAccomNames = $flatSchedOptions->pluck('AccomName', 'TargetSchedID');
    @endphp

    <script>
        function qrnoUpgradePage() {
            return {
                selectAll: false,
                confirmOpen: false,
                downgradeModalOpen: false,
                downgradeMessage: '',
                clientError: '',
                rows: {{ Js::from($rowInit) }},
                schedFares: {{ Js::from($schedFares) }},
                schedAccomNames: {{ Js::from($schedAccomNames) }},

                toggleAll() {
                    Object.keys(this.rows).forEach(id => {
                        this.rows[id].checked = this.selectAll;
                    });
                    this.clientError = '';
                },

                syncSelectAll() {
                    const ids = Object.keys(this.rows);
                    this.selectAll = ids.length > 0 && ids.every(id => this.rows[id].checked);
                    this.clientError = '';
                },

                onSchedChange(id) {
                    const row = this.rows[id];
                    this.clientError = '';

                    if (!row || row.toSchedId === '') {
                        return;
                    }

                    const newFare = Number(this.schedFares[row.toSchedId] || 0);
                    const currentFare = Number(row.fare || 0);
                    const targetName = this.schedAccomNames[row.toSchedId] || 'selected accommodation';

                    // Downgrade or same-fare check
                    if (newFare <= currentFare) {
                        this.downgradeMessage = `Downgrading is not applicable. "${targetName}" (₱${newFare.toFixed(2)}) has a fare equal to or lower than ${row.name}'s current booked accommodation "${row.currentAccom}" (₱${currentFare.toFixed(2)}). Please select a higher-tier accommodation.`;
                        this.downgradeModalOpen = true;
                        row.toSchedId = '';
                        row.checked = false;
                        this.syncSelectAll();
                        return;
                    }

                    row.checked = true;
                    this.syncSelectAll();
                },

                getUpgradeFee(id) {
                    const row = this.rows[id];
                    if (!row || !row.toSchedId) return '0.00';
                    const newFare = Number(this.schedFares[row.toSchedId] || 0);
                    const currentFare = Number(row.fare || 0);
                    if (newFare <= currentFare) return '0.00';
                    return (newFare - currentFare).toFixed(2);
                },

                get selectedCount() {
                    return Object.values(this.rows).filter(r => r.checked).length;
                },

                get selectedPassengers() {
                    return Object.keys(this.rows)
                        .filter(id => this.rows[id].checked)
                        .map(id => {
                            const r = this.rows[id];
                            return {
                                id,
                                qrNo: r.qrNo,
                                name: r.name,
                                customerType: r.customerType,
                                toAccomName: this.schedAccomNames[r.toSchedId] || '—',
                            };
                        });
                },

                get totalUpgradeFee() {
                    return Object.keys(this.rows).reduce((sum, id) => {
                        if (!this.rows[id].checked) return sum;
                        return sum + Number(this.getUpgradeFee(id));
                    }, 0);
                },

                openConfirm() {
                    this.clientError = '';
                    if (this.selectedCount === 0) return;

                    const missingAccom = Object.values(this.rows).some(r => r.checked && !r.toSchedId);
                    if (missingAccom) {
                        this.clientError = 'Please select a target accommodation ("Upgrade To") for every checked passenger.';
                        return;
                    }

                    const hasDowngrade = Object.values(this.rows).some(r => {
                        if (!r.checked || !r.toSchedId) return false;
                        return Number(this.schedFares[r.toSchedId] || 0) <= Number(r.fare || 0);
                    });
                    if (hasDowngrade) {
                        this.downgradeMessage = 'Downgrading is not applicable. One or more selected accommodations do not exceed the passenger’s current booked fare.';
                        this.downgradeModalOpen = true;
                        return;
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
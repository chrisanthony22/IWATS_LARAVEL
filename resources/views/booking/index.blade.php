@php
    $glass = 'glass rounded-2xl';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight tracking-tight t-text">{{ __('New Booking') }}</h2>
    </x-slot>

    <style>
        .bk-grid  { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); align-items: end; }
        .bk-lbl   { display: block; font-size: .8125rem; font-weight: 600; color: var(--muted); }
        .bk-in    { display: block; width: 100%; height: 2.25rem; margin-top: .25rem; padding: 0 .75rem; font-size: .875rem; border-radius: .5rem; }
        .bk-btn   { height: 2.25rem; padding: 0 1.1rem; font-size: .8125rem; font-weight: 700; border-radius: .6rem; background: #0284c7; color: #fff; white-space: nowrap; }
        .bk-btn:hover { background: #0369a1; }
        .bk-btn:disabled { opacity: .5; cursor: not-allowed; }
        .bk-btn.line { background: transparent; color: var(--accent); border: 1px solid var(--accent); }
        .bk-btn.line:hover { background: var(--hover); }
        .bk-btn.sm { height: 1.75rem; padding: 0 .7rem; font-size: .75rem; }
        .bk-btn.red { background: #dc2626; }
        .bk-tbl   { width: 100%; font-size: .8125rem; text-align: left; border-collapse: collapse; }
        .bk-tbl th { padding: .5rem .6rem; background: var(--th-bg); color: var(--muted); font-weight: 700; white-space: nowrap; }
        .bk-tbl td { padding: .45rem .6rem; border-top: 1px solid var(--card-border); vertical-align: middle; }
        .bk-tbl tr.is-sel td { background: var(--hover); }
        .bk-err   { font-size: .8125rem; font-weight: 600; color: #ef4444; }
        .bk-ok    { font-size: .8125rem; font-weight: 600; color: #10b981; }
        .bk-sec   { font-size: 1rem; font-weight: 800; margin-bottom: .75rem; }
        .bk-box   { border: 1px solid var(--card-border); border-radius: .875rem; padding: 1rem; }
        .bk-modal { position: fixed; inset: 0; z-index: 70; display: flex; align-items: center; justify-content: center; padding: 1rem; }
        .bk-back  { position: absolute; inset: 0; background: rgba(15,23,42,.6); backdrop-filter: blur(3px); }
        .bk-panel { position: relative; width: 100%; max-width: 34rem; max-height: 90vh; overflow: auto; padding: 1.25rem; border-radius: 1.25rem; color: var(--text); }
        .bk-row   { display: flex; justify-content: space-between; gap: 1rem; padding: .3rem 0; font-size: .875rem; }
        .bk-num   { font-variant-numeric: tabular-nums; white-space: nowrap; }
    </style>

    <div x-data="bookingPage(@js([
            'urls' => [
                'departures' => route('booking.departures'), 'types' => route('booking.types'),
                'models' => route('booking.models'), 'vehicle' => route('booking.vehicle'),
                'quote' => route('booking.quote'), 'store' => route('booking.store'),
            ],
            'csrf' => csrf_token(),
            'routes' => $routes, 'reverse' => (object) $reverse, 'brands' => $brands, 'payTypes' => $payTypes,
            'withReference' => $agent ? (int) $agent->WithReference === 1 : false,
            'refTypes' => [2, 3, 4, 9, 10],
            'noId' => config('booking.no_id_types'), 'fileOnly' => config('booking.file_only_types'),
            'balance' => $balance, 'today' => now('Asia/Manila')->toDateString(),
        ]))" class="py-6">
        <div class="mx-auto grid max-w-7xl gap-4 px-4 sm:px-6 lg:px-8">

            @unless ($agent)
                <div class="{{ $glass }} border border-amber-500/60 px-5 py-3 text-sm font-bold">
                    Your account is not linked to an agent or terminal. Ask an administrator to assign one.
                </div>
            @endunless

            {{-- ===== finished ===== --}}
            <template x-if="done">
                <div class="{{ $glass }} p-5">
                    <p class="bk-ok" style="font-size:1rem">Booking saved.</p>
                    <div class="mt-3">
                        <template x-for="l in done.legs" :key="l.code">
                            <div class="bk-row"><span><b x-text="l.code"></b> · <span x-text="l.etd"></span></span><b class="bk-num" x-text="money(l.net)"></b></div>
                        </template>
                        <div class="bk-row"><span class="t-muted">Load deducted</span><b class="bk-num" x-text="money(done.deducted)"></b></div>
                        <div class="bk-row"><span class="t-muted">Load balance now</span><b class="bk-num" x-text="money(done.balance)"></b></div>
                    </div>
                    <p class="t-muted mt-2 text-xs">Printing of tickets is not part of this screen yet.</p>
                    <button type="button" class="bk-btn mt-4" onclick="location.reload()">New booking</button>
                </div>
            </template>

            <div x-show="!done" class="grid gap-4">

                {{-- ===== 1. trip search ===== --}}
                <div class="{{ $glass }} p-5">
                    <p class="bk-sec">1. Trip Joy Magdato</p>

                    <div class="flex flex-wrap items-center gap-5 text-sm font-semibold">
                        <label class="inline-flex items-center gap-2"><input type="radio" value="one" x-model="tripType" @change="resetLegs()"> One way</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" value="round" x-model="tripType" @change="resetLegs()"> Round trip</label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" x-model="withVehicle" @change="resetLegs()"> Include a vehicle</label>
                        <span class="t-muted text-xs">Load balance: <b class="bk-num" x-text="money(cfg.balance)"></b></span>
                    </div>

                    <div class="bk-grid mt-4">
                        <label class="bk-lbl">Route
                            <select class="t-input bk-in" x-model="routeId" @change="onRoute()">
                                <option value="">Select route</option>
                                <template x-for="r in cfg.routes" :key="r.id"><option :value="r.id" x-text="r.name"></option></template>
                            </select>
                        </label>
                        <label class="bk-lbl">Date
                            <input type="date" class="t-input bk-in" x-model="date" :min="cfg.today">
                        </label>
                    </div>

                    <div class="bk-grid mt-4" x-show="tripType === 'round'" x-cloak>
                        <label class="bk-lbl">Return route
                            <select class="t-input bk-in" x-model="retRouteId">
                                <option value="">Select return route</option>
                                <template x-for="r in cfg.routes" :key="r.id"><option :value="r.id" x-text="r.name"></option></template>
                            </select>
                        </label>
                        <label class="bk-lbl">Return date
                            <input type="date" class="t-input bk-in" x-model="retDate" :min="date || cfg.today">
                        </label>
                    </div>

                    <div class="mt-4 flex items-center gap-3">
                        <button type="button" class="bk-btn" :disabled="loading" @click="search()" x-text="loading ? 'Searching…' : 'Search'"></button>
                        <span class="bk-err" x-text="err"></span>
                    </div>
                </div>

                {{-- ===== 2. departures (one card per leg) ===== --}}
                <template x-for="L in legList" :key="L">
                    <div class="{{ $glass }} p-5" x-show="legs[L].loaded">
                        <p class="bk-sec" x-text="(L === 'out' ? '2. Outbound: ' : '2. Return: ') + routeName(L) + ' · ' + dateText(L)"></p>

                        <p class="t-muted text-sm" x-show="!legs[L].groups.length">No departures found for this date.</p>

                        <div class="overflow-auto" x-show="legs[L].groups.length">
                            <table class="bk-tbl">
                                <thead><tr><th>Vessel</th><th>ETD</th><th>ETA</th><th>Accommodation</th><th></th></tr></thead>
                                <tbody>
                                    <template x-for="g in legs[L].groups" :key="g.key">
                                        <tr :class="legs[L].selKey === g.key ? 'is-sel' : ''">
                                            <td x-text="g.vessel"></td>
                                            <td class="bk-num" x-text="g.etd_text"></td>
                                            <td class="bk-num" x-text="g.eta_text"></td>
                                            <td>
                                                <select class="t-input" style="height:2rem;border-radius:.5rem;padding:0 .5rem;font-size:.8125rem" x-model="g.accomId" @change="refreshTypes()">
                                                    <template x-for="a in g.accoms" :key="a.id">
                                                        <option :value="a.id" :disabled="a.left === 0" x-text="a.name + ' · ' + money(a.fare) + ' · ' + a.left + ' left'"></option>
                                                    </template>
                                                </select>
                                            </td>
                                            <td>
                                                <button type="button" class="bk-btn sm" x-show="g.can_book" @click="pick(L, g)"
                                                        x-text="legs[L].selKey === g.key ? 'Selected' : 'Select'"></button>
                                                <span class="t-muted text-xs" x-show="!g.can_book">Cannot be booked</span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>

                {{-- ===== 3. passengers ===== --}}
                <div class="{{ $glass }} p-5" x-show="ready" x-cloak>
                    <p class="bk-sec">3. Passengers</p>
                    <p class="t-muted mb-3 text-xs" x-show="withVehicle">The driver and helpers are added in the vehicle section. Add other passengers here, or leave this empty.</p>

                    <div class="bk-box">
                        <div class="bk-grid">
                            <label class="bk-lbl">Full name <input class="t-input bk-in" x-model="np.name" maxlength="150"></label>
                            <label class="bk-lbl">Gender
                                <select class="t-input bk-in" x-model="np.gender"><option value="">Select</option><option>Male</option><option>Female</option></select>
                            </label>
                            <label class="bk-lbl">Birthdate <input type="date" class="t-input bk-in" x-model="np.birthdate" @change="fromBirth()"></label>
                            <label class="bk-lbl">Age <input type="number" min="0" max="130" class="t-input bk-in" x-model="np.age" @input="suggestType()"></label>
                            <label class="bk-lbl">Contact no. / email <input class="t-input bk-in" x-model="np.contact" maxlength="50"></label>
                            <label class="bk-lbl">Passenger type
                                <select class="t-input bk-in" x-model="np.type">
                                    <option value="">Select type</option>
                                    <template x-for="t in types" :key="t.name"><option :value="t.name" x-text="t.name"></option></template>
                                </select>
                            </label>
                            <label class="bk-lbl">Address <input class="t-input bk-in" x-model="np.address" maxlength="50"></label>
                            <label class="bk-lbl" x-show="needsIdNo(np.type)">ID number <input class="t-input bk-in" x-model="np.id_no" maxlength="150"></label>
                            <label class="bk-lbl" x-show="needsFile(np.type)">Upload ID (JPG, PNG, PDF)
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="t-input bk-in" style="padding-top:.35rem" x-ref="paxFile" @change="np.file = $event.target.files[0] || null">
                            </label>
                        </div>
                        <div class="mt-3 flex items-center gap-3">
                            <button type="button" class="bk-btn" @click="addPax()">Add passenger</button>
                            <span class="bk-err" x-text="paxErr"></span>
                        </div>
                    </div>

                    <div class="mt-4 overflow-auto" x-show="pax.length">
                        <table class="bk-tbl">
                            <thead><tr><th>#</th><th>Name</th><th>Gender</th><th>Age</th><th>Type</th><th>Contact</th><th>ID</th><th></th></tr></thead>
                            <tbody>
                                <template x-for="(p, i) in pax" :key="p.key">
                                    <tr>
                                        <td x-text="i + 1"></td><td x-text="p.name"></td><td x-text="p.gender"></td><td x-text="p.age"></td>
                                        <td x-text="p.type"></td><td x-text="p.contact"></td>
                                        <td x-text="p.file ? p.file.name : '-'"></td>
                                        <td><button type="button" class="bk-btn sm red" @click="pax.splice(i, 1)">Remove</button></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- ===== 4. vehicle ===== --}}
                <div class="{{ $glass }} p-5" x-show="ready && withVehicle" x-cloak>
                    <p class="bk-sec">4. Vehicle</p>
                    <div class="bk-grid">
                        <label class="bk-lbl">Brand
                            <select class="t-input bk-in" x-model="veh.brand" @change="onBrand()">
                                <option value="">Select brand</option>
                                <template x-for="b in cfg.brands" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                            </select>
                        </label>
                        <label class="bk-lbl">Model
                            <select class="t-input bk-in" x-model="veh.model" @change="onModel()">
                                <option value="">Select model</option>
                                <template x-for="m in models" :key="m"><option :value="m" x-text="m"></option></template>
                            </select>
                        </label>
                        <label class="bk-lbl">Category <input class="t-input bk-in" readonly :value="veh.info ? veh.info.category : ''"></label>
                        <label class="bk-lbl">Price (outbound) <input class="t-input bk-in" readonly :value="veh.info ? money(veh.info.price) : ''"></label>
                        <label class="bk-lbl">Plate number <input class="t-input bk-in" x-model="veh.plate" maxlength="20"></label>
                        <label class="bk-lbl">Shipper name <input class="t-input bk-in" x-model="veh.shipper" maxlength="100"></label>
                        <label class="bk-lbl">Upload OR/CR (JPG, PNG, PDF)
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="t-input bk-in" style="padding-top:.35rem" @change="veh.file = $event.target.files[0] || null">
                        </label>
                    </div>
                    <p class="bk-err mt-2" x-text="veh.infoErr"></p>

                    <p class="bk-sec mt-5">Driver</p>
                    <div class="bk-grid">
                        <label class="bk-lbl">Full name <input class="t-input bk-in" x-model="veh.driver.name" maxlength="150"></label>
                        <label class="bk-lbl">Age <input type="number" min="0" max="130" class="t-input bk-in" x-model="veh.driver.age"></label>
                        <label class="bk-lbl">Address <input class="t-input bk-in" x-model="veh.driver.address" maxlength="50"></label>
                        <label class="bk-lbl">Contact <input class="t-input bk-in" x-model="veh.driver.contact" maxlength="50"></label>
                        <label class="bk-lbl">Accommodation
                            <select class="t-input bk-in" x-model="veh.driver.accom">
                                <template x-for="n in accomNames()" :key="n"><option :value="n" x-text="n"></option></template>
                            </select>
                        </label>
                    </div>

                    <div class="mt-5 flex items-center gap-3">
                        <p class="bk-sec" style="margin:0">Helpers</p>
                        <span class="t-muted text-xs" x-text="'up to ' + maxHelpers() + ' for this vehicle'"></span>
                        <button type="button" class="bk-btn sm" x-show="veh.helpers.length < maxHelpers()" @click="addHelper()">Add helper</button>
                    </div>
                    <template x-for="(h, i) in veh.helpers" :key="i">
                        <div class="bk-box mt-3">
                            <div class="bk-grid">
                                <label class="bk-lbl">Full name <input class="t-input bk-in" x-model="h.name" maxlength="150"></label>
                                <label class="bk-lbl">Age <input type="number" min="0" max="130" class="t-input bk-in" x-model="h.age"></label>
                                <label class="bk-lbl">Address <input class="t-input bk-in" x-model="h.address" maxlength="50"></label>
                                <label class="bk-lbl">Contact <input class="t-input bk-in" x-model="h.contact" maxlength="50"></label>
                                <label class="bk-lbl">Accommodation
                                    <select class="t-input bk-in" x-model="h.accom">
                                        <template x-for="n in accomNames()" :key="n"><option :value="n" x-text="n"></option></template>
                                    </select>
                                </label>
                                <div><button type="button" class="bk-btn sm red" @click="veh.helpers.splice(i, 1)">Remove</button></div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- ===== 5. payment ===== --}}
                <div class="{{ $glass }} p-5" x-show="ready" x-cloak>
                    <p class="bk-sec">5. Payment</p>
                    <div class="bk-grid">
                        <label class="bk-lbl" x-show="cfg.withReference">Payment type
                            <select class="t-input bk-in" x-model.number="payType">
                                <template x-for="p in cfg.payTypes" :key="p.id"><option :value="p.id" x-text="p.name"></option></template>
                            </select>
                        </label>
                        <label class="bk-lbl" x-show="cfg.refTypes.includes(Number(payType)) && cfg.withReference">Reference number
                            <input class="t-input bk-in" x-model="reference" maxlength="50">
                        </label>
                    </div>
                    <p class="t-muted text-xs" x-show="!cfg.withReference">Payment is by cash for your account.</p>

                    <div class="mt-4 flex items-center gap-3">
                        <button type="button" class="bk-btn" :disabled="busy" @click="doReview()" x-text="busy ? 'Checking…' : 'Review booking'"></button>
                        <span class="bk-err" x-text="formErr"></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== review popup ===== --}}
        <div class="bk-modal" x-show="reviewOpen" x-cloak @keydown.escape.window="reviewOpen = false">
            <div class="bk-back" @click="reviewOpen = false"></div>
            <div class="glass bk-panel" x-show="review">
                <h3 class="text-base font-bold">Confirm booking</h3>
                <div class="mt-3">
                    <template x-for="l in (review ? review.legs : [])" :key="l.code">
                        <div class="bk-row"><span x-text="l.etd"></span><b class="bk-num" x-text="money(l.net)"></b></div>
                    </template>
                    <hr class="t-divider my-2">
                    <div class="bk-row"><span class="t-muted">Load to be deducted (after commission)</span><b class="bk-num" x-text="money(review ? review.deducted : 0)"></b></div>
                    <div class="bk-row"><span class="t-muted">Load balance now</span><b class="bk-num" x-text="money(review ? review.balance : 0)"></b></div>
                    <div class="bk-row"><span class="t-muted">Load balance after</span><b class="bk-num" x-text="money(review ? review.balance - review.deducted : 0)"></b></div>
                </div>
                <p class="t-muted mt-2 text-xs">After you confirm, the booking is final and subject to the shipping line's policies.</p>
                <p class="bk-err mt-2" x-text="formErr"></p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="bk-btn line" @click="reviewOpen = false">Back</button>
                    <button type="button" class="bk-btn" :disabled="busy" @click="doSave()" x-text="busy ? 'Saving…' : 'Confirm and pay'"></button>
                </div>
            </div>
        </div>
    </div>

    <script>
    function bookingPage(cfg) {
        const blankPax  = () => ({ name: '', gender: '', birthdate: '', age: '', contact: '', type: '', address: '', id_no: '', file: null });
        const blankCrew = () => ({ name: '', age: '', address: '', contact: '', accom: '' });
        const MAX_MB = 5, EXT = ['jpg', 'jpeg', 'png', 'pdf'];

        return {
            cfg,
            tripType: 'one', withVehicle: false,
            routeId: '', date: '', retRouteId: '', retDate: '',
            legs: { out: { groups: [], selKey: null, loaded: false }, ret: { groups: [], selKey: null, loaded: false } },
            loading: false, err: '',
            types: [], pax: [], np: blankPax(), nextKey: 1, paxErr: '',
            models: [], veh: { brand: '', model: '', plate: '', shipper: '', file: null, info: null, infoErr: '', driver: blankCrew(), helpers: [] },
            payType: 1, reference: '',
            review: null, reviewOpen: false, busy: false, done: null, formErr: '',

            /* ---------- helpers ---------- */
            money(n) { return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            get legList() { return this.tripType === 'round' ? ['out', 'ret'] : ['out']; },
            routeName(L) { const id = L === 'out' ? this.routeId : this.retRouteId; return (this.cfg.routes.find(r => String(r.id) === String(id)) || {}).name || ''; },
            dateText(L) { const d = L === 'out' ? this.date : this.retDate; return d ? new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : ''; },
            sel(L) { return this.legs[L].groups.find(g => g.key === this.legs[L].selKey) || null; },
            get ready() { return this.legList.every(L => this.sel(L)); },
            needsFile(t) { return t && !this.cfg.noId.includes(t.toUpperCase()); },
            needsIdNo(t) { return this.needsFile(t) && !this.cfg.fileOnly.includes(t.toUpperCase()); },

            /* ---------- trip search ---------- */
            onRoute() { this.retRouteId = this.cfg.reverse[this.routeId] ? String(this.cfg.reverse[this.routeId]) : this.retRouteId; },
            resetLegs() {
                ['out', 'ret'].forEach(L => { this.legs[L] = { groups: [], selKey: null, loaded: false }; });
                this.types = []; this.err = '';
            },
            async loadLeg(L, trip, date) {
                const qs = new URLSearchParams({ trip_id: trip, date, vehicle: this.withVehicle ? 1 : 0 });
                const res = await fetch(this.cfg.urls.departures + '?' + qs, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('Could not load the departures.');
                const d = await res.json();
                d.groups.forEach(g => { const a = g.accoms.find(x => x.left > 0) || g.accoms[0]; g.accomId = a ? String(a.id) : ''; });
                this.legs[L] = { groups: d.groups, selKey: null, loaded: true };
            },
            async search() {
                this.err = ''; this.resetLegs();
                if (!this.routeId || !this.date) { this.err = 'Choose a route and a date.'; return; }
                if (this.tripType === 'round') {
                    if (!this.retRouteId || !this.retDate) { this.err = 'Choose the return route and date.'; return; }
                    if (this.retDate < this.date) { this.err = 'The return date cannot be before the outbound date.'; return; }
                }
                this.loading = true;
                window.Loader && Loader.show('Searching trips…');
                try {
                    await this.loadLeg('out', this.routeId, this.date);
                    if (this.tripType === 'round') await this.loadLeg('ret', this.retRouteId, this.retDate);
                } catch (e) { this.err = e.message; }
                this.loading = false;
                window.Loader && Loader.hide();
            },
            pick(L, g) { this.legs[L].selKey = g.key; this.refreshTypes(); this.onModel(); },

            /* ---------- passenger types (those valid on every selected leg) ---------- */
            async refreshTypes() {
                if (!this.ready) { this.types = []; return; }
                const lists = await Promise.all(this.legList.map(async L => {
                    const r = await fetch(this.cfg.urls.types + '?sched_id=' + this.sel(L).accomId, { headers: { 'Accept': 'application/json' } });
                    return r.ok ? (await r.json()).types : [];
                }));
                const names = lists.map(l => l.map(t => t.name));
                this.types = lists[0].filter(t => names.every(n => n.includes(t.name)));
                if (!this.types.some(t => t.name === this.np.type)) this.np.type = '';
            },
            suggestType() {
                const a = parseInt(this.np.age);
                if (isNaN(a)) return;
                const want = a <= 2 ? 'INFANT/TODDLER' : (a <= 7 ? 'CHILD' : (a >= 60 ? 'SENIOR CITIZEN' : 'REGULAR'));
                const t = this.types.find(x => x.name.toUpperCase() === want);
                if (t) this.np.type = t.name;
            },
            fromBirth() {
                if (!this.np.birthdate) return;
                const b = new Date(this.np.birthdate), n = new Date();
                let age = n.getFullYear() - b.getFullYear();
                if (n < new Date(n.getFullYear(), b.getMonth(), b.getDate())) age--;
                this.np.age = Math.max(0, age); this.suggestType();
            },
            addPax() {
                const p = this.np; this.paxErr = '';
                if (!p.name.trim() || !p.gender || p.age === '' || !p.contact.trim() || !p.type || !p.address.trim()) { this.paxErr = 'Fill in name, gender, age, contact, type and address.'; return; }
                if (this.needsFile(p.type) && !p.file) { this.paxErr = 'Upload the ID for this passenger type.'; return; }
                if (this.needsIdNo(p.type) && !p.id_no.trim()) { this.paxErr = 'Enter the ID number.'; return; }
                if (p.file && (p.file.size > MAX_MB * 1048576 || !EXT.includes(p.file.name.split('.').pop().toLowerCase()))) { this.paxErr = 'ID file: JPG, PNG or PDF, up to 5 MB.'; return; }
                this.pax.push({ ...p, name: p.name.trim().toUpperCase(), key: this.nextKey++ });
                this.np = blankPax();
                if (this.$refs.paxFile) this.$refs.paxFile.value = '';
            },

            /* ---------- vehicle ---------- */
            accomNames() { const g = this.sel('out'); return g ? g.accoms.map(a => a.name) : []; },
            vehSched(g) { return g.accoms.find(a => a.name.toUpperCase().includes('ECONOMY')) || g.accoms[0]; },
            maxHelpers() { return this.veh.info ? this.veh.info.max_helpers : 0; },
            addHelper() { const h = blankCrew(); h.accom = this.veh.driver.accom || this.accomNames()[0] || ''; this.veh.helpers.push(h); },
            async onBrand() {
                this.veh.model = ''; this.veh.info = null; this.models = [];
                if (!this.veh.brand) return;
                const r = await fetch(this.cfg.urls.models + '?brand_id=' + this.veh.brand, { headers: { 'Accept': 'application/json' } });
                if (r.ok) this.models = (await r.json()).models;
            },
            async onModel() {
                this.veh.info = null; this.veh.infoErr = '';
                const g = this.sel('out');
                if (!this.withVehicle || !this.veh.brand || !this.veh.model || !g) return;
                const qs = new URLSearchParams({ brand_id: this.veh.brand, model: this.veh.model, sched_id: this.vehSched(g).id });
                const r = await fetch(this.cfg.urls.vehicle + '?' + qs, { headers: { 'Accept': 'application/json' } });
                const d = await r.json().catch(() => ({}));
                if (r.ok) { this.veh.info = d; if (this.veh.helpers.length > d.max_helpers) this.veh.helpers.splice(d.max_helpers); }
                else this.veh.infoErr = d.message || 'No price for this vehicle.';
                if (!this.veh.driver.accom) this.veh.driver.accom = this.accomNames()[0] || '';
            },

            /* ---------- build the request ---------- */
            accomIn(g, name) { const a = g.accoms.find(x => x.name.toUpperCase() === String(name).toUpperCase()); return a ? a.id : null; },
            buildForm() {
                const legs = [];
                for (const L of this.legList) {
                    const g = this.sel(L);
                    const leg = {
                        sched_id: Number(g.accomId),
                        passengers: this.pax.map(p => ({ key: p.key, name: p.name, age: Number(p.age), gender: p.gender, contact: p.contact,
                            birthdate: p.birthdate || null, type: p.type, address: p.address, id_no: p.id_no || null })),
                    };
                    if (this.withVehicle) {
                        const v = this.veh;
                        if (!v.info) throw new Error('Choose the vehicle brand and model (a price must be set for this trip).');
                        if (!v.plate.trim() || !v.driver.name.trim() || v.driver.age === '' || !v.driver.address.trim() || !v.driver.contact.trim()) throw new Error('Fill in the plate number and all driver details.');
                        if (!v.file) throw new Error('Upload the OR/CR of the vehicle.');
                        if (v.file.size > MAX_MB * 1048576 || !EXT.includes(v.file.name.split('.').pop().toLowerCase())) throw new Error('OR/CR file: JPG, PNG or PDF, up to 5 MB.');
                        const crew = c => {
                            const id = this.accomIn(g, c.accom);
                            if (!id) throw new Error('The accommodation "' + c.accom + '" is not available on the ' + (L === 'out' ? 'outbound' : 'return') + ' departure.');
                            if (!c.name.trim() || c.age === '' || !c.address.trim() || !c.contact.trim()) throw new Error('Fill in every driver and helper detail.');
                            return { name: c.name.trim(), age: Number(c.age), address: c.address, contact: c.contact, sched_id: id };
                        };
                        leg.vehicle = {
                            sched_id: this.vehSched(g).id, brand_id: Number(v.brand), model: v.model, plate: v.plate, shipper: v.shipper,
                            driver: crew(v.driver), helpers: v.helpers.map(crew),
                        };
                    } else if (!this.pax.length) {
                        throw new Error('Add at least one passenger.');
                    }
                    legs.push(leg);
                }
                const fd = new FormData();
                fd.append('payload', JSON.stringify({ payment_type: Number(this.payType), reference: this.reference, legs }));
                this.pax.forEach(p => { if (p.file) fd.append('pax_files[' + p.key + ']', p.file); });
                if (this.withVehicle) fd.append('veh_file', this.veh.file);
                return fd;
            },
            async send(url) {
                const r = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf }, body: this.buildForm() });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || (d.errors && Object.values(d.errors)[0][0]) || 'Request failed.');
                return d;
            },
            async doReview() {
                this.formErr = ''; this.busy = true;
                try { this.review = await this.send(this.cfg.urls.quote); this.reviewOpen = true; }
                catch (e) { this.formErr = e.message; }
                this.busy = false;
            },
            async doSave() {
                this.formErr = ''; this.busy = true;
                window.Loader && Loader.show('Saving booking…');
                try { this.done = await this.send(this.cfg.urls.store); this.reviewOpen = false; window.scrollTo(0, 0); }
                catch (e) { this.formErr = e.message; }
                this.busy = false;
                window.Loader && Loader.hide();
            },
        };
    }
    </script>
</x-app-layout>
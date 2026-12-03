@php
    $glass  = 'glass rounded-2xl';
    $select = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm [&>option]:text-slate-900 disabled:cursor-not-allowed disabled:opacity-70';
    $input  = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm';
    $label  = 'block t-muted text-[13px] font-medium';
    $money  = fn ($v) => number_format((float) $v, 2);
    // display only; the stored statuses stay "Posted" and "Received"
    $statusLabel = fn ($s) => $s === 'Posted' ? 'For Receiving'
                           : (preg_match('/^recei?ved$/i', (string) $s) ? 'For Closing' : $s);
    $lines  = ['cash' => 'Total Cash Sales', 'gcash' => 'Total Gcash Sales', 'paymaya' => 'Total PayMaya Sales',
               'qrph' => 'Total QRPH Sales', 'advance' => 'Total Advance Book Sales', 'other' => 'Total Other Sales'];
    $myType = app(\App\Services\DataService::class)->getUserTypes()
                ->firstWhere('ID', (int) auth()->user()->usertype_id)?->UserType ?? 'User';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight tracking-tight t-text">
                {{ __('Sales Monitoring') }}
            </h2>

            <button type="button" onclick="openFlowHelp()" class="tm-close"
                    title="How trip sales status works" aria-label="Show the trip sales status process flow">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/>
                    <path d="M12 17h.01"/>
                </svg>
            </button>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto grid gap-4 px-4 sm:px-6 lg:grid-cols-12 lg:px-8">

            @if ($errors->any())
                <div class="{{ $glass }} border border-red-500/50 px-5 py-3 text-sm font-semibold lg:col-span-12" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            {{-- Filters --}}
            <div class="{{ $glass }} p-5 lg:col-span-12">
                <form method="GET" action="{{ route('sales-monitoring.index') }}"
                      onsubmit="window.Loader && Loader.show('Loading sales…')"
                      class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">

                    <label class="{{ $label }}">
                        Route
                        <select name="route_id" class="{{ $select }}">
                            @foreach ($routes as $r)
                                <option value="{{ $r->ID }}" @selected($filters['route_id'] === (int) $r->ID)>{{ $r->TripLocation }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="{{ $label }}">
                        Vessel
                        <select name="vessel_id" class="{{ $select }}">
                            <option value="0">All Vessel</option>
                            @foreach ($vessels as $v)
                                <option value="{{ $v->ID }}" @selected($filters['vessel_id'] === (int) $v->ID)>{{ $v->VesselName }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="{{ $label }}">
                        Terminal
                        <select name="terminal_id" class="{{ $select }}" @disabled($isOic)>
                            @forelse ($terminals as $t)
                                <option value="{{ $t->ID }}" @selected($filters['terminal_id'] === (int) $t->ID)>{{ $t->AgentGroupName }}</option>
                            @empty
                                <option value="">No terminal assigned</option>
                            @endforelse
                        </select>
                        @if ($isOic)
                            <span class="mt-1 block text-xs t-muted">Your account is limited to this terminal.</span>
                        @endif
                    </label>

                    <label class="{{ $label }}">
                        Trip Date From
                        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" required class="{{ $input }}">
                    </label>

                    <label class="{{ $label }}">
                        Trip Date To
                        <input type="date" name="date_to" value="{{ $filters['date_to'] }}" required class="{{ $input }}">
                    </label>

                    <div class="flex items-end">
                        <button type="submit"
                                class="h-9 w-full rounded-lg bg-sky-600 px-5 text-sm font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300 sm:w-48">
                            Search
                        </button>
                    </div>
                </form>
            </div>

            {{-- Results --}}
            <div class="lg:col-span-12">
                @if ($terminals->isEmpty())
                    <div class="{{ $glass }} border border-amber-500/60 px-5 py-3 text-center text-sm font-bold" role="status">
                        {{ $isOic ? 'No terminal is linked to your account yet. Ask an administrator to assign one.' : 'No terminals found.' }}
                    </div>
                @elseif ($rows->isEmpty())
                    <div class="{{ $glass }} border border-amber-500/60 px-5 py-3 text-center text-sm font-bold sm:text-base" role="status">
                        No trips with sales found for
                        {{ \Carbon\Carbon::parse($filters['date_from'])->format('M d, Y') }}
                        to {{ \Carbon\Carbon::parse($filters['date_to'])->format('M d, Y') }}
                        on this route.
                    </div>
                @else
                    <div class="{{ $glass }} overflow-hidden">
                        <div class="flex items-center justify-between gap-3 px-5 py-4">
                            <h3 class="text-lg font-bold t-text">Trip Sales Summary Report</h3>
                            <span class="t-muted text-xs">{{ $rows->count() }} trip(s)</span>
                        </div>

                        <div class="overflow-auto">
                            <table class="sm-table w-full min-w-[68rem] text-left text-sm">
                                <thead class="bg-blue-950 text-white">
                                    <tr>
                                        <th class="px-4 py-3 font-bold">Route</th>
                                        <th class="px-4 py-3 font-bold">Trip Date</th>
                                        <th class="px-4 py-3 font-bold">Vessel Name</th>
                                        <th class="px-4 py-3 text-right font-bold">Gross Amount</th>
                                        <th class="px-4 py-3 text-right font-bold">Discount</th>
                                        <th class="px-4 py-3 text-right font-bold">Vat</th>
                                        <th class="px-4 py-3 text-right font-bold">User Claims</th>
                                        <th class="px-4 py-3 text-right font-bold">Net Sales</th>
                                        <th class="px-4 py-3 text-center font-bold">Status</th>
                                        <th class="px-4 py-3 text-center font-bold">Trip Status</th>
                                        <th class="px-4 py-3 text-center font-bold"><span class="sr-only">Details</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($rows as $r)
                                        <tr class="border-b t-divider transition hover:bg-[color:var(--hover)]">
                                            <td class="px-4 py-2.5">{{ $r->route }}</td>
                                            <td class="whitespace-nowrap px-4 py-2.5">{{ $r->etd->format('m/d/Y g:i A') }}</td>
                                            <td class="px-4 py-2.5">{{ $r->vessel }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $money($r->gross) }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $money($r->discount) }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $money($r->vat) }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $money($r->claims) }}</td>
                                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ $money($r->net) }}</td>
                                            <td class="px-4 py-2.5 text-center">
                                                <span class="js-status inline-block rounded-full border t-ring px-2.5 py-0.5 text-xs font-semibold">{{ $statusLabel($r->status) }}</span>
                                            </td>
                                            <td class="px-4 py-2.5 text-center">
                                                <span class="inline-block rounded-full border t-ring px-2.5 py-0.5 text-xs font-semibold">{{ $r->trip_status }}</span>
                                            </td>
                                            <td class="px-4 py-2.5 text-center">
                                                <button type="button"
                                                        class="h-8 rounded-lg bg-sky-600 px-3 text-xs font-semibold text-white transition hover:bg-sky-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300"
                                                        data-trip="{{ json_encode([
                                                            'trip_id'   => $r->trip_id,
                                                            'vessel_id' => $r->vessel_id,
                                                            'etd'       => $r->etd_raw,
                                                            'route'     => $r->route,
                                                            'trip_date' => $r->etd->format('m/d/Y g:i A'),
                                                            'vessel'    => $r->vessel,
                                                            'gross'     => $money($r->gross),
                                                            'discount'  => $money($r->discount),
                                                            'vat'       => $money($r->vat),
                                                            'claims'    => $money($r->claims),
                                                            'net'       => $money($r->net),
                                                        ]) }}"
                                                        onclick="openTripDetails(JSON.parse(this.dataset.trip), this)">
                                                    See Details
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="font-bold">
                                        <td colspan="3" class="px-4 py-3 text-right">Total</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $money($rows->sum('gross')) }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $money($rows->sum('discount')) }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $money($rows->sum('vat')) }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $money($rows->sum('claims')) }}</td>
                                        <td class="px-4 py-3 text-right tabular-nums">{{ $money($rows->sum('net')) }}</td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

        </div>
    </div>

    {{-- Popup styles: plain CSS using the theme variables, so no Tailwind rebuild is needed --}}
    <style>
        /* compact results table: these rules out-rank the Tailwind padding classes on the cells */
        table.sm-table            { min-width: 58rem; font-size: .84375rem; }
        .sm-table th              { padding: .6rem .75rem; line-height: 1.25; }
        .sm-table td              { padding: .45rem .75rem; line-height: 1.3; }
        .sm-table tfoot td        { padding: .55rem .75rem; }
        .sm-table td > span       { padding: .1rem .55rem; font-size: .71875rem; }
        .sm-table td > button     { height: 1.75rem; padding: 0 .7rem; font-size: .71875rem; white-space: nowrap; }

        .tm-panel   { width: 100%; max-width: 56rem; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; border-radius: 1.25rem; color: var(--text); }
        .tm-top     { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .875rem 1.25rem; }
        .tm-status  { font-size: .875rem; color: var(--muted); }
        .tm-status b { font-size: 1rem; color: var(--text); margin-left: .25rem; }
        .tm-close   { color: var(--text); border-radius: .6rem; padding: .35rem; line-height: 0; transition: background .15s; }
        .tm-close:hover { background: var(--hover); }
        .tm-body    { overflow-y: auto; overflow-x: hidden; padding: 0 1.25rem 1.25rem; display: flex; flex-direction: column; gap: 1rem; }

        .tm-box     { border: 1px solid var(--card-border); border-radius: .875rem; }
        .tm-strip   { padding: 1rem; display: grid; gap: .875rem 1rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tm-k       { font-size: .75rem; font-weight: 600; color: var(--muted); padding-bottom: .35rem; border-bottom: 1px solid var(--card-border); }
        .tm-v       { font-size: .8125rem; font-weight: 600; padding-top: .5rem; line-height: 1.35; }
        .tm-num     { white-space: nowrap; font-variant-numeric: tabular-nums; }

        .tm-user    { padding: 1.25rem; }
        .tm-title   { font-size: 1.125rem; font-weight: 700; padding-bottom: .6rem; border-bottom: 1px solid var(--card-border); }
        .tm-cols    { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); margin-top: 1rem; }
        .tm-card    { padding: 1.25rem; position: relative; }
        .tm-h       { font-size: 1rem; font-weight: 700; padding-bottom: .6rem; margin-bottom: 1rem; border-bottom: 1px solid var(--card-border); }

        .tm-rows    { display: flex; flex-direction: column; gap: .75rem; transition: opacity .2s; }
        .tm-row     { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .75rem; align-items: center; }
        .tm-lbl     { font-size: .8125rem; font-weight: 700; line-height: 1.3; }
        .tm-input   { width: 100%; height: 2.25rem; padding: 0 .75rem; font-size: .875rem; text-align: right; font-variant-numeric: tabular-nums; border-radius: .6rem; }
        .tm-var     { font-size: .8125rem; margin-top: .25rem; }
        .tm-var span:first-child { color: var(--muted); }
        .tm-var b   { margin-left: .3rem; font-size: .875rem; }

        .tm-prep    { display: grid; gap: 1rem .875rem; grid-template-columns: minmax(0, 1fr); }
        .tm-pk      { font-size: .8125rem; color: var(--muted); }
        .tm-pv      { font-size: .8125rem; font-weight: 600; margin-top: .25rem; overflow-wrap: anywhere; }
        .tm-area    { width: 100%; min-height: 6.5rem; padding: .6rem .75rem; font-size: .875rem; border-radius: .7rem; resize: vertical; }
        .tm-area:disabled, .tm-input:disabled { cursor: not-allowed; opacity: .65; }

        /* keep every grid child from growing wider than its column (long file names, etc.) */
        .tm-cols > *, .tm-prep > *, .tm-files, .tm-file { min-width: 0; max-width: 100%; }

        /* file uploader */
        .tm-drop    { margin-top: .6rem; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; text-align: center;
                      padding: .9rem .75rem; font-size: .75rem; line-height: 1.35; cursor: pointer;
                      border: 2px dashed var(--accent); border-radius: .7rem; transition: background .15s, border-color .15s; }
        .tm-drop.hidden { display: none; }
        .tm-drop:hover, .tm-drop:focus-visible { background: var(--hover); outline: none; }
        .tm-drop.is-over { background: var(--hover); border-style: solid; }
        .tm-drop u  { color: var(--accent); }
        .tm-drop small { color: var(--muted); font-size: .6875rem; }
        .tm-files   { list-style: none; margin: .6rem 0 0; padding: 0; display: flex; flex-direction: column; gap: .4rem; }
        .tm-files-h { margin-top: .6rem; font-size: .75rem; font-weight: 700; padding: 0 .25rem; }
        .tm-file    { display: flex; align-items: center; gap: .5rem; padding: .4rem .5rem .4rem .75rem; border: 1px solid var(--card-border); border-radius: .6rem; font-size: .75rem; }
        .tm-file-n  { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; text-align: left;
                      color: var(--accent); background: none; border: 0; padding: 0; cursor: pointer; font-size: inherit; }
        .tm-file-n:hover, .tm-file-n:focus-visible { text-decoration: underline; outline: none; }
        .tm-file-s  { color: var(--muted); white-space: nowrap; flex: none; }
        .tm-file-x  { flex: none; line-height: 0; padding: .3rem; border-radius: .5rem; color: var(--muted); transition: background .15s, color .15s; }
        .tm-file-x:hover { background: var(--hover); color: #ef4444; }
        .tm-up-err  { margin-top: .5rem; font-size: .75rem; font-weight: 600; color: #ef4444; }

        .tm-post-wrap { display: flex; justify-content: center; align-items: center; gap: .75rem; flex-wrap: wrap; margin-top: 1.25rem; }
        .tm-post    { height: 2.5rem; min-width: 9rem; padding: 0 1.5rem; font-size: .875rem; font-weight: 700; color: #fff; background: #0284c7; border-radius: .7rem; }
        .tm-post:disabled { opacity: .5; cursor: not-allowed; }
        .tm-post.hidden { display: none; }
        .tm-err     { margin-top: .75rem; text-align: center; font-size: .8125rem; font-weight: 600; color: #ef4444; }

        /* outlined secondary button (Change Status to Received, Cancel) */
        .tm-btn2    { height: 2.5rem; padding: 0 1.25rem; font-size: .875rem; font-weight: 700; border-radius: .7rem; border: 1px solid var(--accent); color: var(--accent); transition: background .15s; }
        .tm-btn2:hover { background: var(--hover); }
        .tm-btn2:disabled { opacity: .5; cursor: not-allowed; }
        .tm-btn2.hidden { display: none; }

        /* received info (shown once OIC2 has received the cash) */
        .tm-recv    { margin-top: 1rem; padding: 1.25rem; display: flex; flex-direction: column; gap: .6rem; }
        .tm-recv.hidden { display: none; }
        .tm-recv-row { display: flex; align-items: baseline; gap: .6rem; font-size: .8125rem; }
        .tm-recv-row > span { min-width: 10.5rem; color: var(--muted); }
        .tm-recv-row > b    { font-weight: 700; overflow-wrap: anywhere; }
        .tm-recv-amt { font-size: 1.125rem; }

        /* loading spinner over the breakdown card */
        .tm-loading { position: absolute; inset: 0; display: none; align-items: center; justify-content: center; flex-direction: column; gap: .6rem; z-index: 2; border-radius: .875rem; }
        .tm-card.is-loading .tm-loading { display: flex; }
        .tm-card.is-loading .tm-rows    { opacity: .2; pointer-events: none; }
        .tm-spin-img { width: 4.5rem; height: 4.5rem; object-fit: contain; }
        .tm-spin    { width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: 3px solid var(--card-border); border-top-color: #0284c7; animation: tm-rot .8s linear infinite; }
        .tm-loading small { font-size: .75rem; font-weight: 600; color: var(--muted); }
        @keyframes tm-rot { to { transform: rotate(360deg); } }

        /* receive popup (OIC2): small, sits above the trip popup and the file preview */
        .rv-modal   { position: fixed; inset: 0; z-index: 90; display: none; align-items: center; justify-content: center; padding: 1rem; }
        .rv-modal.is-open { display: flex; }
        .rv-back    { position: absolute; inset: 0; background: rgba(15, 23, 42, .6); backdrop-filter: blur(4px); }
        .rv-panel   { position: relative; width: 100%; max-width: 28rem; border-radius: 1.25rem; color: var(--text); padding: 1.25rem; }
        .rv-top     { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
        .rv-title   { font-size: 1rem; font-weight: 700; }
        .rv-actions { display: flex; justify-content: flex-end; gap: .6rem; margin-top: 1rem; }

        /* file preview popup (sits above the trip popup) */
        .tp-modal   { position: fixed; inset: 0; z-index: 80; display: none; align-items: center; justify-content: center; padding: 1rem; }
        .tp-modal.is-open { display: flex; }
        .tp-back    { position: absolute; inset: 0; background: rgba(15, 23, 42, .75); backdrop-filter: blur(4px); }
        .tp-panel   { position: relative; width: 100%; max-width: 62rem; max-height: 94vh; display: flex; flex-direction: column; overflow: hidden; border-radius: 1.25rem; color: var(--text); }
        .tp-top     { display: flex; align-items: center; gap: .75rem; padding: .75rem 1.25rem; }
        .tp-name    { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .875rem; font-weight: 700; }
        .tp-open    { flex: none; font-size: .75rem; font-weight: 600; color: var(--accent); text-decoration: underline; }
        .tp-body    { flex: 1; min-height: 0; padding: 0 1.25rem 1.25rem; display: flex; align-items: center; justify-content: center; }
        .tp-body img    { max-width: 100%; max-height: calc(94vh - 6rem); object-fit: contain; border-radius: .6rem; border: 1px solid var(--card-border); background: rgba(127,127,127,.12); }
        .tp-body iframe { width: 100%; height: calc(94vh - 6rem); border: 1px solid var(--card-border); border-radius: .6rem; background: #fff; }
        .tp-tools   { flex: none; display: flex; align-items: center; gap: .15rem; }
        .tp-tools.hidden { display: none; }
        .tp-zoom    { min-width: 2.9rem; text-align: center; font-size: .75rem; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--muted); }
        .tp-body.is-img { overflow: hidden; }
        .tp-body.is-img img { cursor: grab; user-select: none; -webkit-user-drag: none; touch-action: none; transition: transform .12s ease-out; will-change: transform; }
        .tp-body.is-img img.is-dragging { cursor: grabbing; transition: none; }

        /* help (process flow) popup: semi-transparent */
        .fh-modal   { position: fixed; inset: 0; z-index: 70; display: none; align-items: center; justify-content: center; padding: 1rem; }
        .fh-modal.is-open { display: flex; }
        .fh-back    { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); backdrop-filter: blur(3px); }
        .fh-panel   { position: relative; width: 100%; max-width: 72rem; max-height: 94vh; display: flex; flex-direction: column; overflow: hidden;
                      border-radius: 1.25rem; color: var(--text); border: 1px solid var(--card-border); box-shadow: var(--shadow);
                      background: color-mix(in srgb, var(--card) 70%, transparent); backdrop-filter: blur(12px); }
        .fh-top     { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .75rem 1.25rem; }
        .fh-title   { font-size: .95rem; font-weight: 700; }
        .fh-tools   { flex: none; display: flex; align-items: center; gap: .15rem; }
        .fh-zoom    { min-width: 2.9rem; text-align: center; font-size: .75rem; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--muted); }
        .fh-body    { overflow: auto; padding: 0 1.25rem 1.25rem; }
        .fh-body img { display: block; margin: 0 auto; width: 100%; max-width: none; max-height: calc(94vh - 5rem); object-fit: contain; border-radius: .6rem; border: 1px solid var(--card-border); transition: width .12s ease-out; }

        @media (min-width: 768px) {
            .tm-strip { grid-template-columns: 2.1fr 1.7fr 1.7fr 1fr 1fr 1fr .8fr 1.1fr; gap: .875rem; padding: 1rem 1.25rem; }
            .tm-cols  { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .tm-prep  { grid-template-columns: minmax(0, .9fr) minmax(0, 1.4fr) minmax(0, 1fr); align-items: start; }
            .tm-prep .tm-remarks-lbl { padding-top: .5rem; }
            .tm-prep .tm-remarks-box { grid-column: 2 / 4; }
        }
    </style>

    {{-- See Details popup --}}
    <div id="tripModal" class="fixed inset-0 z-[60] hidden items-center justify-center p-4"
         role="dialog" aria-modal="true" aria-labelledby="tripModalTitle">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeTripDetails()"></div>

        <div class="glass tm-panel relative">

            <div class="tm-top">
                <p id="tripModalTitle" class="tm-status">Current Status :<b id="tdStatus">N/A</b></p>
                <button type="button" onclick="closeTripDetails()" aria-label="Close" class="tm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <div class="tm-body">

                {{-- trip summary --}}
                <div class="tm-box tm-strip">
                    <div><p class="tm-k">Route</p><p id="tdRoute" class="tm-v"></p></div>
                    <div><p class="tm-k">TripDate</p><p id="tdDate" class="tm-v"></p></div>
                    <div><p class="tm-k">VesselName</p><p id="tdVessel" class="tm-v"></p></div>
                    <div><p class="tm-k">Gross</p><p id="tdGross" class="tm-v tm-num"></p></div>
                    <div><p class="tm-k">Discount</p><p id="tdDiscount" class="tm-v tm-num"></p></div>
                    <div><p class="tm-k">Vat</p><p id="tdVat" class="tm-v tm-num"></p></div>
                    <div><p class="tm-k">Claims</p><p id="tdClaims" class="tm-v tm-num"></p></div>
                    <div><p class="tm-k">NetSales</p><p id="tdNet" class="tm-v tm-num"></p></div>
                </div>

                {{-- "<user type> User" --}}
                <div class="tm-box tm-user">
                    <h4 class="tm-title">{{ $myType }} User</h4>

                    <div class="tm-cols">

                        {{-- Breakdown --}}
                        <div id="tmBreakdown" class="tm-box tm-card">
                            <div class="tm-loading" role="status" aria-live="polite">
                                <img class="tm-spin-img" src="{{ asset('images/iwspinner.gif') }}" alt="" width="72" height="72">
                                <small>Loading breakdown…</small>
                            </div>

                            <h5 class="tm-h">Breakdown</h5>

                            <div class="tm-rows">
                                @foreach ($lines as $key => $text)
                                    <div class="tm-row">
                                        <span class="tm-lbl">{{ $text }}</span>
                                        <input type="text" id="td_{{ $key }}" readonly value="0.00" class="t-input tm-input">
                                    </div>
                                @endforeach

                                <div class="tm-row">
                                    <label for="tdSurrender" class="tm-lbl">Total Amount Surrender</label>
                                    <input type="text" inputmode="decimal" autocomplete="off" id="tdSurrender" class="t-input tm-input">
                                </div>

                                <p class="tm-var">
                                    <span>Sales Variance :</span>
                                    <b id="tdVariance" class="tm-num">0.00</b>
                                </p>
                            </div>
                        </div>

                        {{-- Prepared By + uploader --}}
                        <div class="tm-box tm-card">
                            <div class="tm-prep">
                                <div>
                                    <p class="tm-pk">Prepared By</p>
                                    <p id="tdPreparedBy" class="tm-pv">N/A</p>
                                </div>

                                <div>
                                    <p class="tm-pk">Attachments</p>
                                    <p id="tdAttachments" class="tm-pv">N/A</p>

                                    {{-- the real file input; the box below opens it --}}
                                    <input type="file" id="tdFile" multiple class="hidden"
                                           accept="application/pdf,image/png,image/jpeg,image/gif,image/webp,.pdf,.png,.jpg,.jpeg,.gif,.webp">

                                    <div id="tdDrop" class="tm-drop" role="button" tabindex="0"
                                         aria-label="Upload attachments: drop files here or press Enter to browse">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 18a4 4 0 0 1-.6-7.96A5.5 5.5 0 0 1 17 8.5a4.5 4.5 0 0 1 .5 9H7z"/><path d="M12 12v6M9.5 14.5 12 12l2.5 2.5"/></svg>
                                        <span>Drop a file here or <u>browse to upload</u></span>
                                        <small>PDF or image · max 5 files · 5 MB each</small>
                                    </div>

                                    <p id="tdUpErr" class="tm-up-err hidden" role="alert"></p>

                                    <p id="tdFilesH" class="tm-files-h hidden">File Name <span class="t-muted" style="font-weight:400">(click to preview)</span></p>
                                    <ul id="tdFiles" class="tm-files"></ul>
                                </div>

                                <div>
                                    <p class="tm-pk">Transaction Date</p>
                                    <p id="tdTransDate" class="tm-pv">N/A</p>
                                </div>

                                <label for="tdRemarks" class="tm-lbl tm-remarks-lbl">Remarks</label>
                                <div class="tm-remarks-box">
                                    <textarea id="tdRemarks" disabled maxlength="500" placeholder="N/A" class="t-input tm-area"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Received info: shown once OIC2 has received the cash --}}
                    <div id="tdRecvInfo" class="tm-box tm-recv hidden">
                        <h5 class="tm-h" style="margin-bottom:.4rem">Received Details</h5>
                        <div class="tm-recv-row"><span>Total Cash Received :</span><b id="tdRecvAmt" class="tm-recv-amt tm-num">0.00</b></div>
                        <div class="tm-recv-row"><span>Received By :</span><b id="tdRecvBy">N/A</b></div>
                        <div class="tm-recv-row"><span>Date/Time Received :</span><b id="tdRecvOn">N/A</b></div>
                        <div class="tm-recv-row"><span>Remarks :</span><b id="tdRecvRem">N/A</b></div>
                    </div>

                    <p id="tdError" class="tm-err hidden"></p>
                    <p id="tdOk" class="tm-err hidden" style="color:#10b981"></p>
                    <div class="tm-post-wrap">
                        {{-- only OIC users can post, so everyone else never sees this button --}}
                        <button type="button" id="tdPost" disabled class="tm-post{{ $isOic ? '' : ' hidden' }}">Post</button>
                        @if ($isOic2)
                            <button type="button" id="tdReceive" class="tm-btn2 hidden" onclick="openReceive()">Change Status to Received</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Receive popup (OIC2 only) --}}
    @if ($isOic2)
    <div id="rvModal" class="rv-modal" role="dialog" aria-modal="true" aria-labelledby="rvTitle">
        <div class="rv-back" onclick="closeReceive()"></div>

        <div class="glass rv-panel">
            <div class="rv-top">
                <p id="rvTitle" class="rv-title">Receive Trip Sales</p>
                <button type="button" onclick="closeReceive()" aria-label="Close" class="tm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <label for="rvAmount" class="{{ $label }}">Total Cash Received</label>
            <input type="number" step="0.01" min="0" id="rvAmount" class="{{ $input }}">

            <label for="rvRemarks" class="{{ $label }} mt-3">Remarks <span class="t-muted">(optional)</span></label>
            <textarea id="rvRemarks" maxlength="500" class="t-input tm-area mt-1"></textarea>

            <p id="rvError" class="tm-err hidden" role="alert"></p>

            <div class="rv-actions">
                <button type="button" class="tm-btn2" onclick="closeReceive()">Cancel</button>
                <button type="button" id="rvProceed" class="tm-post">Proceed</button>
            </div>
        </div>
    </div>
    @endif

    {{-- File preview popup --}}
    <div id="tpModal" class="tp-modal" role="dialog" aria-modal="true" aria-labelledby="tpName">
        <div class="tp-back" onclick="closeFilePreview()"></div>

        <div class="glass tp-panel">
            <div class="tp-top">
                <p id="tpName" class="tp-name"></p>

                <div id="tpTools" class="tp-tools hidden" role="toolbar" aria-label="Image controls">
                    <button type="button" class="tm-close" onclick="previewRotate(-90)" title="Rotate left" aria-label="Rotate left">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 2v6h6"/><path d="M2.66 15.57a10 10 0 1 0 .57-8.38"/></svg>
                    </button>
                    <button type="button" class="tm-close" onclick="previewRotate(90)" title="Rotate right" aria-label="Rotate right">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6"/><path d="M21.34 15.57a10 10 0 1 1-.57-8.38"/></svg>
                    </button>
                    <button type="button" class="tm-close" onclick="previewZoom(1 / 1.25)" title="Zoom out (-)" aria-label="Zoom out">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M8 11h6"/></svg>
                    </button>
                    <span id="tpZoom" class="tp-zoom">100%</span>
                    <button type="button" class="tm-close" onclick="previewZoom(1.25)" title="Zoom in (+)" aria-label="Zoom in">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M8 11h6M11 8v6"/></svg>
                    </button>
                    <button type="button" class="tm-close" onclick="previewReset()" title="Reset (0)" aria-label="Reset view">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                    </button>
                </div>

                <a id="tpOpen" class="tp-open" href="#" target="_blank" rel="noopener">Open in new tab</a>
                <button type="button" onclick="closeFilePreview()" aria-label="Close preview" class="tm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div id="tpBody" class="tp-body"></div>
        </div>
    </div>

    {{-- Process flow help popup --}}
    <div id="flowHelp" class="fh-modal" role="dialog" aria-modal="true" aria-labelledby="fhTitle">
        <div class="fh-back" onclick="closeFlowHelp()"></div>

        <div class="fh-panel">
            <div class="fh-top">
                <p id="fhTitle" class="fh-title">Trip sales status: process flow</p>

                <div class="fh-tools" role="toolbar" aria-label="Diagram controls">
                    <button type="button" class="tm-close" onclick="flowZoom(-0.03)" title="Zoom out (-)" aria-label="Zoom out">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M8 11h6"/></svg>
                    </button>
                    <span id="fhZoom" class="fh-zoom">100%</span>
                    <button type="button" class="tm-close" onclick="flowZoom(0.03)" title="Zoom in (+)" aria-label="Zoom in">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3M8 11h6M11 8v6"/></svg>
                    </button>
                    <button type="button" class="tm-close" onclick="flowReset()" title="Reset (0)" aria-label="Reset zoom">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                    </button>
                    <a href="{{ asset('images/sales-monitoring-bpmn.svg') }}" download="sales-monitoring-bpmn.svg"
                       class="tm-close" title="Download" aria-label="Download diagram">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                    </a>
                    <button type="button" onclick="closeFlowHelp()" aria-label="Close" class="tm-close">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
            </div>
            <div class="fh-body">
                <img src="{{ asset('images/sales-monitoring-bpmn.svg') }}" alt="BPMN process flow for trip sales status">
            </div>
        </div>
    </div>

    <script>
    (function () {
        const $ = id => document.getElementById(id);
        const modal      = $('tripModal');
        const card       = $('tmBreakdown');
        const detailsUrl = @json(route('sales-monitoring.details'));
        const postUrl    = @json(route('sales-monitoring.post'));
        const receiveUrl = @json(route('sales-monitoring.receive'));
        const csrf       = @json(csrf_token());
        const terminalId = @json($filters['terminal_id']);
        const isOic      = @json($isOic);
        const isOic2     = @json($isOic2);
        const keys = ['cash', 'gcash', 'paymaya', 'qrph', 'advance', 'other'];
        const fmt = n => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const isRecv = s => /^recei?ved$/i.test(s || '');                          // accepts "Received" and the old "Recieved"
        const statusText = s => s === 'Posted' ? 'For Receiving' : (isRecv(s) ? 'For Closing' : (s || 'N/A'));   // display only
        const postBtn = $('tdPost');
        let cashTotal = 0, token = 0, cur = null, curRow = null;

        /* ---------- Sales Variance = amount surrendered - total cash sales ---------- */
        const num = s => parseFloat(String(s ?? '').replace(/,/g, ''));            // "7,230.00" -> 7230
        function variance() {
            const v = (num($('tdSurrender').value) || 0) - cashTotal;
            const el = $('tdVariance');
            el.textContent = fmt(v);
            el.style.color = Math.abs(v) < 0.005 ? '' : '#ef4444';
        }
        // amount box: type digits and one dot; commas appear when you leave the box (like the other amounts)
        const sur = $('tdSurrender');
        sur.addEventListener('input', () => {
            sur.value = sur.value.replace(/[^0-9.]/g, '').replace(/(\..*?)\./g, '$1');
            variance();
        });
        sur.addEventListener('focus', () => { if (!sur.readOnly) sur.value = sur.value.replace(/,/g, ''); });
        sur.addEventListener('blur',  () => { if (!sur.readOnly && !isNaN(num(sur.value))) sur.value = fmt(num(sur.value)); });

        /* ---------- File preview (images: zoom / rotate / pan; PDFs: browser viewer) ---------- */
        const preview = $('tpModal'), pvBody = $('tpBody');
        let pvUrl = null, pvImg = null, pvDrag = null;
        let pvZ = 1, pvRot = 0, pvX = 0, pvY = 0;

        const isPdf = f => f.name.split('.').pop().toLowerCase() === 'pdf';

        function pvApply() {
            if (!pvImg) return;
            pvImg.style.transform = `translate(${pvX}px, ${pvY}px) rotate(${pvRot}deg) scale(${pvZ})`;
            $('tpZoom').textContent = Math.round(pvZ * 100) + '%';
        }
        window.previewReset  = () => { pvZ = 1; pvRot = 0; pvX = 0; pvY = 0; pvApply(); };
        window.previewRotate = d  => { pvRot = (pvRot + d) % 360; pvApply(); };
        window.previewZoom   = f  => {
            pvZ = Math.min(5, Math.max(0.25, pvZ * f));
            if (pvZ <= 1) { pvX = 0; pvY = 0; }          // nothing to pan when it fits
            pvApply();
        };

        // mouse wheel zoom (images only)
        pvBody.addEventListener('wheel', e => {
            if (!pvImg) return;
            e.preventDefault();
            previewZoom(e.deltaY < 0 ? 1.1 : 1 / 1.1);
        }, { passive: false });

        function openFilePreview(f) {                       // f = File (not saved yet) or {name, url, mime} (saved)
            closeFilePreview();
            const saved = !(f instanceof File);
            const url   = saved ? f.url : URL.createObjectURL(f);
            if (!saved) pvUrl = url;                        // only blob URLs need releasing

            const pdf = saved ? f.mime === 'application/pdf' : isPdf(f);
            const el  = document.createElement(pdf ? 'iframe' : 'img');
            if (pdf) el.title = f.name; else el.alt = f.name;
            el.src = url;
            pvBody.appendChild(el);

            if (!pdf) {                                     // image: zoom, rotate and drag to pan
                pvImg = el;
                pvBody.classList.add('is-img');
                $('tpTools').classList.remove('hidden');
                previewReset();

                el.addEventListener('pointerdown', e => {
                    if (pvZ <= 1) return;
                    pvDrag = { x: e.clientX - pvX, y: e.clientY - pvY };
                    el.setPointerCapture(e.pointerId);
                    el.classList.add('is-dragging');
                });
                el.addEventListener('pointermove', e => {
                    if (!pvDrag) return;
                    pvX = e.clientX - pvDrag.x;
                    pvY = e.clientY - pvDrag.y;
                    pvApply();
                });
                ['pointerup', 'pointercancel'].forEach(ev => el.addEventListener(ev, () => {
                    pvDrag = null;
                    el.classList.remove('is-dragging');
                }));
                el.addEventListener('dblclick', previewReset);
            }

            $('tpName').textContent = f.name;
            $('tpOpen').href = url;
            preview.classList.add('is-open');
        }

        window.closeFilePreview = function () {
            preview.classList.remove('is-open');
            pvBody.innerHTML = '';
            pvBody.classList.remove('is-img');
            $('tpTools').classList.add('hidden');
            pvImg = null; pvDrag = null;
            if (pvUrl) { URL.revokeObjectURL(pvUrl); pvUrl = null; }
        };

        /* ---------- File uploader (PDF and images only) ---------- */
        const MAX_FILES = 5, MAX_MB = 5;
        const ALLOWED_EXT  = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
        const ALLOWED_MIME = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        const drop = $('tdDrop'), fileInput = $('tdFile'), list = $('tdFiles'),
              listHead = $('tdFilesH'), upErr = $('tdUpErr'), count = $('tdAttachments');
        let files = [];

        const size = b => b < 1024 * 1024 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1024 / 1024).toFixed(1) + ' MB';

        // keep the real <input> in step with our list
        function sync() {
            const dt = new DataTransfer();
            files.forEach(f => dt.items.add(f));
            fileInput.files = dt.files;
        }

        function render() {
            list.innerHTML = '';
            files.forEach((f, i) => {
                const li = document.createElement('li');
                li.className = 'tm-file';

                const name = document.createElement('button');
                name.type = 'button';
                name.className = 'tm-file-n';
                name.textContent = f.name;
                name.title = 'Preview ' + f.name;
                name.addEventListener('click', () => openFilePreview(f));

                const sz = document.createElement('span');
                sz.className = 'tm-file-s';
                sz.textContent = size(f.size);

                const x = document.createElement('button');
                x.type = 'button';
                x.className = 'tm-file-x';
                x.setAttribute('aria-label', 'Remove ' + f.name);
                x.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>';
                x.addEventListener('click', () => { files.splice(i, 1); sync(); render(); showErr([]); });

                li.append(name, sz, x);
                list.appendChild(li);
            });
            listHead.classList.toggle('hidden', files.length === 0);
            count.textContent = files.length ? files.length + ' file(s)' : 'N/A';
        }

        function showErr(msgs) {
            upErr.textContent = msgs.join(' ');
            upErr.classList.toggle('hidden', msgs.length === 0);
        }

        function addFiles(incoming) {
            const errs = [];
            Array.from(incoming).forEach(f => {                      // copy first: sync() will reset the input
                const ext = f.name.split('.').pop().toLowerCase();
                if (!ALLOWED_EXT.includes(ext) || (f.type && !ALLOWED_MIME.includes(f.type))) {
                    errs.push(f.name + ': only PDF and image files (PNG, JPG, GIF, WEBP) are allowed.');
                    return;
                }
                if (f.size > MAX_MB * 1024 * 1024)     { errs.push(f.name + ': larger than ' + MAX_MB + ' MB.'); return; }
                if (files.some(x => x.name === f.name && x.size === f.size)) return;   // already added
                if (files.length >= MAX_FILES)         { errs.push('Only ' + MAX_FILES + ' files are allowed.'); return; }
                files.push(f);
            });
            sync(); render(); showErr([...new Set(errs)]);
        }

        function resetFiles() { closeFilePreview(); files = []; sync(); render(); showErr([]); drop.classList.remove('hidden'); }

        drop.addEventListener('click', () => fileInput.click());
        drop.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
        });
        fileInput.addEventListener('change', () => addFiles(fileInput.files));

        ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => {
            e.preventDefault(); drop.classList.add('is-over');
        }));
        ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => {
            e.preventDefault(); drop.classList.remove('is-over');
        }));
        drop.addEventListener('drop', e => addFiles(e.dataTransfer.files));

        // a file dropped outside the box must not make the browser open it
        ['dragover', 'drop'].forEach(ev => modal.addEventListener(ev, e => e.preventDefault()));

        window.tripFiles = () => files.slice();

        /* ---------- "Change Status to Received" button + received info ---------- */
        // Button: OIC2 only, and only while the trip is Posted ("For Receiving").
        // Info box: shown once the status is Received. Pass null to reset.
        function syncReceive(d) {
            const btn = $('tdReceive');                                   // only exists for OIC2
            if (btn) btn.classList.toggle('hidden', !(d && d.status === 'Posted'));

            const got = !!(d && isRecv(d.status));
            $('tdRecvInfo').classList.toggle('hidden', !got);
            if (got) {
                $('tdRecvAmt').textContent = d.received === null || d.received === undefined ? '0.00' : fmt(d.received);
                $('tdRecvBy').textContent  = d.received_by || 'N/A';
                $('tdRecvOn').textContent  = d.received_on || 'N/A';
                $('tdRecvRem').textContent = d.received_remarks || 'N/A';
            }
        }

        /* ---------- Saved record: show it and lock the form ---------- */
        function showSaved(d) {
            $('tdStatus').textContent     = statusText(d.status);
            $('tdPreparedBy').textContent = d.prepared_by || 'N/A';
            $('tdTransDate').textContent  = d.created_on || 'N/A';
            $('tdRemarks').value          = d.remarks || '';
            $('tdRemarks').placeholder    = d.remarks ? '' : 'N/A';
            $('tdRemarks').disabled       = true;
            if (d.surrendered !== null && d.surrendered !== undefined) {
                $('tdSurrender').value = fmt(d.surrendered);
            }
            $('tdSurrender').readOnly = true;
            postBtn.disabled = true;
            postBtn.textContent = 'Posted';
            syncReceive(d);

            // attachments already stored on the server: list them (click to preview), hide the upload box
            files = []; sync(); showErr([]);
            drop.classList.add('hidden');
            list.innerHTML = '';
            (d.files || []).forEach(f => {
                const li = document.createElement('li');
                li.className = 'tm-file';

                const name = document.createElement('button');
                name.type = 'button';
                name.className = 'tm-file-n';
                name.textContent = f.name;
                name.title = 'Preview ' + f.name;
                name.addEventListener('click', () => openFilePreview(f));

                const sz = document.createElement('span');
                sz.className = 'tm-file-s';
                sz.textContent = size(f.size);

                li.append(name, sz);
                list.appendChild(li);
            });
            listHead.classList.toggle('hidden', !(d.files || []).length);
            count.textContent = (d.files || []).length ? d.files.length + ' file(s)' : 'N/A';
        }

        /* ---------- Post (multipart: the files travel with the form) ---------- */
        postBtn.addEventListener('click', async () => {
            const t = cur;
            const raw = $('tdSurrender').value.trim();
            $('tdError').classList.add('hidden');
            $('tdOk').classList.add('hidden');

            if (!t) return;
            if (raw === '' || isNaN(num(raw)) || num(raw) < 0) {
                $('tdError').textContent = 'Enter the Total Amount Surrender before posting.';
                $('tdError').classList.remove('hidden');
                $('tdSurrender').focus();
                return;
            }

            postBtn.disabled = true;
            postBtn.textContent = 'Posting…';

            try {
                const fd = new FormData();
                fd.append('trip_id', t.trip_id);
                fd.append('vessel_id', t.vessel_id);
                fd.append('etd', t.etd);
                fd.append('terminal_id', terminalId);
                fd.append('surrendered', num(raw));
                const remarks = $('tdRemarks').value.trim();
                if (remarks) fd.append('remarks', remarks);
                files.forEach(f => fd.append('files[]', f));

                const res = await fetch(postUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },   // no Content-Type: the browser sets the multipart boundary
                    body: fd,
                });
                const d = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = d.errors ? Object.values(d.errors)[0][0] : null;
                    throw new Error(first || d.message || 'Could not post. Try again.');
                }
                if (cur !== t) return;          // the popup moved on to another trip
                showSaved(d);
                variance();
                $('tdOk').textContent = d.message || 'Trip sales posted.';
                $('tdOk').classList.remove('hidden');

                const badge = curRow?.querySelector('.js-status');   // keep the table row in step
                if (badge) badge.textContent = statusText(d.status);
            } catch (e) {
                if (cur !== t) return;
                postBtn.disabled = false;
                postBtn.textContent = 'Post';
                $('tdError').textContent = e.message;
                $('tdError').classList.remove('hidden');
            }
        });

        /* ---------- Receive (OIC2): small popup asking for the total cash received ---------- */
        window.openReceive = function () {
            if (!$('rvModal')) return;
            $('rvAmount').value = '';
            $('rvRemarks').value = '';
            $('rvError').classList.add('hidden');
            $('rvModal').classList.add('is-open');
            $('rvAmount').focus();
        };
        window.closeReceive = function () { $('rvModal')?.classList.remove('is-open'); };

        $('rvProceed')?.addEventListener('click', async () => {
            const t = cur, raw = $('rvAmount').value.trim(), err = $('rvError');
            err.classList.add('hidden');
            if (!t) return;
            if (raw === '' || isNaN(parseFloat(raw)) || parseFloat(raw) < 0) {
                err.textContent = 'Enter the Total Cash Received.';
                err.classList.remove('hidden');
                $('rvAmount').focus();
                return;
            }

            const btn = $('rvProceed');
            btn.disabled = true; btn.textContent = 'Saving…';
            try {
                const fd = new FormData();
                fd.append('trip_id', t.trip_id);
                fd.append('vessel_id', t.vessel_id);
                fd.append('etd', t.etd);
                fd.append('terminal_id', terminalId);
                fd.append('received', parseFloat(raw));
                const rem = $('rvRemarks').value.trim();
                if (rem) fd.append('remarks', rem);

                const res = await fetch(receiveUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: fd,
                });
                const d = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = d.errors ? Object.values(d.errors)[0][0] : null;
                    throw new Error(first || d.message || 'Could not save. Try again.');
                }
                if (cur !== t) return;          // the popup moved on to another trip

                closeReceive();
                showSaved(d);
                variance();
                $('tdError').classList.add('hidden');
                $('tdOk').textContent = d.message || 'Trip sales marked as received.';
                $('tdOk').classList.remove('hidden');

                const badge = curRow?.querySelector('.js-status');   // keep the table row in step
                if (badge) badge.textContent = statusText(d.status);
            } catch (e) {
                err.textContent = e.message;
                err.classList.remove('hidden');
            } finally {
                btn.disabled = false; btn.textContent = 'Proceed';
            }
        });

        /* ---------- Popup ---------- */
        window.openTripDetails = async function (t, btnEl) {
            const mine = ++token;                   // ignore late answers from an earlier click
            cur = t;
            curRow = btnEl ? btnEl.closest('tr') : null;
            $('tdRoute').textContent    = t.route;
            $('tdDate').textContent     = t.trip_date;
            $('tdVessel').textContent   = t.vessel;
            $('tdGross').textContent    = t.gross;
            $('tdDiscount').textContent = t.discount;
            $('tdVat').textContent      = t.vat;
            $('tdClaims').textContent   = t.claims;
            $('tdNet').textContent      = t.net;

            // defaults (used until we know whether this trip was already posted)
            $('tdSurrender').value = '';
            $('tdSurrender').readOnly = false;
            $('tdRemarks').value = '';
            $('tdRemarks').placeholder = 'N/A';
            $('tdRemarks').disabled = true;
            $('tdStatus').textContent     = 'N/A';
            $('tdPreparedBy').textContent = 'N/A';
            $('tdTransDate').textContent  = 'N/A';
            postBtn.disabled = true;
            postBtn.textContent = 'Post';
            syncReceive(null);                      // hide the receive button and received info
            closeReceive();
            cashTotal = 0;
            keys.forEach(k => { $('td_' + k).value = '0.00'; });
            $('tdVariance').textContent = '0.00';
            $('tdVariance').style.color = '';
            $('tdError').classList.add('hidden');
            $('tdOk').classList.add('hidden');
            resetFiles();
            card.classList.add('is-loading');       // show the spinner

            modal.classList.remove('hidden'); modal.classList.add('flex');
            document.body.style.overflow = 'hidden';

            try {
                const qs = new URLSearchParams({ trip_id: t.trip_id, vessel_id: t.vessel_id, etd: t.etd, terminal_id: terminalId });
                const res = await fetch(detailsUrl + '?' + qs, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('failed');
                const d = await res.json();
                if (mine !== token) return;

                keys.forEach(k => { $('td_' + k).value = fmt(d[k] ?? 0); });
                cashTotal = Number(d.cash ?? 0);

                if (d.saved) {
                    showSaved(d);
                } else if (isOic) {                 // only OIC users can post
                    $('tdRemarks').disabled = false;
                    postBtn.disabled = false;
                }
                variance();
            } catch (e) {
                if (mine !== token) return;
                variance();
                $('tdError').textContent = 'Could not load the breakdown. Close this and try again.';
                $('tdError').classList.remove('hidden');
            } finally {
                if (mine === token) card.classList.remove('is-loading');   // hide the spinner
            }
        };

        window.closeTripDetails = function () {
            token++;
            closeFilePreview();
            closeReceive();
            card.classList.remove('is-loading');
            modal.classList.add('hidden'); modal.classList.remove('flex');
            document.body.style.overflow = '';
        };

        // Escape closes the receive popup first, then the preview, then the trip popup
        document.addEventListener('keydown', e => {
            if (e.key !== 'Escape') return;
            if ($('rvModal')?.classList.contains('is-open')) closeReceive();
            else if (preview.classList.contains('is-open')) closeFilePreview();
            else closeTripDetails();
        });

        // keyboard zoom for the image preview
        document.addEventListener('keydown', e => {
            if (!preview.classList.contains('is-open') || !pvImg) return;
            if (e.key === '+' || e.key === '=') previewZoom(1.25);
            else if (e.key === '-') previewZoom(1 / 1.25);
            else if (e.key === '0') previewReset();
        });
    })();
    </script>
    <script>
    (function () {
        const m     = document.getElementById('flowHelp');
        const img   = m.querySelector('.fh-body img');
        const label = document.getElementById('fhZoom');
        let z = 1;

        function apply() {
            img.style.width     = (z * 100) + '%';
            img.style.maxHeight = z > 1 ? 'none' : '';      // let it grow and scroll once zoomed in
            label.textContent   = Math.round(z * 100) + '%';
        }
        window.flowZoom  = d => { z = Math.min(4, Math.max(0.5, Math.round((z + d) * 100) / 100)); apply(); };   // d = +/-0.03 per click
        window.flowReset = () => { z = 1; apply(); m.querySelector('.fh-body').scrollTo(0, 0); };

        window.openFlowHelp  = () => { flowReset(); m.classList.add('is-open'); document.body.style.overflow = 'hidden'; };
        window.closeFlowHelp = () => { m.classList.remove('is-open'); document.body.style.overflow = ''; };

        // Ctrl + mouse wheel zooms; a plain wheel scrolls the diagram
        m.querySelector('.fh-body').addEventListener('wheel', e => {
            if (!e.ctrlKey) return;
            e.preventDefault();
            flowZoom(e.deltaY < 0 ? 0.03 : -0.03);
        }, { passive: false });

        document.addEventListener('keydown', e => {
            if (!m.classList.contains('is-open')) return;
            if (e.key === 'Escape') closeFlowHelp();
            else if (e.key === '+' || e.key === '=') flowZoom(0.03);
            else if (e.key === '-') flowZoom(-0.03);
            else if (e.key === '0') flowReset();
        });
    })();
    </script>
</x-app-layout>
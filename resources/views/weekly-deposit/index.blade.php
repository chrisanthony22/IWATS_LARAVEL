@php
    $glass  = 'glass rounded-2xl';
    $select = 't-input block h-9 w-full rounded-lg px-3 text-sm';
    $input  = 't-input block h-9 w-full rounded-lg px-3 text-sm';
    $money  = fn ($v) => number_format((float) $v, 2);
    $months = ['All Month', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight tracking-tight t-text">{{ __('Weekly Amount Deposit Monitoring') }}</h2>
    </x-slot>

    <style>
        /* ---------- buttons ---------- */
        .wd-btn    { display: inline-flex; align-items: center; justify-content: center; height: 2.25rem; padding: 0 1rem; font-size: .8125rem; font-weight: 700; border-radius: .6rem; white-space: nowrap; }
        .wd-btn:focus         { outline: none; box-shadow: none; }
        .wd-btn:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .wd-btn.green { background: #15803d; color: #fff; }
        .wd-btn.green:hover { background: #166534; }
        .wd-btn.blue  { background: #0284c7; color: #fff; }
        .wd-btn.blue:hover { background: #0369a1; }
        .wd-btn.sm    { height: 1.75rem; padding: 0 .75rem; font-size: .75rem; }

        /* ---------- toolbar ---------- */
        .wd-top     { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; }
        .wd-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .75rem; }
        .wd-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
        .wd-field   { display: grid; gap: .25rem; font-size: .8125rem; font-weight: 600; color: var(--muted); }
        .wd-month   { width: 11rem; }
        .wd-year    { width: 7rem; }
        .wd-search  { width: 14rem; }

        @media (max-width: 640px) {
            .wd-filters, .wd-actions { width: 100%; }
            .wd-field   { flex: 1; }
            .wd-month, .wd-year { width: 100%; }
            .wd-search  { flex: 1; width: auto; }
        }

        /* ---------- table ---------- */
        .wd-tablebar       { display: flex; align-items: center; gap: .75rem; padding: .625rem .75rem; border-bottom: 1px solid var(--card-border); }
        .wd-table          { font-size: .8125rem; }            /* 13px */
        .wd-table th       { padding: .4rem .625rem; white-space: nowrap; }
        .wd-table td       { padding: .3rem .625rem; }
        .wd-table td.wd-dep { font-size: .9375rem; }           /* 15px, Amount Deposit stays a bit larger */
        .wd-status         { text-align: center; font-weight: 800; white-space: nowrap; min-width: 7rem; }
        .wd-status.closing { background: #f59e0b; color: #1f1300; }
        .wd-status.closed  { background: #16a34a; color: #fff; }

        /* ---------- modal ---------- */
        .wm-modal  { position: fixed; inset: 0; z-index: 70; display: none; align-items: center; justify-content: center; padding: 1rem; }
        .wm-modal.is-open { display: flex; }
        .wm-back   { position: absolute; inset: 0; background: rgba(15, 23, 42, .6); backdrop-filter: blur(3px); }
        .wm-panel  { position: relative; width: 100%; max-width: 54rem; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; border-radius: 1.25rem; color: var(--text); }
        .wm-top    { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .875rem 1.25rem; }
        .wm-body   { overflow-y: auto; padding: 0 1.25rem 1.25rem; display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        .wm-box    { border: 1px solid var(--card-border); border-radius: .875rem; padding: 1rem; min-width: 0; }
        .wm-h      { font-size: .75rem; font-weight: 700; color: var(--muted); margin-bottom: .35rem; }
        .wm-band   { margin: .75rem -1rem; padding: .35rem 1rem; font-size: .8125rem; font-weight: 800; background: #f59e0b; color: #1f1300; }
        .wm-line   { display: flex; justify-content: space-between; gap: 1rem; font-size: .8125rem; padding: .3rem 0; border-bottom: 1px solid var(--card-border); }
        .wm-line:last-child { border-bottom: 0; }
        .wm-total  { display: flex; justify-content: space-between; margin: .75rem -1rem -1rem; padding: .5rem 1rem; font-weight: 800; background: #f59e0b; color: #1f1300; border-radius: 0 0 .875rem .875rem; }
        .wm-file   { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .5rem .75rem; margin-top: .4rem; font-size: .8125rem; border: 1px solid var(--card-border); border-radius: .6rem; }
        .wm-file span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .wm-lbl    { display: block; font-size: .8125rem; font-weight: 700; margin-bottom: .25rem; }
        .wm-area   { width: 100%; min-height: 5.5rem; padding: .6rem .75rem; font-size: .875rem; border-radius: .7rem; resize: vertical; }
        .wm-close  { color: var(--text); border-radius: .6rem; padding: .35rem; line-height: 0; }
        .wm-close:hover { background: var(--hover); }
        @media (min-width: 768px) { .wm-body.two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

        /* ---------- add-entry modal ---------- */
        .wd-btn:disabled { opacity: .5; cursor: not-allowed; }
        form.wm-body { min-height: 0; }
        .nd-grid  { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 768px) { .nd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .nd-lbl   { display: block; font-size: .8125rem; font-weight: 700; margin-bottom: .25rem; }
        .nd-row   { display: flex; justify-content: space-between; gap: 1rem; }
        .nd-box   { border: 1px solid var(--card-border); border-radius: .875rem; overflow: hidden; }
        .nd-band  { padding: .35rem 1rem; font-size: .8125rem; font-weight: 800; background: #f59e0b; color: #1f1300; }
        .nd-trip  { padding: .55rem 1rem; font-size: .8125rem; border-bottom: 1px solid var(--card-border); display: grid; gap: .1rem; }
        .nd-other { padding: .4rem 1rem; font-size: .8125rem; border-bottom: 1px solid var(--card-border); }
        .nd-empty { padding: .6rem 1rem; font-size: .8125rem; }
        .nd-list  { overflow: visible; }   /* show every trip, no inner scrollbar */
        .nd-drop  { display: block; padding: 1.5rem 1rem; text-align: center; font-size: .8125rem; border: 2px dashed var(--card-border); border-radius: .75rem; cursor: pointer; }
        .nd-drop.over, .nd-drop:hover { border-color: var(--accent); background: var(--hover); }
        .nd-file  { display: flex; align-items: center; gap: .75rem; margin-top: .4rem; padding: .3rem .5rem .3rem .7rem; font-size: .8125rem; border: 1px solid var(--card-border); border-radius: .6rem; }
        .nd-name  { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; font-weight: 600; color: var(--accent); }
        .nd-name:hover { text-decoration: underline; }

        /* ---------- "See Detailed Breakdown" link + popup ---------- */
        .bd-link  { display: inline-block; padding: .5rem 1rem; font-size: .75rem; font-weight: 600; color: #0284c7; }
        .bd-link:hover { text-decoration: underline; }
        .bd-link[hidden] { display: none; }
        .wm-modal.bd { z-index: 75; }                           /* above the add / details popups, below the file preview */
        .bd-panel { max-width: 36rem; height: 90vh; }
        .bd-body  { flex: 1; min-height: 0; overflow-y: auto; padding: 0 1.25rem 1.25rem; }
        .bd-date  { font-size: .8125rem; }
        .bd-h     { margin: 1.1rem 0 .25rem; font-size: .9375rem; font-weight: 800; }
        .bd-item  { display: flex; justify-content: space-between; gap: 1rem; padding: .75rem .25rem; border-bottom: 1px solid var(--card-border); font-size: .8125rem; }
        .bd-item:last-child { border-bottom: 0; }
        .bd-info  { display: grid; gap: .2rem; min-width: 0; }
        .bd-sub   { margin-top: .35rem; }
        .bd-amt   { font-size: .9375rem; font-weight: 800; white-space: nowrap; font-variant-numeric: tabular-nums; }

        /* ---------- accounting / treasury section + "Mark as Closed" popup ---------- */
        .ac-box    { grid-column: 1 / -1; display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        .ac-box[hidden], .ac-side[hidden], .ac-side > [hidden] { display: none; }
        @media (min-width: 768px) { .ac-box { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .ac-side   { display: flex; flex-direction: column; min-width: 0; }
        .ac-open   { justify-content: flex-end; align-items: flex-start; gap: .75rem; }
        .ac-table  { border: 1px solid var(--card-border); border-radius: .6rem; overflow: hidden; }
        .ac-head   { padding: .55rem .75rem; font-size: .8125rem; font-weight: 700; color: var(--muted); border-bottom: 1px solid var(--card-border); }
        .ac-table .wm-file { margin: 0; border: 0; border-radius: 0; border-bottom: 1px solid var(--card-border); }
        .ac-table .wm-file:last-child { border-bottom: 0; }
        .wm-modal.cl { z-index: 75; }                           /* above the details popup, below the file preview */
        .cl-panel  { max-width: 32rem; }

        /* ---------- file preview popup (sits above the other popups) ---------- */
        .wm-modal.pv { z-index: 80; }
        .pv-panel { max-width: 60rem; height: 88vh; }
        .pv-body  { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; padding: 0 1rem 1rem; }
        .pv-body img    { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: .6rem; }
        .pv-body iframe { width: 100%; height: 100%; border: 0; border-radius: .6rem; background: #fff; }
    </style>

    <div class="py-6">
        <div class="max-w-7xl mx-auto grid gap-4 px-4 sm:px-6 lg:px-8">

            @if (session('status'))
                <div class="{{ $glass }} p-3 text-sm font-semibold" style="color:#16a34a">{{ session('status') }}</div>
            @endif

            @if (session('error'))
                <div class="{{ $glass }} p-3 text-sm font-semibold" style="color:#dc2626">{{ session('error') }}</div>
            @endif

            {{-- Toolbar --}}
            <div class="{{ $glass }} p-5">
                <div class="wd-top">
                    <form method="GET" action="{{ route('weekly-deposit.index') }}" class="wd-filters" data-loader-text="Loading deposits…">
                        <label class="wd-field">Month
                            <select name="month" class="{{ $select }} wd-month">
                                @foreach ($months as $i => $m)
                                    <option value="{{ $i }}" @selected($month === $i)>{{ $m }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="wd-field">Year
                            <select name="year" class="{{ $select }} wd-year">
                                @foreach (range(now()->year, 2023) as $y)
                                    <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="wd-btn blue">Load</button>
                    </form>

                    <div class="wd-actions">
                        <input type="search" id="fSearch" placeholder="Search" class="{{ $input }} wd-search">
                        <button type="button" onclick="openAdd()" class="wd-btn blue">+ Add Weekly Sales Monitoring OIC 2</button>
                    </div>
                </div>
            </div>

            {{-- Table --}}
            <div class="{{ $glass }} overflow-hidden">
                <div class="wd-tablebar">
                    <button type="button" class="wd-btn green" title="Export is not connected yet">Export To Excel</button>
                </div>
                <div class="overflow-auto">
                    <table class="wd-table w-full min-w-[56rem] text-left">
                        <thead style="background: var(--th-bg); color: var(--muted);">
                            <tr>
                                <th class="font-bold">Created On</th>
                                <th class="font-bold">Date Inclusive</th>
                                <th class="text-right font-bold">Sales Amount</th>
                                <th class="text-right font-bold">Amount Deposit</th>
                                <th class="font-bold">Agent</th>
                                <th class="font-bold">User</th>
                                <th class="font-bold">OIC2 Remarks</th>
                                <th class="text-center font-bold">Status</th>
                                <th><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody id="wdBody">
                            @foreach ($rows as $r)
                                @php
                                    $created = \Carbon\Carbon::parse($r->DepositedDate);
                                    $isClosed = filled($r->CloseDate);
                                    $status = $isClosed ? 'Closed' : 'For Closing';
                                @endphp
                                <tr class="wd-row border-b t-divider transition hover:bg-[color:var(--hover)]"
                                    data-text="{{ strtolower($r->AgentName . ' ' . $r->user_name . ' ' . $status . ' ' . $r->OICRemarks) }}">
                                    <td class="whitespace-nowrap">{{ $created->format('M j, Y h:i A') }}</td>
                                    <td class="whitespace-nowrap">
                                        {{ \Carbon\Carbon::parse($r->SalesDateFrom)->format('M j, Y') }} - {{ \Carbon\Carbon::parse($r->SalesDateTo)->format('M j, Y') }}
                                    </td>
                                    <td class="whitespace-nowrap text-right tabular-nums">{{ $money($r->SalesAmount) }}</td>
                                    <td class="wd-dep whitespace-nowrap text-right font-bold tabular-nums">{{ $money($r->WeeklyAmountSurrender) }}</td>
                                    <td class="whitespace-nowrap">{{ $r->AgentName }}</td>
                                    <td class="whitespace-nowrap">{{ $r->user_name }}</td>
                                    <td>{{ $r->OICRemarks }}</td>
                                    <td class="wd-status {{ $isClosed ? 'closed' : 'closing' }}">{{ $status }}</td>
                                    <td class="text-center">
                                        <button type="button" class="wd-btn blue sm" onclick="openDetails({{ $r->ID }})">See Details</button>
                                    </td>
                                </tr>
                            @endforeach
                            <tr id="wdEmpty" class="{{ count($rows) ? 'hidden' : '' }}"><td colspan="9" class="t-muted py-6 text-center">No records found.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t t-divider px-5 py-3 text-xs t-muted"><span id="wdCount">{{ count($rows) }}</span> record(s)</div>
            </div>
        </div>
    </div>

    {{-- Details popup --}}
    <div id="dtModal" class="wm-modal" role="dialog" aria-modal="true" aria-labelledby="dtTitle">
        <div class="wm-back" onclick="closeModal('dtModal')"></div>
        <div class="glass wm-panel">
            <div class="wm-top">
                <h3 id="dtTitle" class="text-base font-bold">Details</h3>
                <div class="flex items-center gap-3">
                    <p class="text-sm"><span class="t-muted">Status :</span> <b id="dtStatus"></b></p>
                    <button type="button" onclick="closeModal('dtModal')" aria-label="Close" class="wm-close">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
            </div>

            <div class="wm-body two">
                {{-- left: remitted trips --}}
                <div class="grid gap-4 content-start">
                    <div class="wm-box">
                        <p class="wm-h">Date Inclusive</p>
                        <p class="text-sm font-semibold"><span id="dtFrom"></span> to <span id="dtTo"></span></p>
                    </div>

                    <div>
                        <div class="wm-box">
                            <div class="wm-band" style="margin-top:-1rem;border-radius:.875rem .875rem 0 0">Remitted Trip Sales</div>
                            <div id="dtTrips"></div>

                            <div class="wm-band">Other Sales Transmitted</div>
                            <div id="dtOther"></div>

                            <div class="wm-total"><span>Total Sales :</span><span id="dtTotal"></span></div>
                        </div>
                        <button type="button" id="dtBd" class="bd-link" hidden>(See Detailed Breakdown)</button>
                    </div>
                </div>

                {{-- right: deposit info --}}
                <div class="grid gap-4 content-start">
                    <div class="wm-box">
                        <p class="wm-h">OIC2 File Attachment</p>
                        <div id="dtFiles"></div>
                    </div>

                    <div class="wm-box">
                        <label class="wm-lbl" for="dtExpected">Total Sales Deposited *</label>
                        <input id="dtExpected" readonly class="t-input block h-9 w-full rounded-lg px-3 text-sm tabular-nums">

                        <label class="wm-lbl mt-3" for="dtOic">OIC Remarks</label>
                        <textarea id="dtOic" readonly class="t-input wm-area"></textarea>
                    </div>
                </div>

                {{-- Accounting / Treasury (full width, below the OIC2 section) --}}
                <div id="dtAcctBox" class="wm-box ac-box" hidden>
                    {{-- still "For Closing": only Accounting / Treasury see this --}}
                    <div id="dtToClose" class="ac-side ac-open" hidden>
                        <p class="text-sm">For Accounting/Treasury</p>
                        <button type="button" id="btnOpenClose" class="wd-btn blue">Mark as Closed</button>
                    </div>

                    {{-- already closed: view only --}}
                    <div id="dtDone" class="ac-side" hidden>
                        <label class="wm-lbl" for="dtAcct">Accounting Remarks</label>
                        <textarea id="dtAcct" readonly class="t-input wm-area" placeholder="N/A"></textarea>
                        <p id="dtClosed" class="mt-3 text-sm"></p>
                    </div>

                    <div class="ac-side">
                        <p class="wm-lbl">File Attachment</p>
                        <div class="ac-table">
                            <div class="ac-head">File Name</div>
                            <div id="dtAcctFiles"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Mark as Closed popup (Accounting / Treasury) --}}
    <div id="clModal" class="wm-modal cl" role="dialog" aria-modal="true" aria-labelledby="clTitle">
        <div class="wm-back" onclick="closeModal('clModal')"></div>
        <div class="glass wm-panel cl-panel">
            <div class="wm-top">
                <h3 id="clTitle" class="text-base font-bold">Mark as Closed</h3>
                <button type="button" onclick="closeModal('clModal')" aria-label="Close" class="wm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <form id="clForm" method="POST" action="" enctype="multipart/form-data" class="wm-body">
                @csrf
                <input type="hidden" id="clId" name="close_id">

                @if ($errors->close->any())
                    <ul id="clErrors" class="list-disc pl-5 text-sm" style="color:#dc2626">
                        @foreach ($errors->close->all() as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                @endif

                <div>
                    <p class="nd-lbl">Attachments</p>
                    <p id="clNone" class="t-muted mb-1 text-xs">No Attached File/s</p>
                    <label id="clDrop" class="nd-drop t-muted" for="clFiles">
                        Drop a file here or <b class="t-accent">browse to upload</b>
                        <br><span class="text-xs">JPG, PNG or PDF, up to 5 MB each</span>
                        <input id="clFiles" type="file" name="acct_files[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="hidden">
                    </label>
                    <div id="clFileList"></div>
                </div>

                <div>
                    <label class="nd-lbl" for="clRem">Remarks</label>
                    <textarea id="clRem" name="acct_remarks" maxlength="500" class="t-input wm-area">{{ old('acct_remarks') }}</textarea>
                </div>

                <div>
                    <button type="submit" id="btnProceed" class="wd-btn blue">Proceed</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Add entry popup --}}
    <div id="adModal" class="wm-modal" role="dialog" aria-modal="true" aria-labelledby="adTitle">
        <div class="wm-back" onclick="closeModal('adModal')"></div>
        <div class="glass wm-panel">
            <div class="wm-top">
                <h3 id="adTitle" class="text-base font-bold">
                    New Weekly Deposit Monitoring Entry <span class="t-muted text-sm font-semibold">(For OIC2)</span>
                </h3>
                <button type="button" onclick="closeModal('adModal')" aria-label="Close" class="wm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <form id="ndForm" method="POST" action="{{ route('weekly-deposit.store') }}" enctype="multipart/form-data" class="wm-body">
                @csrf

                @if ($errors->any())
                    <ul class="list-disc pl-5 text-sm" style="color:#dc2626">
                        @foreach ($errors->all() as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                @endif

                {{-- Date inclusive --}}
                <div class="wm-box">
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label class="nd-lbl" for="dFrom">From Date</label>
                            <input type="date" id="dFrom" name="date_from" value="{{ old('date_from', $from) }}" class="{{ $input }}" style="width:11rem" required>
                        </div>
                        <div>
                            <label class="nd-lbl" for="dTo">To Date</label>
                            <input type="date" id="dTo" name="date_to" value="{{ old('date_to', $to) }}" max="{{ now()->toDateString() }}" class="{{ $input }}" style="width:11rem" required>
                        </div>
                        <button type="button" id="btnLoad" class="wd-btn blue">Load Sales</button>
                        <span id="ndMsg" class="t-muted text-xs"></span>
                    </div>
                    @if ($lastFrom)
                        <p class="t-muted mt-3 text-xs">Last remitted date range: {{ $lastFrom }} - {{ $lastTo }}</p>
                    @endif
                </div>

                <div class="nd-grid">
                    {{-- Trips + other + total --}}
                    <div class="nd-box">
                        <div class="nd-band">Received Trip Sales</div>
                        <div id="ndTrips" class="nd-list"><p class="t-muted nd-empty">Press "Load Sales" to load.</p></div>

                        <div class="nd-band">Other Sales Transmitted</div>
                        <div id="ndOther"></div>

                        <div class="nd-band nd-row"><span>Total Sales Remitted :</span><span id="ndTotal" class="tabular-nums">0.00</span></div>
                        <button type="button" id="ndBd" class="bd-link" hidden>(See Detailed Breakdown)</button>
                    </div>

                    {{-- Attachments --}}
                    <div class="wm-box content-start">
                        <p class="nd-lbl">File Attachment</p>
                        <label id="ndDrop" class="nd-drop t-muted" for="ndFiles">
                            Drop files here or <b class="t-accent">browse</b> to upload
                            <br><span class="text-xs">JPG, PNG or PDF, up to 5 MB each</span>
                            <input id="ndFiles" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="hidden">
                        </label>
                        <div id="ndFileList"></div>
                    </div>
                </div>

                {{-- Amount + remarks --}}
                <div class="wm-box nd-grid">
                    <div>
                        <label class="nd-lbl" for="ndAmt">Weekly Amount Deposit *</label>
                        <input type="number" step="0.01" min="0" id="ndAmt" name="weekly_amount" value="{{ old('weekly_amount') }}" class="{{ $input }} text-right tabular-nums" required>
                    </div>
                    <div>
                        <label class="nd-lbl" for="ndRem">Remarks</label>
                        <textarea id="ndRem" name="remarks" maxlength="500" class="t-input wm-area">{{ old('remarks') }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeModal('adModal')" class="wd-btn blue">Cancel</button>
                    <button type="submit" id="btnSave" class="wd-btn green" disabled>Mark as Deposited</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Detailed breakdown popup (per trip + per terminal) --}}
    <div id="bdModal" class="wm-modal bd" role="dialog" aria-modal="true" aria-labelledby="bdTitle">
        <div class="wm-back" onclick="closeModal('bdModal')"></div>
        <div class="glass wm-panel bd-panel">
            <div class="wm-top">
                <h3 id="bdTitle" class="text-base font-bold">Detailed Breakdown</h3>
                <button type="button" onclick="closeModal('bdModal')" aria-label="Close" class="wm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="bd-body">
                <p class="bd-date"><span class="t-muted">Date Inclusive :</span> <span id="bdRange"></span></p>

                <p class="bd-h">Sales Amount Remitted per Trip</p>
                <div id="bdTrips"></div>

                <p class="bd-h">From Other Transmittal</p>
                <div id="bdOther"></div>
            </div>
        </div>
    </div>

    {{-- File preview popup (image / PDF) --}}
    <div id="pvModal" class="wm-modal pv" role="dialog" aria-modal="true" aria-labelledby="pvTitle">
        <div class="wm-back" onclick="closePreview()"></div>
        <div class="glass wm-panel pv-panel">
            <div class="wm-top">
                <h3 id="pvTitle" class="text-base font-bold" style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></h3>
                <button type="button" onclick="closePreview()" aria-label="Close preview" class="wm-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div id="pvBody" class="pv-body"></div>
        </div>
    </div>

    <script>
    (function () {
        const $   = id => document.getElementById(id);
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const fmt = n => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const dayText = s => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }); };
        const showUrl = @json(route('weekly-deposit.show', ['id' => '__ID__']));

        /* ---------- search (month/year are filtered on the server by "Load") ---------- */
        function search() {
            const q = $('fSearch').value.trim().toLowerCase();
            let n = 0;
            document.querySelectorAll('.wd-row').forEach(tr => {
                const ok = !q || tr.dataset.text.includes(q);
                tr.classList.toggle('hidden', !ok);
                if (ok) n++;
            });
            $('wdEmpty').classList.toggle('hidden', n > 0);
            $('wdCount').textContent = n;
        }
        $('fSearch').addEventListener('input', search);

        /* ---------- popup ---------- */
        window.closeModal = id => {
            $(id).classList.remove('is-open');
            // keep the page locked if another popup is still open underneath
            document.body.style.overflow = document.querySelector('.wm-modal.is-open') ? 'hidden' : '';
        };
        const open = id => { $(id).classList.add('is-open'); document.body.style.overflow = 'hidden'; };

        /* ---------- detailed breakdown popup ---------- */
        // each popup keeps its own data: { from, to, trips_detail, other_detail }
        let dtData = null, adData = null;

        function showBreakdown(d) {
            if (!d) return;

            $('bdRange').textContent = d.from + ' to ' + d.to;

            $('bdTrips').innerHTML = d.trips_detail.length
                ? d.trips_detail.map(t => `
                    <div class="bd-item">
                        <div class="bd-info">
                            <span>${esc(t.when)}</span>
                            <span>${esc(t.vessel)}</span>
                            <span>${esc(t.location)}</span>
                            <span class="bd-sub">${esc(t.terminal)}</span>
                            <span class="bd-sub">Sales Variance : ${fmt(t.variance)}</span>
                            <span>Remarks : ${esc(t.remarks)}</span>
                        </div>
                        <b class="bd-amt">${fmt(t.amount)}</b>
                    </div>`).join('')
                : '<p class="t-muted text-sm">No trip sales.</p>';

            $('bdOther').innerHTML = d.other_detail.length
                ? d.other_detail.map(o => `
                    <div class="bd-item">
                        <div class="bd-info">
                            <span>${esc(o.range)}</span>
                            <span>${esc(o.category)}</span>
                            <span class="bd-sub">${esc(o.terminal)}</span>
                        </div>
                        <b class="bd-amt">${fmt(o.amount)}</b>
                    </div>`).join('')
                : '<p class="t-muted text-sm">None.</p>';

            $('bdModal').querySelector('.bd-body').scrollTop = 0;
            open('bdModal');
        }
        $('dtBd').addEventListener('click', () => showBreakdown(dtData));
        $('ndBd').addEventListener('click', () => showBreakdown(adData));

        // read-only file rows used by both attachment lists in "See Details"
        const fileRows = (files, empty) => files.length
            ? files.map(f =>
                `<div class="wm-file">
                    <button type="button" class="nd-name" data-url="${esc(f.url)}" data-name="${esc(f.name)}" title="Click to preview">${esc(f.name)}</button>
                    <button type="button" class="wd-btn blue sm" data-url="${esc(f.url)}" data-name="${esc(f.name)}">View</button>
                </div>`).join('')
            : empty;

        let dtId = null;   // deposit currently shown in "See Details"

        window.openDetails = async function (id) {
            dtId = id;
            $('dtAcctBox').hidden = true;
            $('dtAcctFiles').innerHTML = '';
            ['dtStatus', 'dtFrom', 'dtTo', 'dtTotal', 'dtClosed'].forEach(i => $(i).textContent = '');
            ['dtOther', 'dtFiles'].forEach(i => $(i).innerHTML = '');
            ['dtExpected', 'dtOic', 'dtAcct'].forEach(i => $(i).value = '');
            $('dtTrips').innerHTML = '<p class="t-muted text-sm">Loading...</p>';
            dtData = null;
            $('dtBd').hidden = true;
            open('dtModal');

            try {
                const req = fetch(showUrl.replace('__ID__', id), { headers: { 'Accept': 'application/json' } });
                const res = await (window.Loader ? Loader.track(req, 'Loading details…') : req);
                if (!res.ok) throw new Error();
                const r = await res.json();

                $('dtStatus').textContent = r.status;
                $('dtFrom').textContent   = r.from;
                $('dtTo').textContent     = r.to;

                // summary: only the trip date/time, the received amount and the sales variance
                $('dtTrips').innerHTML = r.trips.length
                    ? r.trips.map(t =>
                        `<div class="wm-line"><div><b>${esc(t.when)}</b><br><span class="t-muted">Sales Variance</span></div>
                         <div class="text-right"><b>${fmt(t.amount)}</b><br>${fmt(t.variance)}</div></div>`).join('')
                    : '<p class="t-muted text-sm">No trip sales.</p>';

                // summary: one total per category
                $('dtOther').innerHTML = r.other.length
                    ? r.other.map(o => `<div class="wm-line"><span>${esc(o.category)}</span><b>${fmt(o.amount)}</b></div>`).join('')
                    : '<p class="t-muted text-sm">None.</p>';

                $('dtTotal').textContent = fmt(r.total);

                dtData = { from: r.from, to: r.to, trips_detail: r.trips_detail, other_detail: r.other_detail };
                $('dtBd').hidden = !(r.trips.length || r.other.length);

                $('dtFiles').innerHTML = fileRows(r.files, '<p class="t-muted text-sm">No attachments.</p>');

                $('dtExpected').value = fmt(r.expected);
                $('dtOic').value  = r.oic_rem ?? '';
                $('dtAcct').value = r.acct_rem ?? '';
                $('dtClosed').textContent = r.closed_on
                    ? 'Closed on (' + r.closed_on + ')' + (r.closed_by ? ' by ' + r.closed_by : '')
                    : '';

                // accounting section: closed = everyone can view; for closing = Accounting / Treasury only
                const isClosed = r.status === 'Closed';
                $('dtDone').hidden    = !isClosed;
                $('dtToClose').hidden = !r.can_close;
                $('dtAcctBox').hidden = !(isClosed || r.can_close);
                $('dtAcctFiles').innerHTML = fileRows(r.acct_files, '<p class="t-muted p-3 text-sm">No attachments.</p>');
            } catch (e) {
                $('dtTrips').innerHTML = '<p class="text-sm" style="color:#dc2626">Could not load details. Please try again.</p>';
            }
        };

        /* ---------- add entry ---------- */
        const tripsUrl = @json(route('weekly-deposit.trips'));
        const DEF = @json(['from' => $from, 'to' => $to]);

        function resetSales(msg) {
            $('ndTrips').innerHTML = '<p class="t-muted nd-empty">' + esc(msg) + '</p>';
            $('ndOther').innerHTML = '';
            $('ndTotal').textContent = '0.00';
            $('btnSave').disabled = true;
            adData = null;
            $('ndBd').hidden = true;
        }

        function renderSales(d, from, to) {
            // summary: only the trip date/time, the received amount and the sales variance
            $('ndTrips').innerHTML = d.trips.length
                ? d.trips.map(t => `
                    <div class="nd-trip">
                        <div class="nd-row"><b>${esc(t.when)}</b><b class="tabular-nums">${fmt(t.amount)}</b></div>
                        <div class="nd-row"><span class="t-muted">Sales Variance</span><span class="tabular-nums">${fmt(t.variance)}</span></div>
                    </div>`).join('')
                : '<p class="t-muted nd-empty">No received trip sales in this date range.</p>';

            // summary: one total per category
            $('ndOther').innerHTML = d.other.length
                ? d.other.map(o => `<div class="nd-other nd-row"><span>${esc(o.category)}</span><b class="tabular-nums">${fmt(o.amount)}</b></div>`).join('')
                : '<p class="t-muted nd-empty">No other sales transmitted.</p>';

            $('ndTotal').textContent = fmt(d.total);
            $('btnSave').disabled = !(d.trips.length || d.other.length);

            adData = { from: dayText(from), to: dayText(to), trips_detail: d.trips_detail, other_detail: d.other_detail };
            $('ndBd').hidden = !(d.trips.length || d.other.length);
        }

        async function loadSales() {
            const from = $('dFrom').value, to = $('dTo').value;
            if (!from || !to) { $('ndMsg').textContent = 'Select both dates.'; return; }
            if (to < from)    { $('ndMsg').textContent = 'To Date must be on or after From Date.'; return; }

            $('btnLoad').disabled = true;
            $('ndMsg').textContent = '';
            try {
                // page-loader spinner (components/page-loader.blade.php) while the sales load
                const req = fetch(tripsUrl + '?' + new URLSearchParams({ date_from: from, date_to: to }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const res = await (window.Loader ? Loader.track(req, 'Loading sales…') : req);
                if (!res.ok) throw new Error();
                renderSales(await res.json(), from, to);
                $('ndMsg').textContent = '';
            } catch (e) {
                resetSales('Could not load sales. Please try again.');
                $('ndMsg').textContent = '';
            }
            $('btnLoad').disabled = false;
        }

        $('btnLoad').addEventListener('click', loadSales);
        ['dFrom', 'dTo'].forEach(id => $(id).addEventListener('change', () => resetSales('Dates changed. Press "Load Sales".')));

        $('ndForm').addEventListener('submit', e => {
            if (!confirm('Mark this weekly deposit as deposited?')) { e.preventDefault(); return; }
            $('btnSave').disabled = true;
        });

        /* ---------- file preview popup ---------- */
        let pvObjectUrl = null;
        const isPdf = (name, type) => type === 'application/pdf' || /\.pdf$/i.test(name);

        function showPreview(name, url, pdf, isObjectUrl) {
            $('pvTitle').textContent = name;
            $('pvBody').innerHTML = pdf
                ? `<iframe src="${esc(url)}" title="${esc(name)}"></iframe>`
                : `<img src="${esc(url)}" alt="${esc(name)}">`;
            pvObjectUrl = isObjectUrl ? url : null;
            open('pvModal');
        }

        window.closePreview = function () {
            $('pvModal').classList.remove('is-open');
            $('pvBody').innerHTML = '';
            if (pvObjectUrl) { URL.revokeObjectURL(pvObjectUrl); pvObjectUrl = null; }
            // keep the page locked if the add / details popup is still open underneath
            document.body.style.overflow = document.querySelector('.wm-modal.is-open') ? 'hidden' : '';
        };

        // saved files in "See Details": click the name or View to preview
        ['dtFiles', 'dtAcctFiles'].forEach(id => $(id).addEventListener('click', e => {
            const b = e.target.closest('[data-url]');
            if (b) showPreview(b.dataset.name, b.dataset.url, isPdf(b.dataset.name, ''), false);
        }));

        /* ---------- new files (add entry + mark as closed) ---------- */
        const MAX_FILES = 10;

        function uploader(inputId, dropId, listId, onChange) {
            const input = $(inputId), drop = $(dropId), list = $(listId);
            let picked = [];

            // an <input type=file> can't remove a single file, so rebuild its list from `picked`
            const refresh = () => {
                const dt = new DataTransfer();
                picked.forEach(f => dt.items.add(f));
                input.files = dt.files;

                list.innerHTML = picked.map((f, i) => `
                    <div class="nd-file">
                        <button type="button" class="nd-name" data-pv="${i}" title="Click to preview">${esc(f.name)}</button>
                        <span class="t-muted">${(f.size / 1024).toFixed(0)} KB</span>
                        <button type="button" class="wm-close" data-rm="${i}" aria-label="Remove ${esc(f.name)}" title="Remove">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>`).join('');

                if (onChange) onChange(picked.length);
            };

            const add = files => {
                Array.from(files).forEach(f => {
                    if (picked.length >= MAX_FILES) return;
                    const dup = picked.some(p => p.name === f.name && p.size === f.size && p.lastModified === f.lastModified);
                    if (!dup) picked.push(f);
                });
                refresh();
            };

            input.addEventListener('change', () => add(input.files));

            list.addEventListener('click', e => {
                const pv = e.target.closest('[data-pv]');
                const rm = e.target.closest('[data-rm]');
                if (pv) {
                    const f = picked[+pv.dataset.pv];
                    showPreview(f.name, URL.createObjectURL(f), isPdf(f.name, f.type), true);
                } else if (rm) {
                    picked.splice(+rm.dataset.rm, 1);
                    refresh();
                }
            });

            ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
            ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
            drop.addEventListener('drop', e => add(e.dataTransfer.files));

            return { clear: () => { picked = []; refresh(); } };
        }

        const addUpload   = uploader('ndFiles', 'ndDrop', 'ndFileList');
        const closeUpload = uploader('clFiles', 'clDrop', 'clFileList', n => $('clNone').hidden = n > 0);

        /* ---------- mark as closed ---------- */
        const closeUrl = @json(route('weekly-deposit.close', ['id' => '__ID__']));

        // keep = true when re-opening after a validation error (keeps the typed remarks)
        function openCloseModal(id, keep) {
            $('clForm').action = closeUrl.replace('__ID__', id);
            $('clId').value = id;
            if (!keep) {
                $('clRem').value = '';
                if ($('clErrors')) $('clErrors').remove();
            }
            closeUpload.clear();
            $('btnProceed').disabled = false;
            open('clModal');
        }
        $('btnOpenClose').addEventListener('click', () => openCloseModal(dtId));

        $('clForm').addEventListener('submit', e => {
            if (!confirm('Mark this weekly deposit as closed?')) { e.preventDefault(); return; }
            $('btnProceed').disabled = true;
        });

        // keep = true when re-opening after a validation error (keeps what the user typed)
        window.openAdd = function (keep) {
            if (!keep) {
                $('dFrom').value = DEF.from;
                $('dTo').value   = DEF.to;
                $('ndAmt').value = '';
                $('ndRem').value = '';
                addUpload.clear();
            }
            open('adModal');
            loadSales();
        };

        document.addEventListener('keydown', e => {
            if (e.key !== 'Escape') return;
            if ($('pvModal').classList.contains('is-open')) { closePreview(); return; }        // preview sits on top
            if ($('bdModal').classList.contains('is-open')) { closeModal('bdModal'); return; } // then the breakdown
            if ($('clModal').classList.contains('is-open')) { closeModal('clModal'); return; } // then "Mark as Closed"
            ['adModal', 'dtModal'].forEach(id => { if ($(id).classList.contains('is-open')) closeModal(id); });
        });

        @if ($errors->any())
            openAdd(true);
        @endif

        @if ($errors->close->any())
            openDetails(@json((int) old('close_id')));
            openCloseModal(@json((int) old('close_id')), true);
        @endif
    })();
    </script>
</x-app-layout>
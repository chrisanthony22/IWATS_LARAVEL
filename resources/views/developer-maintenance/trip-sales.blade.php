<x-app-layout>
    <style>
        /* Scoped to this page. Uses your theme variables, so light and dark both work. */
        .dm-wrap  { max-width: 72rem; margin: 0 auto; padding: 1.25rem 1rem 2rem; display: grid; gap: 1.1rem; }
        .dm-card  { background: var(--card); color: var(--text); border: 1px solid var(--card-border);
                    border-radius: 6px; box-shadow: var(--shadow); overflow: hidden;
                    -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); }
        .dm-head  { background: var(--card-head); border-bottom: 1px solid var(--card-border);
                    padding: .6rem 1.1rem; font-weight: 700; font-size: .92rem; color: var(--title);
                    display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
        .dm-body  { padding: 1.1rem 1.25rem; }
        .dm-muted { color: var(--muted); font-size: .85rem; line-height: 1.5; }

        .dm-drop  { border: 2px dashed var(--input-border); border-radius: 8px; padding: 1.6rem 1rem; text-align: center;
                    background: var(--hover); cursor: pointer; transition: all .15s; display: block; }
        .dm-drop:hover, .dm-drop.on { border-color: var(--accent); background: var(--bubble); }
        .dm-drop b { color: var(--text); display: block; font-size: .95rem; }
        .dm-drop svg { width: 2.2rem; height: 2.2rem; color: var(--accent); margin: 0 auto .4rem; display: block; }
        .dm-file  { margin-top: .7rem; font-size: .85rem; color: var(--text); font-weight: 600; }

        .dm-btn   { background: var(--pri-bg); color: var(--pri-text); border: 1px solid var(--pri-border); border-radius: 4px;
                    font-weight: 700; font-size: .9rem; padding: .55rem 1.4rem; cursor: pointer; transition: all .15s; }
        .dm-btn:hover { background: var(--pri-hover); }
        .dm-btn:disabled { opacity: .55; cursor: not-allowed; }
        .dm-btn2  { background: var(--btn-bg); color: var(--btn-text); border: 1px solid var(--btn-border); border-radius: 4px;
                    font-weight: 600; font-size: .9rem; padding: .55rem 1.2rem; cursor: pointer; }
        .dm-btn2:hover { background: var(--btn-hover); }

        .dm-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: .7rem; }
        .dm-stat  { border: 1px solid var(--card-border); border-radius: 6px; padding: .7rem .85rem; background: var(--hover); }
        .dm-stat span { display: block; font-size: .72rem; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
        .dm-stat b { display: block; font-size: 1.35rem; color: var(--text); margin-top: .1rem; }
        .dm-stat.ok b { color: #16a34a; } .dm-stat.warn b { color: #d97706; } .dm-stat.bad b { color: #dc2626; }

        .dm-alert { border-radius: 6px; padding: .75rem 1rem; font-size: .88rem; border: 1px solid; }
        .dm-alert.bad  { border-color: rgba(220,38,38,.5);  background: rgba(220,38,38,.12); }
        .dm-alert.warn { border-color: rgba(217,119,6,.5);  background: rgba(217,119,6,.12); }
        .dm-alert.ok   { border-color: rgba(34,197,94,.5);  background: rgba(34,197,94,.12); }
        .dm-alert ul { margin: .35rem 0 0; padding-left: 1.2rem; list-style: disc; }

        .dm-scroll { overflow-x: auto; border: 1px solid var(--card-border); border-radius: 6px; }
        .dm-table { width: 100%; border-collapse: collapse; font-size: .78rem; color: var(--text); white-space: nowrap; }
        .dm-table th { background: var(--th-bg); color: var(--muted); font-weight: 600; text-align: left; padding: .4rem .6rem;
                       border-bottom: 1px solid var(--card-border); }
        .dm-table td { padding: .35rem .6rem; border-bottom: 1px solid var(--row-border); }
        .dm-table td.n { text-align: right; font-variant-numeric: tabular-nums; }
        .dm-table tbody tr:hover { background: var(--row-hover); }

        .dm-opts  { display: grid; gap: .6rem; }
        .dm-opt   { display: flex; gap: .6rem; align-items: flex-start; font-size: .88rem; cursor: pointer; }
        .dm-opt input { margin-top: .2rem; }
        .dm-opt small { display: block; color: var(--muted); font-size: .78rem; }
        .dm-actions { display: flex; gap: .7rem; flex-wrap: wrap; align-items: center; margin-top: 1rem; }
    </style>

    <div class="dm-wrap">

        {{-- Page title --}}
        <div>
            <div class="t-title" style="font-size:1.2rem">Import Trip Sales</div>
            <div class="dm-muted">Developer's Maintenance · loads an Excel file into the <b>OICTripSales</b> table.</div>
        </div>

        {{-- Result of the last save --}}
        @if ($result)
            <div class="dm-alert ok">
                <b>Done.</b> {{ $result['file'] }} was saved to the database.
                <ul>
                    <li>{{ number_format($result['inserted']) }} new row(s) added</li>
                    @if ($result['updated'])<li>{{ number_format($result['updated']) }} existing row(s) updated</li>@endif
                    @if ($result['skipped'])<li>{{ number_format($result['skipped']) }} row(s) skipped because the ID already exists</li>@endif
                    @if ($result['blocked'])<li>{{ number_format($result['blocked']) }} row(s) skipped because a related record was not found</li>@endif
                    @if ($result['invalid'])<li>{{ number_format($result['invalid']) }} row(s) in the file had errors and were not imported</li>@endif
                </ul>
            </div>
        @endif

        @if (session('lost'))
            <div class="dm-alert bad"><b>Problem</b><ul><li>{{ session('lost') }}</li></ul></div>
        @endif

        @if ($errors->any())
            <div class="dm-alert bad">
                <b>Problem</b>
                <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- 1. Upload --}}
        @if (! $payload)
            <div class="dm-card">
                <div class="dm-head">1. Choose the Excel file</div>
                <div class="dm-body">
                    <form method="POST" action="{{ route('developer.trip-sales.upload') }}" enctype="multipart/form-data"
                          x-data="{ name: '', over: false, busy: false }" @submit="busy = true">
                        @csrf

                        <label class="dm-drop" :class="over ? 'on' : ''"
                               @dragover.prevent="over = true" @dragleave.prevent="over = false"
                               @drop.prevent="over = false; $refs.f.files = $event.dataTransfer.files; name = $refs.f.files[0]?.name || ''">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                            </svg>
                            <b>Click to choose a file, or drop it here</b>
                            <span class="dm-muted">.xlsx only · up to 20 MB</span>
                            <input x-ref="f" type="file" name="file" accept=".xlsx" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden"
                                   @change="name = $event.target.files[0]?.name || ''">
                            <div class="dm-file" x-show="name" x-cloak x-text="name"></div>
                        </label>

                        <div class="dm-actions">
                            <button type="submit" class="dm-btn" :disabled="! name || busy" x-text="busy ? 'Reading file...' : 'Upload and preview'">Upload and preview</button>
                            <span class="dm-muted">Nothing is saved yet. You review the data first.</span>
                        </div>
                    </form>

                    <div class="dm-muted" style="margin-top:1.1rem">
                        <b>Expected columns (row 1):</b> the first column is the ID (its header can be empty), then
                        AgentID, CashSales, Gcash, Paymaya, AmountSurrendered, CashVariance, ETD, TripLocation, VesselName,
                        TripSalesStatusID, PreparedBy, CreatedOn, TripDate, TerminalName, DateRecieved, TripID, VesselID,
                        OIC2TotalCashRecieved, QRPH, AdvanceBook, RecievedBy, Remarks. The order does not matter.
                    </div>
                </div>
            </div>
        @endif

        {{-- 2. Preview and save --}}
        @if ($payload)
            @php
                $rows      = $payload['rows'];
                $count     = count($rows);
                $existing  = count($preview['existing']);
                $new       = $count - $existing;
                $invalid   = $payload['invalid'];
                $dates     = array_column($rows, 'TripDate');
                $byTerm    = [];
                foreach ($rows as $r) { $k = $r['TerminalName'] ?: '(no terminal)'; $byTerm[$k] = ($byTerm[$k] ?? 0) + 1; }
                arsort($byTerm);
                $fkIssues  = array_filter($preview['fk'], fn ($f) => $f['missing']);
                $hasNullable = (bool) array_intersect(array_keys($fkIssues), ['PreparedBy', 'RecievedBy']);
                $hasHard     = isset($fkIssues['TripSalesStatusID']);
            @endphp

            <div class="dm-card">
                <div class="dm-head">
                    <span>2. Review: {{ $payload['name'] }}</span>
                    <span class="dm-muted">Trip dates {{ min($dates) }} to {{ max($dates) }}</span>
                </div>
                <div class="dm-body" style="display:grid;gap:1rem">

                    <div class="dm-stats">
                        <div class="dm-stat"><span>Rows in file</span><b>{{ number_format($payload['total']) }}</b></div>
                        <div class="dm-stat ok"><span>Valid rows</span><b>{{ number_format($count) }}</b></div>
                        <div class="dm-stat ok"><span>New (not in DB)</span><b>{{ number_format($new) }}</b></div>
                        <div class="dm-stat {{ $existing ? 'warn' : '' }}"><span>Already in DB</span><b>{{ number_format($existing) }}</b></div>
                        <div class="dm-stat {{ $invalid ? 'bad' : '' }}"><span>Rows with errors</span><b>{{ number_format(count($invalid)) }}</b></div>
                    </div>

                    @if ($invalid)
                        <div class="dm-alert bad">
                            <b>{{ count($invalid) }} row(s) have errors and will NOT be imported.</b>
                            <ul>
                                @foreach (array_slice($invalid, 0, 30) as $bad)
                                    <li>Excel row {{ $bad['line'] }}: {{ implode(' ', $bad['errors']) }}</li>
                                @endforeach
                                @if (count($invalid) > 30)<li>...and {{ count($invalid) - 30 }} more.</li>@endif
                            </ul>
                        </div>
                    @endif

                    @foreach ($fkIssues as $col => $f)
                        <div class="dm-alert warn">
                            <b>{{ $col }}:</b> {{ number_format($f['rows']) }} row(s) use {{ count($f['missing']) }} value(s) that do not exist in
                            <b>{{ $f['table'] }}</b>:
                            {{ implode(', ', array_slice($f['missing'], 0, 25)) }}{{ count($f['missing']) > 25 ? ', ...' : '' }}
                        </div>
                    @endforeach

                    {{-- Per terminal --}}
                    <div>
                        <div class="t-title" style="font-size:.9rem;margin-bottom:.4rem">Rows per terminal</div>
                        <div class="dm-scroll">
                            <table class="dm-table">
                                <thead><tr><th>Terminal</th><th style="text-align:right">Rows</th></tr></thead>
                                <tbody>
                                @foreach ($byTerm as $t => $n)
                                    <tr><td>{{ $t }}</td><td class="n">{{ number_format($n) }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Sample --}}
                    <div>
                        <div class="t-title" style="font-size:.9rem;margin-bottom:.4rem">First {{ count($sample) }} rows as they will be saved</div>
                        <div class="dm-scroll">
                            <table class="dm-table">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Agent</th><th>Terminal</th><th>Trip date</th><th>ETD</th><th>Vessel</th>
                                        <th style="text-align:right">Cash</th><th style="text-align:right">Gcash</th>
                                        <th style="text-align:right">PayMaya</th><th style="text-align:right">QRPH</th>
                                        <th style="text-align:right">Adv. book</th><th style="text-align:right">Surrendered</th>
                                        <th style="text-align:right">Variance</th><th>Status</th><th>Received</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @foreach ($sample as $r)
                                    <tr>
                                        <td>{{ $r['ID'] }}</td><td>{{ $r['AgentID'] }}</td><td>{{ $r['TerminalName'] }}</td>
                                        <td>{{ $r['TripDate'] }}</td><td>{{ $r['ETD'] }}</td><td>{{ $r['VesselName'] }}</td>
                                        <td class="n">{{ number_format((float) $r['CashSales'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['Gcash'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['PayMaya'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['QRPH'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['AdvanceBook'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['AmountSurrendered'], 2) }}</td>
                                        <td class="n">{{ number_format((float) $r['CashVariance'], 2) }}</td>
                                        <td>{{ $r['TripSalesStatusID'] }}</td><td>{{ $r['DateRecieved'] }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Save options --}}
                    <form method="POST" action="{{ route('developer.trip-sales.save') }}"
                          x-data="{ busy: false }"
                          @submit="if (! confirm('Save {{ $count }} row(s) to the OICTripSales table?')) { $event.preventDefault(); return; } busy = true">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">

                        <div class="dm-opts">
                            <label class="dm-opt">
                                <input type="radio" name="mode" value="skip" checked>
                                <span>Skip rows that already exist
                                    <small>Only the {{ number_format($new) }} new row(s) are added. Existing rows are left untouched. (Safest)</small></span>
                            </label>
                            <label class="dm-opt">
                                <input type="radio" name="mode" value="overwrite">
                                <span>Overwrite rows that already exist
                                    <small>The {{ number_format($existing) }} matching ID(s) are updated with the values from the file.</small></span>
                            </label>

                            @if ($hasNullable)
                                <label class="dm-opt">
                                    <input type="checkbox" name="null_missing" value="1" checked>
                                    <span>Leave PreparedBy / RecievedBy empty when that user does not exist
                                        <small>If unchecked, those rows are skipped.</small></span>
                                </label>
                            @endif
                        </div>

                        @if ($hasHard)
                            <div class="dm-alert warn" style="margin-top:.8rem">
                                Rows whose TripSalesStatusID does not exist cannot be saved and will be skipped.
                            </div>
                        @endif

                        <div class="dm-actions">
                            <button type="submit" class="dm-btn" :disabled="busy" x-text="busy ? 'Saving, please wait...' : 'Save to DB'">Save to DB</button>
                            <button type="submit" class="dm-btn2" form="dmCancel" :disabled="busy">Cancel</button>
                            <span class="dm-muted">Everything is saved in one go. If any row fails, nothing is saved.</span>
                        </div>
                    </form>

                    <form id="dmCancel" method="POST" action="{{ route('developer.trip-sales.cancel') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
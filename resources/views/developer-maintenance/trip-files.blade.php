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
        .dm-code  { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .78rem; background: var(--hover);
                    border: 1px solid var(--card-border); border-radius: 4px; padding: .1rem .4rem; word-break: break-all; }

        .dm-drop  { border: 2px dashed var(--input-border); border-radius: 8px; padding: 1.2rem 1rem; text-align: center;
                    background: var(--hover); cursor: pointer; transition: all .15s; display: block; }
        .dm-drop:hover, .dm-drop.on { border-color: var(--accent); background: var(--bubble); }
        .dm-drop b { color: var(--text); display: block; font-size: .92rem; }
        .dm-drop svg { width: 2rem; height: 2rem; color: var(--accent); margin: 0 auto .35rem; display: block; }
        .dm-file  { margin-top: .6rem; font-size: .85rem; color: var(--text); font-weight: 600; word-break: break-all; }
        .dm-two   { display: grid; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); gap: 1rem; }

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
        .dm-badge { display: inline-block; padding: .05rem .5rem; border-radius: 999px; font-size: .72rem; font-weight: 700; border: 1px solid; }
        .dm-badge.ok { color: #16a34a; border-color: rgba(34,197,94,.5); background: rgba(34,197,94,.12); }
        .dm-badge.warn { color: #d97706; border-color: rgba(217,119,6,.5); background: rgba(217,119,6,.12); }
        .dm-badge.bad { color: #dc2626; border-color: rgba(220,38,38,.5); background: rgba(220,38,38,.12); }
        .dm-actions { display: flex; gap: .7rem; flex-wrap: wrap; align-items: center; margin-top: 1rem; }
    </style>

    <div class="dm-wrap">

        <div>
            <div class="t-title" style="font-size:1.2rem">Import Trip Sales Files</div>
            <div class="dm-muted">Developer's Maintenance · adds the trip sales PDFs and images to the <b>OICTripSalesFiles</b> table and to the server.</div>
        </div>

        @if ($result)
            <div class="dm-alert ok">
                <b>Done.</b> {{ $result['file'] }}: {{ number_format($result['saved']) }} file(s) were saved.
                <ul>
                    @if ($result['counts']['exists'])<li>{{ number_format($result['counts']['exists']) }} skipped because the same file is already in the table</li>@endif
                    @if ($result['counts']['missing'])<li>{{ number_format($result['counts']['missing']) }} skipped because the file was not provided</li>@endif
                    @if ($result['counts']['no_trip'])<li>{{ number_format($result['counts']['no_trip']) }} skipped because the trip does not exist in OICTripSales</li>@endif
                    @if ($result['counts']['type'])<li>{{ number_format($result['counts']['type']) }} skipped because they are not a PDF or image</li>@endif
                    @if ($result['invalid'])<li>{{ number_format($result['invalid']) }} row(s) in the Excel had errors and were not imported</li>@endif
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
                <div class="dm-head">1. Choose the Excel list and the files</div>
                <div class="dm-body">
                    <form method="POST" action="{{ route('developer.trip-files.upload') }}" enctype="multipart/form-data"
                          x-data="{ xlsx: '', zip: '', busy: false }" @submit="busy = true">
                        @csrf

                        <div class="dm-two">
                            <label class="dm-drop">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                </svg>
                                <b>Excel list (required)</b>
                                <span class="dm-muted">.xlsx · Id, FileName, MimeType, FileSize, CreatedOn, TripSalesID</span>
                                <input type="file" name="file" accept=".xlsx" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden"
                                       @change="xlsx = $event.target.files[0]?.name || ''">
                                <div class="dm-file" x-show="xlsx" x-cloak x-text="xlsx"></div>
                            </label>

                            <label class="dm-drop">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                                </svg>
                                <b>Zip of the files (optional)</b>
                                <span class="dm-muted">.zip · optional, for one small batch</span>
                                <input type="file" name="zip" accept=".zip" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden"
                                       @change="zip = $event.target.files[0]?.name || ''">
                                <div class="dm-file" x-show="zip" x-cloak x-text="zip"></div>
                            </label>
                        </div>

                        <div class="dm-actions">
                            <button type="submit" class="dm-btn" :disabled="! xlsx || busy" x-text="busy ? 'Reading, please wait...' : 'Upload and preview'">Upload and preview</button>
                            <span class="dm-muted">Nothing is saved yet. You review everything first.</span>
                        </div>
                    </form>

                    <div class="dm-muted" style="margin-top:1.1rem;display:grid;gap:.5rem">
                        <div><b>Many zip files?</b> Copy all of them (FTP or Plesk File Manager) into this folder on the server. Every <span class="dm-code">.zip</span> there is extracted automatically when you press Upload and preview. Loose files and folders in it work too:<br>
                            <span class="dm-code">{{ $dropDir }}</span></div>
                        <div><b>How a row finds its file</b> (checked in this order): <span class="dm-code">{TripSalesID}/{FileName}</span>,
                            <span class="dm-code">{Id}_{FileName}</span>, then <span class="dm-code">{FileName}</span> anywhere in the folder.
                            So a flat folder named exactly as in the Excel works, and so does a sub-folder per trip.</div>
                        <div><b>Saved to:</b> <span class="dm-code">{{ $targetDir }}/{TripSalesID}/{new name}</span> · only PDF and image files are accepted.</div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 2. Preview and save --}}
        @if ($payload)
            @php
                $rows    = $payload['rows'];
                $count   = count($rows);
                $c       = $plan['counts'];
                $invalid = $payload['invalid'];
                $missing = [];
                foreach ($rows as $i => $r) { if (($plan['status'][$i] ?? '') === 'missing') { $missing[] = $r; } }
                $label = ['ok' => ['Ready', 'ok'], 'exists' => ['Already added', 'warn'], 'missing' => ['File not found', 'bad'],
                          'no_trip' => ['Trip not found', 'bad'], 'type' => ['Not PDF/image', 'bad']];
            @endphp

            <div class="dm-card">
                <div class="dm-head">
                    <span>2. Review: {{ $payload['name'] }}</span>
                    <span class="dm-muted">{{ number_format($plan['found']) }} file(s) found on the server</span>
                </div>
                <div class="dm-body" style="display:grid;gap:1rem">

                    <div class="dm-stats">
                        <div class="dm-stat"><span>Rows in Excel</span><b>{{ number_format($payload['total']) }}</b></div>
                        <div class="dm-stat ok"><span>Ready to save</span><b>{{ number_format($c['ok']) }}</b></div>
                        <div class="dm-stat {{ $c['exists'] ? 'warn' : '' }}"><span>Already added</span><b>{{ number_format($c['exists']) }}</b></div>
                        <div class="dm-stat {{ $c['missing'] ? 'bad' : '' }}"><span>File not found</span><b>{{ number_format($c['missing']) }}</b></div>
                        <div class="dm-stat {{ $c['no_trip'] ? 'bad' : '' }}"><span>Trip not found</span><b>{{ number_format($c['no_trip']) }}</b></div>
                        <div class="dm-stat {{ $c['type'] ? 'bad' : '' }}"><span>Not PDF/image</span><b>{{ number_format($c['type']) }}</b></div>
                        <div class="dm-stat {{ $invalid ? 'bad' : '' }}"><span>Excel errors</span><b>{{ number_format(count($invalid)) }}</b></div>
                    </div>

                    @if ($payload['zip'])
                        <div class="dm-muted">Zip files read: {{ number_format($payload['zip']['zips'] ?? 0) }} · {{ number_format($payload['zip']['files']) }} file(s) extracted{{ $payload['zip']['skipped'] ? ', ' . $payload['zip']['skipped'] . ' skipped (unsafe or unreadable names)' : '' }}.</div>
                        @if (! empty($payload['zip']['failed']))
                            <div class="dm-alert bad"><b>{{ count($payload['zip']['failed']) }} zip file(s) could not be read:</b>
                                <ul>@foreach ($payload['zip']['failed'] as $f)<li>{{ $f }}</li>@endforeach</ul></div>
                        @endif
                    @endif

                    @if ($invalid)
                        <div class="dm-alert bad">
                            <b>{{ count($invalid) }} Excel row(s) have errors and will NOT be imported.</b>
                            <ul>
                                @foreach (array_slice($invalid, 0, 30) as $bad)
                                    <li>Excel row {{ $bad['line'] }}: {{ implode(' ', $bad['errors']) }}</li>
                                @endforeach
                                @if (count($invalid) > 30)<li>...and {{ count($invalid) - 30 }} more.</li>@endif
                            </ul>
                        </div>
                    @endif

                    @if ($missing)
                        <div class="dm-alert warn">
                            <b>{{ number_format(count($missing)) }} file(s) were not found.</b> Copy them to the folder below, then reload this page. They will be picked up without uploading the Excel again.
                            <div style="margin:.3rem 0"><span class="dm-code">{{ $dropDir }}</span></div>
                            <ul>
                                @foreach (array_slice($missing, 0, 20) as $m)
                                    <li>Trip {{ $m['TripSalesID'] }}: {{ $m['FileName'] }}</li>
                                @endforeach
                                @if (count($missing) > 20)<li>...and {{ count($missing) - 20 }} more.</li>@endif
                            </ul>
                        </div>
                    @endif

                    {{-- Sample --}}
                    <div>
                        <div class="t-title" style="font-size:.9rem;margin-bottom:.4rem">First {{ count($sample) }} rows</div>
                        <div class="dm-scroll">
                            <table class="dm-table">
                                <thead>
                                    <tr><th>File Id</th><th>Trip</th><th>File name</th><th>Type</th><th style="text-align:right">Size (Excel)</th><th>Uploaded on</th><th>Result</th></tr>
                                </thead>
                                <tbody>
                                @foreach ($sample as $i => $r)
                                    @php [$text, $cls] = $label[$plan['status'][$i] ?? 'missing']; @endphp
                                    <tr>
                                        <td>{{ $r['OldID'] }}</td><td>{{ $r['TripSalesID'] }}</td><td>{{ $r['FileName'] }}</td>
                                        <td>{{ $r['MimeType'] }}</td><td class="n">{{ $r['FileSize'] !== null ? number_format($r['FileSize']) : '' }}</td>
                                        <td>{{ $r['UploadedOn'] ? str_replace('T', ' ', $r['UploadedOn']) : '' }}</td>
                                        <td><span class="dm-badge {{ $cls }}">{{ $text }}</span></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Actions --}}
                    <form method="POST" action="{{ route('developer.trip-files.save') }}" x-data="{ busy: false }"
                          @submit="if (! confirm('Save {{ $c['ok'] }} file(s)?')) { $event.preventDefault(); return; } busy = true">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">

                        @if (! $c['ok'])
                            <div class="dm-alert warn">There is nothing ready to save yet. Provide the missing files first.</div>
                        @endif

                        <div class="dm-actions">
                            <button type="submit" class="dm-btn" :disabled="busy || {{ $c['ok'] ? 'false' : 'true' }}"
                                    x-text="busy ? 'Saving, please wait...' : 'Save {{ number_format($c['ok']) }} file(s) to DB'">Save to DB</button>
                            <button type="submit" class="dm-btn2" form="dmCancel" :disabled="busy">Cancel</button>
                            <span class="dm-muted">Files are copied under new names and the rows are added together. If the database refuses the rows, the copied files are removed again.</span>
                        </div>
                    </form>

                    <form id="dmCancel" method="POST" action="{{ route('developer.trip-files.cancel') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
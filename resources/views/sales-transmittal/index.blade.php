{{-- resources/views/sales-transmittal/index.blade.php  (data from SalesTransmittalController, saved in the SaleTransmittal table) --}}
@php
    $glass  = 'glass rounded-2xl';
    $label  = 'block t-muted text-[13px] font-medium';
    $input  = 't-input mt-1 block h-9 w-full rounded-lg px-3 text-sm';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight tracking-tight t-text">
            {{ __('Sales Transmittal') }}
        </h2>
    </x-slot>

    {{-- Page styles: plain CSS using the theme variables, so no Tailwind rebuild is needed --}}
    <style>
        .st-tabs      { display: flex; border-bottom: 1px solid var(--card-border); }
        .st-tab       { flex: 1; padding: .9rem 1rem; text-align: center; font-size: .875rem; font-weight: 700; color: var(--muted);
                        border-bottom: 3px solid transparent; margin-bottom: -1px; transition: background .15s, color .15s; }
        .st-tab:hover { background: var(--hover); }
        .st-tab[aria-selected="true"] { color: var(--text); border-bottom-color: var(--accent); }
        .st-tab:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }

        .st-panel[hidden] { display: none; }
        .st-title     { text-align: center; font-size: 1rem; font-weight: 700; padding: 1rem 1rem .25rem; }
        .st-ok        { margin: .5rem 1.25rem 0; text-align: center; font-size: .8125rem; font-weight: 600; color: #10b981; }
        .st-ok[hidden], .st-err[hidden] { display: none; }
        .st-err       { margin-top: .75rem; text-align: center; font-size: .8125rem; font-weight: 600; color: #ef4444; }
        .st-err.st-date-err { margin-top: .5rem; text-align: left; }

        /* ---------- list tab ---------- */
        .st-split     { display: grid; grid-template-columns: minmax(0, 1fr); margin-top: .75rem; border-top: 1px solid var(--card-border); }
        .st-list      { max-height: 20rem; overflow-y: auto; border-bottom: 1px solid var(--card-border); }
        .st-detail    { padding: 1.25rem; max-height: 40rem; overflow-y: auto; }
        .st-count     { padding: .5rem 1rem; font-size: .75rem; color: var(--muted); border-bottom: 1px solid var(--row-border); }

        .st-item      { display: flex; align-items: center; gap: .75rem; width: 100%; padding: .8rem 1rem; text-align: left; color: var(--text);
                        border-bottom: 1px solid var(--row-border); transition: background .15s; }
        .st-item:hover { background: var(--row-hover); }
        .st-item[aria-selected="true"] { background: var(--side-active-bg); color: var(--side-active-text); }
        .st-item:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
        .st-ico       { flex: none; display: grid; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: 9999px;
                        border: 2px solid var(--accent); color: var(--accent); }
        .st-item[aria-selected="true"] .st-ico { border-color: currentColor; color: inherit; }
        .st-info      { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .15rem; font-size: .8125rem; }
        .st-k         { opacity: .7; font-size: .75rem; margin-right: .25rem; }
        .st-info b    { font-weight: 700; }
        .st-from      { font-size: .875rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .st-chev      { flex: none; opacity: .6; }

        .st-chip      { display: inline-block; border: 1px solid currentColor; border-radius: 9999px; padding: .05rem .55rem; font-size: .6875rem; font-weight: 700; }
        .st-chip.is-wait { color: #d97706; }
        .st-chip.is-done { color: #10b981; }
        .st-item[aria-selected="true"] .st-chip { color: inherit; }

        .st-head      { background: var(--th-bg); border: 1px solid var(--card-border); border-radius: .875rem; padding: 1rem 1.25rem; display: flex; flex-direction: column; gap: .2rem; font-size: .8125rem; }
        .st-head .st-k { opacity: 1; color: var(--muted); font-size: .8125rem; }
        .st-head-from { font-size: 1.05rem; font-weight: 800; margin-bottom: .2rem; }

        .st-card      { margin: 1rem auto 0; max-width: 44rem; border: 1px solid var(--card-border); border-radius: .875rem; overflow: hidden; }
        .st-table     { width: 100%; border-collapse: collapse; font-size: .8125rem; }
        .st-table th  { background: var(--th-bg); color: var(--muted); font-weight: 700; padding: .6rem 1rem; border-bottom: 1px solid var(--card-border); }
        .st-table td  { padding: .6rem 1rem; border-bottom: 1px solid var(--row-border); }
        .st-table tr:last-child td { border-bottom: 0; }
        .st-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .st-table .ctr { text-align: left; }
        .st-table tfoot td { font-weight: 800; background: var(--th-bg); }
        .st-x         { line-height: 0; padding: .3rem; border-radius: .5rem; color: var(--muted); transition: background .15s, color .15s; }
        .st-x:hover   { background: var(--hover); color: #ef4444; }

        .st-two       { margin: 1rem auto 0; max-width: 44rem; display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        .st-h         { font-size: .75rem; font-weight: 700; margin-bottom: .35rem; }
        .st-ta        { width: 100%; min-height: 6rem; padding: .6rem .75rem; font-size: .8125rem; border-radius: .7rem; resize: none; }
        .st-files     { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .4rem; }
        .st-file      { display: flex; align-items: center; gap: .5rem; padding: .45rem .75rem; border: 1px solid var(--card-border); border-radius: .6rem; font-size: .75rem; min-width: 0; }
        .st-file span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; color: var(--accent); }
        .st-none      { font-size: .8125rem; color: var(--muted); }
        .st-empty     { display: grid; place-items: center; min-height: 12rem; color: var(--muted); font-size: .875rem; }

        /* ---------- create tab ---------- */
        .st-form      { margin: 1rem auto 1.5rem; max-width: 46rem; padding: 1.25rem; border: 1px solid var(--card-border); border-radius: .875rem; }
        .st-last      { display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem; padding-bottom: .5rem; border-bottom: 1px solid var(--card-border); max-width: 28rem; font-size: .8125rem; }
        .st-last .st-k { opacity: 1; color: var(--muted); }
        .st-last b    { font-weight: 700; }
        .st-row       { display: grid; gap: .75rem; grid-template-columns: minmax(0, 1fr); margin-top: 1rem; }
        .st-dates     { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); max-width: 24rem; }
        .st-add       { display: grid; gap: .75rem; grid-template-columns: minmax(0, 1fr); align-items: end; }
        .st-amt       { text-align: right; font-variant-numeric: tabular-nums; }
        .st-btn       { height: 2.25rem; padding: 0 1.25rem; font-size: .8125rem; font-weight: 700; color: #fff; background: #0284c7; border-radius: .6rem; transition: background .15s; }
        .st-btn:hover { background: #0ea5e9; }
        .st-btn:focus-visible { outline: 2px solid #7dd3fc; outline-offset: 2px; }
        .st-btn.is-big { height: 2.5rem; min-width: 11rem; padding: 0 1.5rem; font-size: .875rem; border-radius: .7rem; }
        .st-btn:disabled { opacity: .5; cursor: not-allowed; }        .st-save      { display: flex; justify-content: center; margin-top: 1.25rem; }
        .st-lines     { margin-top: 1rem; }
        .st-lines[hidden] { display: none; }
        .st-lines .st-card { margin: 0; max-width: none; }

        .st-two[hidden] { display: none; }
        .st-open      { display: flex; align-items: center; gap: .5rem; flex: 1; min-width: 0; text-align: left; }
        .st-open:hover span { text-decoration: underline; }
        .st-open:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; border-radius: .3rem; }

        /* ---------- file preview modal ---------- */
        .st-modal[hidden] { display: none; }
        .st-modal     { position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(0,0,0,.65); }
        .st-dialog    { display: flex; flex-direction: column; width: min(64rem, 100%); height: min(46rem, 100%); background: #1f2937; color: #f9fafb;
                        border-radius: .875rem; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.5); }
        .st-dlg-head  { display: flex; align-items: center; gap: .75rem; padding: .7rem 1rem; border-bottom: 1px solid rgba(255,255,255,.12); font-size: .8125rem; font-weight: 700; }
        .st-dlg-head span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .st-dlg-close { line-height: 0; padding: .4rem; border-radius: .5rem; color: #d1d5db; transition: background .15s, color .15s; }
        .st-dlg-close:hover { background: rgba(255,255,255,.12); color: #fff; }
        .st-dlg-close:focus-visible { outline: 2px solid #7dd3fc; outline-offset: 2px; }
        .st-dlg-body  { flex: 1; min-height: 0; display: grid; place-items: center; overflow: auto; background: #111827; font-size: .875rem; }
        .st-dlg-body img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .st-dlg-body iframe { width: 100%; height: 100%; border: 0; background: #fff; }

        /* ---------- confirm dialog ---------- */
        .st-ask       { width: min(26rem, 100%); background: #1f2937; color: #f9fafb; border-radius: .875rem; padding: 1.25rem; box-shadow: 0 20px 50px rgba(0,0,0,.5); }
        .st-ask h4    { margin: 0 0 .5rem; font-size: .95rem; font-weight: 700; }
        .st-ask p     { margin: 0; font-size: .8125rem; line-height: 1.5; color: #d1d5db; }
        .st-ask-btns  { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1.1rem; }
        .st-btn.is-ghost { background: transparent; color: #e5e7eb; border: 1px solid rgba(255,255,255,.25); }
        .st-btn.is-ghost:hover { background: rgba(255,255,255,.1); }

        /* ---------- OIC 2: change status to Received ---------- */
        .st-btn.is-line { background: transparent; color: var(--text); border: 1px solid var(--card-border); }
        .st-btn.is-line:hover { background: var(--hover); }

        .st-oic       { margin: 1rem auto 0; max-width: 44rem; border: 1px dashed var(--card-border); border-radius: .875rem; padding: .85rem 1.1rem;
                        display: flex; flex-direction: column; align-items: flex-start; gap: .55rem; }
        .st-oic-note  { font-size: .6875rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); }

        .st-got-meta  { margin: 1.25rem auto 0; max-width: 44rem; display: flex; flex-direction: column; gap: .1rem; font-size: .75rem; color: var(--muted); }
        .st-got       { margin: .6rem auto 0; max-width: 44rem; border: 1px solid var(--card-border); border-radius: .875rem; padding: 1rem 1.25rem; display: grid; gap: .9rem; }
        .st-got-row   { display: grid; grid-template-columns: minmax(0, 8.5rem) minmax(0, 1fr); gap: .75rem; align-items: start; font-size: .8125rem; }
        .st-got-k     { color: var(--muted); }
        .st-got-amt   { font-size: 1rem; font-weight: 800; font-variant-numeric: tabular-nums; }

        .st-rcv       { width: min(34rem, 100%); max-height: 100%; overflow-y: auto; padding: 1.25rem 1.4rem; }
        .st-rcv-head  { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; }
        .st-rcv-title { margin: 0; font-size: 1rem; font-weight: 800; }
        .st-rcv-sub   { margin: .15rem 0 0; font-size: .75rem; color: var(--muted); }
        .st-rcv-field { margin-top: 1rem; }
        .st-rcv-hint  { margin: .3rem 0 0; font-size: .75rem; color: var(--muted); }
        .st-rcv-actions { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1.25rem; }
        .st-extra     { max-width: none; margin-top: 1rem; }
        .st-drop      { display: flex; align-items: center; justify-content: center; gap: .5rem; min-height: 2.6rem; padding: .5rem .75rem;
                        border: 1px dashed var(--card-border); border-radius: .6rem; font-size: .8125rem; cursor: pointer; transition: background .15s, border-color .15s; }
        .st-drop:hover, .st-drop.is-over { background: var(--hover); border-color: var(--accent); }
        .st-drop b    { font-weight: 500; color: var(--accent); }

        @media (min-width: 640px) {
            .st-add     { grid-template-columns: minmax(0, 1fr) 11rem auto; }
            .st-add .st-btn { min-width: 7rem; }
            .st-two     { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (min-width: 1024px) {
            .st-split   { grid-template-columns: 26rem minmax(0, 1fr); }
            .st-list    { max-height: 40rem; border-bottom: 0; border-right: 1px solid var(--card-border); }
        }
    </style>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="{{ $glass }}">

                {{-- tabs --}}
                <div class="st-tabs" role="tablist" aria-label="Sales Transmittal">
                    <button type="button" id="tabList"   class="st-tab" role="tab" aria-selected="true"  aria-controls="panelList">Transmittal List</button>
                    <button type="button" id="tabCreate" class="st-tab" role="tab" aria-selected="false" aria-controls="panelCreate">Create For Transmittal Entry</button>
                </div>

                {{-- ===== Transmittal List ===== --}}
                <section id="panelList" class="st-panel" role="tabpanel" aria-labelledby="tabList">
                    <h3 class="st-title">Transmittal List</h3>
                    <p id="stOk" class="st-ok" role="status" hidden></p>

                    <div class="st-split">
                        <div>
                            <p id="stCount" class="st-count"></p>
                            <div id="stList" class="st-list" role="listbox" aria-label="Transmittals"></div>
                        </div>
                        <div id="stDetail" class="st-detail" aria-live="polite"></div>
                    </div>
                </section>

                {{-- ===== Create For Transmittal Entry ===== --}}
                <section id="panelCreate" class="st-panel" role="tabpanel" aria-labelledby="tabCreate" hidden>
                    <h3 class="st-title">New For Transmittal Entry</h3>

                    <div class="st-form">
                        <p class="st-last">
                            <span class="st-k">Last Date Inclusion :</span>
                            <b id="stLast">{{ $lastDateInclusion }}</b>
                        </p>

                        <div class="st-row">
                            <span class="{{ $label }}" style="margin:0">Date Inclusive</span>
                            <div class="st-dates" style="margin-top:-.5rem">
                                <label class="sr-only" for="stFrom">Date from</label>
                                <input type="date" id="stFrom" class="{{ $input }}" style="margin-top:0">
                                <label class="sr-only" for="stTo">Date to</label>
                                <input type="date" id="stTo" class="{{ $input }}" style="margin-top:0">
                            </div>
                        </div>

                        {{-- date message: shown right under Date Inclusive, hides itself after 10 seconds --}}
                        <p id="stDateErr" class="st-err st-date-err" role="alert" hidden></p>

                        <div class="st-add" style="margin-top:1rem">
                            <label class="{{ $label }}">
                                Category
                                <select id="stCat" class="{{ $input }}">
                                    <option value="">- Select Category -</option>
                                    @foreach ($categories as $c)
                                        <option value="{{ $c }}">{{ $c }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="{{ $label }}">
                                Amount
                                <input type="text" inputmode="decimal" autocomplete="off" id="stAmt" class="{{ $input }} st-amt" placeholder="0.00">
                            </label>
                            <button type="button" id="stAddBtn" class="st-btn" style="height:2.25rem">Add</button>
                        </div>

                        <div id="stLines" class="st-lines" hidden>
                            <div class="st-card">
                                <table class="st-table">
                                    <thead>
                                        <tr>
                                            <th class="ctr">Amount Category</th>
                                            <th class="num">Amount</th>
                                            <th style="width:3rem"><span class="sr-only">Remove</span></th>
                                        </tr>
                                    </thead>
                                    <tbody id="stLinesBody"></tbody>
                                    <tfoot>
                                        <tr><td>Total</td><td id="stLinesTotal" class="num">0.00</td><td></td></tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        {{-- shown once at least one category has been added --}}
                        <div id="stExtra" class="st-two st-extra" hidden>
                            <div>
                                <label class="st-h" for="stRemarks" style="display:block">Remarks</label>
                                <textarea id="stRemarks" class="t-input st-ta" maxlength="500"></textarea>
                            </div>
                            <div>
                                <p class="st-h">File Attachment/s</p>
                                <label id="stDrop" class="st-drop" for="stFile">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="color:var(--muted)"><path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9z"/><path d="M12 12v6m0-6-2.5 2.5M12 12l2.5 2.5"/></svg>
                                    <span>Drop a file here or <b>browse to upload</b></span>
                                </label>
                                <input type="file" id="stFile" multiple hidden accept="image/png,image/jpeg,image/gif,image/webp,application/pdf,.pdf">
                                <ul id="stPicked" class="st-files" style="margin-top:.5rem"></ul>
                            </div>
                        </div>

                        <p id="stErr" class="st-err" role="alert" hidden></p>

                        <div class="st-save">
                            <button type="button" id="stSave" class="st-btn is-big">Save For Transmittal</button>
                        </div>
                    </div>
                </section>

            </div>
        </div>
    </div>

    {{-- OIC 2: change status to Received --}}
    <div id="stRcv" class="st-modal" style="z-index:50;-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px)" hidden>
        <div class="{{ $glass }} t-text st-rcv" role="dialog" aria-modal="true" aria-labelledby="stRcvTitle">
            <div class="st-rcv-head">
                <div>
                    <h3 id="stRcvTitle" class="st-rcv-title">Change Status to Received</h3>
                    <p id="stRcvSub" class="st-rcv-sub"></p>
                </div>
                <button type="button" id="stRcvX" class="st-x" aria-label="Close">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <div class="st-rcv-field">
                <label class="{{ $label }}" for="stRcvCash">Total Cash Received</label>
                <input type="text" inputmode="decimal" autocomplete="off" id="stRcvCash" class="{{ $input }} st-amt" placeholder="0.00">
                <p id="stRcvHint" class="st-rcv-hint"></p>
            </div>

            <div class="st-rcv-field">
                <label class="{{ $label }}" for="stRcvRemarks">Remarks</label>
                <textarea id="stRcvRemarks" class="t-input st-ta" maxlength="500" style="margin-top:.25rem"></textarea>
            </div>

            <div class="st-rcv-field">
                <p class="{{ $label }}">File Attachment/s</p>
                <label id="stRcvDrop" class="st-drop" for="stRcvFile" style="margin-top:.25rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="color:var(--muted)"><path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9z"/><path d="M12 12v6m0-6-2.5 2.5M12 12l2.5 2.5"/></svg>
                    <span>Drop a file here or <b>browse to upload</b></span>
                </label>
                <input type="file" id="stRcvFile" multiple hidden accept="image/png,image/jpeg,image/gif,image/webp,application/pdf,.pdf">
                <ul id="stRcvPicked" class="st-files" style="margin-top:.5rem"></ul>
            </div>

            <p id="stRcvErr" class="st-err" role="alert" hidden></p>

            <div class="st-rcv-actions">
                <button type="button" id="stRcvCancel" class="st-btn is-line">Cancel</button>
                <button type="button" id="stRcvGo" class="st-btn">Proceed</button>
            </div>
        </div>
    </div>

    {{-- confirm dialog (used for the Date from check) --}}
    <div id="stAsk" class="st-modal" style="z-index:70" hidden>
        <div class="st-ask" role="alertdialog" aria-modal="true" aria-labelledby="stAskTitle" aria-describedby="stAskMsg">
            <h4 id="stAskTitle"></h4>
            <p id="stAskMsg"></p>
            <div class="st-ask-btns">
                <button type="button" id="stAskNo" class="st-btn is-ghost">Cancel</button>
                <button type="button" id="stAskYes" class="st-btn">Yes, continue</button>
            </div>
        </div>
    </div>

    {{-- file preview (image or PDF) --}}
    <div id="stModal" class="st-modal" hidden>
        <div class="st-dialog" role="dialog" aria-modal="true" aria-labelledby="stDlgName">
            <div class="st-dlg-head">
                <span id="stDlgName"></span>
                <button type="button" id="stDlgClose" class="st-dlg-close" aria-label="Close preview">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div id="stDlgBody" class="st-dlg-body"></div>
        </div>
    </div>

    <script>
    (function () {
        const $ = id => document.getElementById(id);

        /* ---------- data (comes from the controller) ---------- */
        const data    = @json($transmittals);
        const saveUrl = @json(route('sales-transmittal.store'));
        const csrf    = @json(csrf_token());
        const receiveUrl = @json(route('sales-transmittal.receive', ['id' => '__ID__']));
        const canReceive = @json($canReceive);   // OIC 2
        let sel = data.length ? data[0].id : null;
        let lines = [];

        /* ---------- helpers ---------- */
        const fmt = n => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const num = s => parseFloat(String(s ?? '').replace(/,/g, ''));
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const dayText = d => d.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
        const isoToDate = iso => { const [y, m, d] = iso.split('-').map(Number); return new Date(y, m - 1, d); };
        const total = t => t.lines.reduce((s, l) => s + Number(l.amount), 0);
        const chipClass = s => s === 'Received' ? 'is-done' : 'is-wait';

        // closed folder = "For Receiving", open folder = "Received"
        const folder     = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>';
        const folderOpen = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 14 1.5-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.54 6a2 2 0 0 1-1.95 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H18a2 2 0 0 1 2 2v2"/></svg>';
        const chev   = '<svg class="st-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
        const fileIc = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none;color:var(--muted)"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg>';

        /* ---------- tabs ---------- */
        function showTab(name) {
            const list = name === 'list';
            $('tabList').setAttribute('aria-selected', list);
            $('tabCreate').setAttribute('aria-selected', !list);
            $('panelList').hidden = !list;
            $('panelCreate').hidden = list;
        }
        $('tabList').addEventListener('click', () => showTab('list'));
        $('tabCreate').addEventListener('click', () => showTab('create'));

        /* ---------- list + detail ---------- */
        function renderList() {
            const box = $('stList');
            box.innerHTML = '';
            data.forEach(t => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'st-item';
                b.setAttribute('role', 'option');
                b.setAttribute('aria-selected', t.id === sel);
                b.innerHTML =
                    '<span class="st-ico">' + (t.status === 'Received' ? folderOpen : folder) + '</span>' +
                    '<span class="st-info">' +
                        '<span class="st-from"><span class="st-k">From :</span><b>' + esc(t.from) + '</b></span>' +
                        '<span><span class="st-k">Date Inclusive :</span><b>' + esc(t.date_from) + ' to ' + esc(t.date_to) + '</b></span>' +
                        '<span><span class="st-k">Status :</span><span class="st-chip ' + chipClass(t.status) + '">' + esc(t.status) + '</span></span>' +
                    '</span>' + chev;
                b.addEventListener('click', () => { sel = t.id; renderList(); renderDetail(); });
                box.appendChild(b);
            });
            $('stCount').textContent = data.length + ' transmittal(s)';
        }

        function renderDetail() {
            const box = $('stDetail');
            const t = data.find(x => x.id === sel);
            if (!t) { box.innerHTML = '<div class="st-empty">Select a transmittal to see its details.</div>'; return; }

            const rows = t.lines.map(l =>
                '<tr><td class="ctr">' + esc(l.category) + '</td><td class="num">' + fmt(l.amount) + '</td></tr>').join('');
            const fileListHtml = (arr, grp) => arr && arr.length
                ? '<ul class="st-files">' + arr.map((f, i) => f.url
                    ? '<li class="st-file"><button type="button" class="st-open" data-g="' + grp + '" data-i="' + i + '" title="Preview ' + esc(f.name) + '">' + fileIc + '<span>' + esc(f.name) + '</span></button></li>'
                    : '<li class="st-file">' + fileIc + '<span title="' + esc(f.name) + '">' + esc(f.name) + '</span></li>').join('') + '</ul>'
                : '<p class="st-none">No attachments.</p>';
            const files = fileListHtml(t.files, 'main');

            // below the details: the OIC 2 button while it is waiting, the received details once it is Received
            const tail = t.status === 'Received'
                ? '<div class="st-got-meta">' +
                      '<span>Received By: ' + esc(t.received_by || '') + '</span>' +
                      '<span>Date Received: ' + esc(t.received_on || '') + '</span>' +
                  '</div>' +
                  '<div class="st-got">' +
                      '<div class="st-got-row"><span class="st-got-k">Amount Received :</span><span class="st-got-amt">' + (t.received_amount != null ? fmt(t.received_amount) : '-') + '</span></div>' +
                      '<div class="st-got-row"><span class="st-got-k">OIC-2 Remarks :</span><textarea class="t-input st-ta" readonly placeholder="N/A">' + esc(t.oic2_remarks) + '</textarea></div>' +
                      '<div class="st-got-row"><span class="st-got-k">File Attachment/s :</span><div>' + fileListHtml(t.received_files, 'rcv') + '</div></div>' +
                  '</div>'
                : (canReceive
                    ? '<div class="st-oic"><span class="st-oic-note">For OIC 2</span><button type="button" id="stRcvOpen" class="st-btn">Change Status to Received</button></div>'
                    : '');

            box.innerHTML =
                '<div class="st-head">' +
                    '<span class="st-head-from">From : ' + esc(t.from) + '</span>' +
                    '<span><span class="st-k">Prepared By :</span> ' + esc(t.prepared_by) + '</span>' +
                    '<span><span class="st-k">Date Inclusive :</span> (' + esc(t.date_from) + ' to ' + esc(t.date_to) + ')</span>' +
                    '<span><span class="st-k">Status :</span> <span class="st-chip ' + chipClass(t.status) + '">' + esc(t.status) + '</span></span>' +
                    '<span><span class="st-k">Transaction Date :</span> ' + esc(t.transaction_date) + '</span>' +
                '</div>' +
                '<div class="st-card"><table class="st-table">' +
                    '<thead><tr><th class="ctr">Amount Category</th><th class="num">Amount</th></tr></thead>' +
                    '<tbody>' + rows + '</tbody>' +
                    '<tfoot><tr><td>Total</td><td class="num">' + fmt(total(t)) + '</td></tr></tfoot>' +
                '</table></div>' +
                '<div class="st-two">' +
                    '<div><p class="st-h">Remarks</p><textarea class="t-input st-ta" readonly placeholder="N/A">' + esc(t.remarks) + '</textarea></div>' +
                    '<div><p class="st-h">File Attachment/s</p>' + files + '</div>' +
                '</div>' + tail;

            // saved files that have a url open in the preview modal
            box.querySelectorAll('.st-open').forEach(b => b.addEventListener('click', () => {
                const f = (b.dataset.g === 'rcv' ? t.received_files : t.files)[Number(b.dataset.i)];
                openPreview(f.name, kindOf(f.name, f.type), f.url, false);
            }));

            const rcvBtn = $('stRcvOpen');
            if (rcvBtn) rcvBtn.addEventListener('click', () => openReceive(t));
        }

        /* ---------- create form ---------- */
        const amt = $('stAmt'), errEl = $('stErr');
        const showErr = m => { errEl.textContent = m || ''; errEl.hidden = !m; };

        /* ---------- Date Inclusive rules ---------- */
        const fromEl = $('stFrom'), toEl = $('stTo');
        const iso      = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        const addDays  = (s, n) => { const d = isoToDate(s); d.setDate(d.getDate() + n); return iso(d); };
        const showDay  = s => dayText(isoToDate(s));
        const lastIso  = () => data.reduce((m, t) => (t.to_iso && t.to_iso > m ? t.to_iso : m), '');
        // the saved transmittal that already includes any day from a to b, if there is one
        const clash    = (a, b) => data.find(t => t.from_iso && t.to_iso && a <= t.to_iso && b >= t.from_iso);
        const clashMsg = c => 'Date Inclusive already covers dates in a saved transmittal (' + c.date_from + ' to ' + c.date_to + ').';

        // message under Date Inclusive; it hides itself after 10 seconds
        const DATE_ERR_MS = 10000;
        const dateErrEl = $('stDateErr');
        let dateErrTimer;
        function dateErr(m) {
            clearTimeout(dateErrTimer);
            dateErrEl.textContent = m || '';
            dateErrEl.hidden = !m;
            if (m) dateErrTimer = setTimeout(() => { dateErrEl.hidden = true; }, DATE_ERR_MS);
        }

        // Date from starts as the last date + 1 day
        function setDefaultFrom() {
            const l = lastIso();
            fromEl.value = l ? addDays(l, 1) : '';
            toEl.min = fromEl.value;
        }

        function askConfirm(title, message, yesText) {
            return new Promise(resolve => {
                const box = $('stAsk'), yes = $('stAskYes'), no = $('stAskNo');
                $('stAskTitle').textContent = title;
                $('stAskMsg').textContent = message;
                yes.textContent = yesText || 'Yes, continue';
                const done = v => {
                    box.hidden = true;
                    yes.removeEventListener('click', onYes);
                    no.removeEventListener('click', onNo);
                    box.removeEventListener('click', onBack);
                    document.removeEventListener('keydown', onKey);
                    resolve(v);
                };
                const onYes  = () => done(true);
                const onNo   = () => done(false);
                const onBack = e => { if (e.target === box) done(false); };
                const onKey  = e => { if (e.key === 'Escape') done(false); };
                yes.addEventListener('click', onYes);
                no.addEventListener('click', onNo);
                box.addEventListener('click', onBack);
                document.addEventListener('keydown', onKey);
                box.hidden = false;
                no.focus();
            });
        }

        fromEl.addEventListener('change', async () => {
            const v = fromEl.value, l = lastIso();
            showErr(''); dateErr('');
            if (!v) { setDefaultFrom(); return; }

            const c = clash(v, v);
            if (c) { dateErr(clashMsg(c)); setDefaultFrom(); return; }

            if (l && v !== addDays(l, 1)) {
                const yes = await askConfirm(
                    'Are you sure?',
                    'The last date used in a transmittal is ' + showDay(l) + '. You chose to start from ' + showDay(v) + ' instead of ' + showDay(addDays(l, 1)) + '.',
                    'Yes, start from ' + showDay(v)
                );
                if (!yes) { setDefaultFrom(); return; }
            }
            toEl.min = v;
        });

        toEl.addEventListener('change', () => {
            const f = fromEl.value, t = toEl.value;
            showErr(''); dateErr('');
            if (!f || !t) return;
            if (t < f) { dateErr('"Date to" cannot be earlier than "Date from".'); return; }
            const c = clash(f, t);
            if (c) { toEl.value = ''; dateErr(clashMsg(c)); }
        });

        // amount box: digits and one dot while typing, commas when you leave the box
        amt.addEventListener('input', () => { amt.value = amt.value.replace(/[^0-9.]/g, '').replace(/(\..*?)\./g, '$1'); });
        amt.addEventListener('focus', () => { amt.value = amt.value.replace(/,/g, ''); });
        amt.addEventListener('blur',  () => { if (!isNaN(num(amt.value))) amt.value = fmt(num(amt.value)); });
        amt.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('stAddBtn').click(); } });

        function renderLines() {
            const body = $('stLinesBody');
            body.innerHTML = '';
            lines.forEach((l, i) => {
                const tr = document.createElement('tr');
                tr.innerHTML = '<td class="ctr">' + esc(l.category) + '</td><td class="num">' + fmt(l.amount) + '</td><td></td>';
                const x = document.createElement('button');
                x.type = 'button';
                x.className = 'st-x';
                x.setAttribute('aria-label', 'Remove ' + l.category);
                x.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
                x.addEventListener('click', () => { lines.splice(i, 1); renderLines(); });
                tr.lastElementChild.appendChild(x);
                body.appendChild(tr);
            });
            $('stLines').hidden = lines.length === 0;
            $('stExtra').hidden = lines.length === 0;
            $('stLinesTotal').textContent = fmt(lines.reduce((s, l) => s + l.amount, 0));
        }

        /* ---------- attachment picker (used by the entry form and the OIC 2 pop-up) ---------- */
        function makePicker(inputId, dropId, listId, onMsg) {
            let files = [];
            const input = $(inputId), drop = $(dropId), ul = $(listId);

            function render() {
                ul.innerHTML = '';
                files.forEach((f, i) => {
                    const li = document.createElement('li');
                    li.className = 'st-file';
                    const open = document.createElement('button');
                    open.type = 'button';
                    open.className = 'st-open';
                    open.title = 'Preview ' + f.name;
                    open.innerHTML = fileIc + '<span>' + esc(f.name) + '</span>';
                    open.addEventListener('click', () => openPreview(f.name, kindOf(f.name, f.type), URL.createObjectURL(f), true));
                    li.appendChild(open);
                    const x = document.createElement('button');
                    x.type = 'button';
                    x.className = 'st-x';
                    x.setAttribute('aria-label', 'Remove ' + f.name);
                    x.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
                    x.addEventListener('click', () => { files.splice(i, 1); render(); });
                    li.appendChild(x);
                    ul.appendChild(li);
                });
            }
            function add(list) {
                let rejected = 0, tooBig = 0;
                Array.from(list).forEach(f => {
                    if (!kindOf(f.name, f.type)) { rejected++; return; }
                    if (f.size > 5 * 1024 * 1024) { tooBig++; return; }
                    if (!files.some(p => p.name === f.name && p.size === f.size)) files.push(f);
                });
                onMsg(rejected ? 'Only image (JPG, PNG, GIF, WEBP) and PDF files can be attached.' : tooBig ? 'Each file must be 5 MB or smaller.' : '');
                render();
            }

            input.addEventListener('change', () => { add(input.files); input.value = ''; });
            ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('is-over'); }));
            ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('is-over'); }));
            drop.addEventListener('drop', e => add(e.dataTransfer.files));

            return { list: () => files, clear: () => { files = []; render(); } };
        }
        const createPicker = makePicker('stFile', 'stDrop', 'stPicked', m => showErr(m));
        const rcvPicker    = makePicker('stRcvFile', 'stRcvDrop', 'stRcvPicked', m => rcvErr(m));

        /* ---------- preview modal: images and PDFs only ---------- */
        function kindOf(name, mime) {
            const m = String(mime || '').toLowerCase(), n = String(name || '').toLowerCase();
            if (m === 'pdf' || m === 'application/pdf' || n.endsWith('.pdf')) return 'pdf';
            if (m === 'img' || /^image\/(png|jpeg|gif|webp)$/.test(m) || /\.(png|jpe?g|gif|webp)$/.test(n)) return 'img';
            return null;
        }
        let modalUrl = null, lastFocus = null;
        function openPreview(name, kind, src, isBlob) {
            lastFocus = document.activeElement;
            const body = $('stDlgBody');
            body.innerHTML = '';
            $('stDlgName').textContent = name;
            let el;
            if (kind === 'img')      { el = document.createElement('img');    el.alt = name;   el.src = src; }
            else if (kind === 'pdf') { el = document.createElement('iframe'); el.title = name; el.src = src; }
            else                     { el = document.createElement('p'); el.textContent = 'Preview is available for images and PDF files only.'; }
            body.appendChild(el);
            modalUrl = isBlob ? src : null;
            $('stModal').hidden = false;
            $('stDlgClose').focus();
        }
        function closePreview() {
            $('stModal').hidden = true;
            $('stDlgBody').innerHTML = '';
            if (modalUrl) { URL.revokeObjectURL(modalUrl); modalUrl = null; }
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }
        $('stDlgClose').addEventListener('click', closePreview);
        $('stModal').addEventListener('click', e => { if (e.target === $('stModal')) closePreview(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('stModal').hidden) { e.preventDefault(); closePreview(); } });

        $('stAddBtn').addEventListener('click', () => {
            const cat = $('stCat').value, a = num(amt.value);
            showErr('');
            if (!cat)                   return showErr('Select a category.');
            if (isNaN(a) || a <= 0)     return showErr('Enter an amount greater than zero.');
            const have = lines.find(l => l.category === cat);
            if (have) have.amount = Math.round((have.amount + a) * 100) / 100;
            else lines.push({ category: cat, amount: Math.round(a * 100) / 100 });
            $('stCat').value = ''; amt.value = '';
            renderLines();
            $('stCat').focus();
        });

        $('stSave').addEventListener('click', async () => {
            const f = $('stFrom').value, t = $('stTo').value;
            showErr(''); dateErr('');
            if (!f || !t)               return dateErr('Enter the Date Inclusive (from and to).');
            if (t < f)                  return dateErr('"Date to" cannot be earlier than "Date from".');
            if (!lines.length)          return showErr('Add at least one category and amount.');
            const taken = clash(f, t);
            if (taken)                  return dateErr(clashMsg(taken));

            const btn = $('stSave');
            btn.disabled = true;
            if (window.Loader) window.Loader.show('Saving transmittal…');
            try {
                // multipart form so the attached files travel with the entry
                const fd = new FormData();
                fd.append('date_from', f);
                fd.append('date_to', t);
                fd.append('remarks', $('stRemarks').value.trim());
                lines.forEach((l, i) => {
                    fd.append('lines[' + i + '][category]', l.category);
                    fd.append('lines[' + i + '][amount]', l.amount);
                });
                createPicker.list().forEach(file => fd.append('files[]', file));

                const res = await fetch(saveUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd,
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const dErr = json.errors && (json.errors.date_from || json.errors.date_to);
                    if (dErr) return dateErr(dErr[0]);
                    const first = json.errors ? Object.values(json.errors)[0][0] : null;
                    return showErr(first || json.message || 'Could not save the transmittal. Please try again.');
                }

                const entry = json.transmittal;
                data.unshift(entry);
                sel = entry.id;

                // reset the form; the saved "to" date becomes the new Last Date Inclusion
                $('stLast').textContent = showDay(lastIso());
                toEl.value = ''; setDefaultFrom(); dateErr('');
                lines = []; renderLines();
                $('stRemarks').value = ''; createPicker.clear();

                renderList(); renderDetail();
                showTab('list');
                const ok = $('stOk');
                ok.textContent = 'Transmittal saved.';
                ok.hidden = false;
                $('stList').scrollTop = 0;
            } catch (e) {
                showErr('Could not reach the server. Please try again.');
            } finally {
                btn.disabled = false;
                if (window.Loader) window.Loader.hide();
            }
        });

        /* ---------- OIC 2: change status to Received ---------- */
        const rcv = { el: $('stRcv'), cash: $('stRcvCash'), remarks: $('stRcvRemarks'), err: $('stRcvErr') };
        let rcvFor = null, rcvFocus = null;       // the transmittal being received, and where focus returns to

        function rcvErr(m) { rcv.err.textContent = m || ''; rcv.err.hidden = !m; }

        function openReceive(t) {
            rcvFor = t;
            rcvFocus = document.activeElement;
            rcv.cash.value = ''; rcv.remarks.value = '';
            rcvPicker.clear(); rcvErr('');
            $('stRcvSub').textContent = t.from + ' · ' + t.date_from + ' to ' + t.date_to;
            $('stRcvHint').textContent = 'Total of this transmittal: ' + fmt(total(t));
            rcv.el.hidden = false;
            rcv.cash.focus();
        }
        function closeReceive() {
            rcv.el.hidden = true;
            rcvFor = null;
            if (rcvFocus && rcvFocus.focus) rcvFocus.focus();
        }

        // cash box: digits and one dot while typing, commas when you leave the box
        rcv.cash.addEventListener('input', () => { rcv.cash.value = rcv.cash.value.replace(/[^0-9.]/g, '').replace(/(\..*?)\./g, '$1'); });
        rcv.cash.addEventListener('focus', () => { rcv.cash.value = rcv.cash.value.replace(/,/g, ''); });
        rcv.cash.addEventListener('blur',  () => { if (rcv.cash.value !== '' && !isNaN(num(rcv.cash.value))) rcv.cash.value = fmt(num(rcv.cash.value)); });
        rcv.cash.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('stRcvGo').click(); } });

        $('stRcvX').addEventListener('click', closeReceive);
        $('stRcvCancel').addEventListener('click', closeReceive);
        rcv.el.addEventListener('click', e => { if (e.target === rcv.el) closeReceive(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !e.defaultPrevented && !rcv.el.hidden) closeReceive(); });

        $('stRcvGo').addEventListener('click', async () => {
            const t = rcvFor, cash = num(rcv.cash.value);
            rcvErr('');
            if (!t) return;
            if (rcv.cash.value.trim() === '' || isNaN(cash) || cash < 0) return rcvErr('Enter the total cash received.');

            const go = $('stRcvGo');
            go.disabled = true;
            if (window.Loader) window.Loader.show('Saving…');
            try {
                const fd = new FormData();
                fd.append('cash_received', cash);
                fd.append('remarks', rcv.remarks.value.trim());
                rcvPicker.list().forEach(file => fd.append('files[]', file));

                const res = await fetch(receiveUrl.replace('__ID__', t.id), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd,
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = json.errors ? Object.values(json.errors)[0][0] : null;
                    return rcvErr(first || json.message || 'Could not change the status. Please try again.');
                }

                const i = data.findIndex(x => x.id === t.id);
                if (i > -1) data[i] = json.transmittal;
                closeReceive();
                renderList(); renderDetail();
                const ok = $('stOk');
                ok.textContent = 'Status changed to Received.';
                ok.hidden = false;
            } catch (e) {
                rcvErr('Could not reach the server. Please try again.');
            } finally {
                go.disabled = false;
                if (window.Loader) window.Loader.hide();
            }
        });

        renderList();
        renderDetail();
        renderLines();
        setDefaultFrom();
    })();
    </script>
</x-app-layout>
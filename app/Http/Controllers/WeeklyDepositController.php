<?php

namespace App\Http\Controllers;

use App\Services\DataService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WeeklyDepositController extends Controller
{
    /* TripSalesStatus lookup: 7 = Deposited, 8 = Received */
    private const TRIP_RECEIVED       = 8;  // OICTripSales rows with this status are collected
    private const DEPOSIT_FOR_CLOSING = 7;  // saved on WeekSaleDeposit; shown as "For Closing" until CloseDate is set

    public function __construct(private DataService $data)
    {
    }

    /* ---------------- List ---------------- */
    public function index(Request $request)
    {
        $year  = max(2023, min((int) $request->query('year', now()->year), now()->year));
        $month = (int) $request->query('month', 0);
        $month = ($month >= 0 && $month <= 12) ? $month : 0;

        $query = DB::table('WeekSaleDeposit as w')
            ->leftJoin('users as u', 'u.id', '=', 'w.UserID')   // change 'u.name' below if your users table uses another column (e.g. username)
            ->whereYear('w.DepositedDate', $year);

        if ($month > 0) {
            $query->whereMonth('w.DepositedDate', $month);
        }

        $rows = $query
            ->select('w.ID', 'w.DepositedDate', 'w.SalesDateFrom', 'w.SalesDateTo', 'w.SalesAmount',
                     'w.WeeklyAmountSurrender', 'w.AgentName', 'w.OICRemarks', 'w.CloseDate', 'u.name as user_name')
            ->orderByDesc('w.DepositedDate')
            ->get();

        // Defaults for the "Add entry" popup: day after the last remitted range up to today.
        $last = DB::table('WeekSaleDeposit')->orderByDesc('SalesDateTo')->first();

        $to   = Carbon::today();
        $from = $last ? Carbon::parse($last->SalesDateTo)->addDay() : Carbon::today()->startOfWeek();
        if ($from->gt($to)) {
            $from = $to->copy();
        }

        return view('weekly-deposit.index', [
            'rows'     => $rows,
            'year'     => $year,
            'month'    => $month,
            'from'     => $from->toDateString(),
            'to'       => $to->toDateString(),
            'lastFrom' => $last ? Carbon::parse($last->SalesDateFrom)->format('M j, Y') : null,
            'lastTo'   => $last ? Carbon::parse($last->SalesDateTo)->format('M j, Y') : null,
        ]);
    }

    /* ---------------- "See Details" (AJAX) ---------------- */
    public function show(int $id)
    {
        $d = $this->deposit($id);

        $from = Carbon::parse($d->SalesDateFrom)->toDateString();
        $to   = Carbon::parse($d->SalesDateTo)->toDateString();

        // Trips are matched by date range again; transmittals are the ones already marked deposited.
        $data = $this->collect($from, $to, true);

        return response()->json([
            'status'       => $d->CloseDate ? 'Closed' : 'For Closing',
            'from'         => Carbon::parse($d->SalesDateFrom)->format('M j, Y'),
            'to'           => Carbon::parse($d->SalesDateTo)->format('M j, Y'),
            'trips'        => $data['trips'],          // one line per departure date/time (summary)
            'other'        => $data['other'],          // one line per category (summary)
            'trips_detail' => $data['trips_detail'],   // one line per trip, with terminal (breakdown popup)
            'other_detail' => $data['other_detail'],   // per terminal + date inclusion + category (breakdown popup)
            'total'        => (float) $d->SalesAmount,
            'files'        => $this->attachments($id),                  // uploaded by OIC2
            'acct_files'   => $this->attachments($id, 'accounting'),    // uploaded when closing
            'expected'     => (float) $d->WeeklyAmountSurrender,
            'oic_rem'      => $d->OICRemarks,
            'acct_rem'     => $d->AccountingRemarks,
            'closed_on'    => $d->CloseDate ? Carbon::parse($d->CloseDate)->format('M d, Y h:i A') : null,
            'closed_by'    => $this->data->getUserName($d->CloseBy ? (int) $d->CloseBy : null),
            'can_close'    => ! $d->CloseDate && $this->canClose(),
        ]);
    }

    /* ---------------- "Mark as Closed" (Accounting / Treasury) ---------------- */
    public function close(Request $request, int $id)
    {
        abort_unless($this->canClose(), 403);
        $this->deposit($id);

        // its own error bag, so these errors don't re-open the "Add entry" popup
        $v = $request->validateWithBag('close', [
            'acct_remarks' => 'nullable|string|max:500',
            'acct_files'   => 'nullable|array|max:10',
            'acct_files.*' => 'file|max:5120|mimes:jpg,jpeg,png,pdf',
        ]);

        $closed = $this->data->closeWeeklyDeposit(
            $id,
            $v['acct_remarks'] ?? null,
            (int) auth()->id(),
            $request->file('acct_files', [])
        );

        // back() keeps the Month / Year filter the user was on
        return $closed
            ? back()->with('status', 'Weekly deposit marked as closed.')
            : back()->with('error', 'This deposit was already closed.');
    }

    /* ---------------- View an attachment ---------------- */
    public function file(Request $request, int $id, string $name)
    {
        $this->deposit($id);

        // ?folder=accounting = files uploaded when closing
        $sub  = $request->query('folder') === 'accounting' ? 'accounting/' : '';
        $path = "weekly-deposits/{$id}/{$sub}" . basename($name);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    /* ---------------- "Load Sales" (AJAX) ---------------- */
    public function trips(Request $request)
    {
        $v = $request->validate([
            'date_from' => 'required|date_format:Y-m-d',
            'date_to'   => 'required|date_format:Y-m-d|after_or_equal:date_from',
        ]);

        return response()->json($this->collect($v['date_from'], $v['date_to']));
    }

    /* ---------------- "Mark as Deposited" ---------------- */
    public function store(Request $request)
    {
        $v = $request->validate([
            'date_from'     => 'required|date_format:Y-m-d',
            'date_to'       => 'required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:today',
            'weekly_amount' => 'required|numeric|min:0|max:9999999.99',
            'remarks'       => 'nullable|string|max:500',
            'files'         => 'nullable|array|max:10',
            'files.*'       => 'file|max:5120|mimes:jpg,jpeg,png,pdf',
        ]);

        $from = $v['date_from'];
        $to   = $v['date_to'];

        // Sales from every agent are pooled, so two deposits can't overlap in dates at all.
        $overlap = DB::table('WeekSaleDeposit')
            ->where('SalesDateFrom', '<=', $to)
            ->where('SalesDateTo', '>=', $from)
            ->first();

        if ($overlap) {
            return back()->withInput()->withErrors([
                'date_from' => 'This range overlaps an existing deposit ('
                    . Carbon::parse($overlap->SalesDateFrom)->format('M j, Y') . ' - '
                    . Carbon::parse($overlap->SalesDateTo)->format('M j, Y') . ').',
            ]);
        }

        // Totals are recomputed here; the browser's numbers are never trusted.
        $data = $this->collect($from, $to);

        if (! count($data['trips']) && ! count($data['other'])) {
            return back()->withInput()->withErrors([
                'date_from' => 'There are no received trip sales or other transmittals in this date range.',
            ]);
        }

        $agent = $this->agent();

        $id = DB::transaction(function () use ($v, $agent, $from, $to, $data) {
            $id = DB::table('WeekSaleDeposit')->insertGetId([
                'AgentID'               => $agent['id'],
                'AgentName'             => $agent['name'],
                'SalesDateFrom'         => $from,
                'SalesDateTo'           => $to,
                'SalesAmount'           => $data['total'],
                'WeeklyAmountSurrender' => $v['weekly_amount'],
                'TripSalesStatusID'     => self::DEPOSIT_FOR_CLOSING,
                'OICRemarks'            => $v['remarks'] ?? null,
                'UserID'                => auth()->id(),
                'DepositedBy'           => auth()->id(),
                'DepositedDate'         => now()->format('Y-m-d H:i:s'),
            ]);

            // The transmittals included in this deposit can't be deposited again.
            $this->transmittalQuery($from, $to)->update(['IsDeposited' => 1]);

            return $id;
        });

        // Attachments go to storage/app/private/weekly-deposits/{ID}/
        $this->data->storeWeeklyDepositFiles("weekly-deposits/{$id}", $request->file('files', []));

        return redirect()->route('weekly-deposit.index')->with('status', 'Weekly deposit saved.');
    }

    /* ================================================================== */

    /** Is the logged-in user allowed to close deposits (Accounting / Treasury)? */
    private function canClose(): bool
    {
        return $this->data->canCloseWeeklyDeposit((int) (auth()->user()->usertype_id ?? 0));
    }

    /** Attachments of one deposit as [name, url]. $folder = '' (OIC2) or 'accounting'. */
    private function attachments(int $id, string $folder = ''): array
    {
        $dir = "weekly-deposits/{$id}" . ($folder ? "/{$folder}" : '');

        return collect(Storage::disk('local')->files($dir))
            ->map(fn ($p) => [
                'name' => basename($p),
                'url'  => route('weekly-deposit.file', array_filter(['id' => $id, 'name' => basename($p), 'folder' => $folder])),
            ])
            ->values()
            ->all();
    }

    /**
     * The logged-in user's agent. It is only used to record who made the deposit
     * (AgentID / AgentName); it no longer limits which sales are collected.
     * ADJUST the two user columns to match your users table.
     */
    private function agent(): array
    {
        $u = auth()->user();

        return [
            'id'   => (int) ($u->agent_id ?? 0),
            'name' => (string) ($u->terminal_name ?? 'ALL AGENTS'),
        ];
    }

    /**
     * Received trips from ALL agents + received transmittals from ALL terminals,
     * inside the date range.
     *
     * Summary (shown in the popups):
     *   trips  = one line per departure date/time (all terminals and vessels added up): when, amount, variance
     *   other  = one line per category (all terminals and date inclusions added up)
     *
     * Detail (shown in the "See Detailed Breakdown" popup):
     *   trips_detail = one line per trip, with vessel, route, terminal, variance and remarks
     *   other_detail = one line per terminal + date inclusion + category
     */
    private function collect(string $from, string $to, bool $deposited = false): array
    {
        // Trips: TripDate OR ETD falls inside the range. ETD is stored as text "MM/dd/yyyy hh:mm AM".
        $all = DB::table('OICTripSales')
            ->select('ID', 'VesselName', 'TripLocation', 'TerminalName', 'ETD', 'TripDate', 'AmountSurrendered', 'CashVariance', 'Remarks')
            ->where('TripSalesStatusID', self::TRIP_RECEIVED)
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('TripDate', [$from, $to])
                  ->orWhereRaw('CAST(TRY_CONVERT(datetime, ETD, 101) AS date) BETWEEN ? AND ?', [$from, $to]);
            })
            ->orderBy('TripDate')
            ->orderBy('ID')
            ->get()
            ->map(function ($t) {
                [$at, $label] = $this->moment($t->ETD, $t->TripDate);

                return [
                    'id'       => $t->ID,
                    'ts'       => $at->timestamp,
                    'when'     => $label,
                    'vessel'   => $t->VesselName,
                    'location' => $t->TripLocation,
                    'terminal' => $t->TerminalName,
                    'amount'   => (float) $t->AmountSurrendered,
                    'variance' => (float) $t->CashVariance,
                    'remarks'  => (string) ($t->Remarks ?? ''),
                ];
            });

        // summary: one line per departure date/time
        $trips = $all
            ->groupBy('when')
            ->map(fn ($g) => [
                'when'     => $g->first()['when'],
                'ts'       => $g->first()['ts'],
                'amount'   => round($g->sum('amount'), 2),
                'variance' => round($g->sum('variance'), 2),
            ])
            ->sortBy('ts')
            ->values();

        // detail: one line per trip, newest first, then by terminal
        $tripsDetail = $all
            ->sortBy([['ts', 'desc'], ['terminal', 'asc']])
            ->values();

        // Other sales transmitted: received, from all terminals, not yet deposited, fully covered by the date range.
        $other = $this->transmittalQuery($from, $to, $deposited)
            ->select('TransmittalCategory', DB::raw('SUM(Amount) as amount'))
            ->groupBy('TransmittalCategory')
            ->orderBy('TransmittalCategory')
            ->get()
            ->map(fn ($o) => [
                'category' => $o->TransmittalCategory,
                'amount'   => (float) $o->amount,
            ])
            ->values();

        $otherDetail = $this->transmittalQuery($from, $to, $deposited)
            ->select('TerminalName', 'DateInclusiveFrom', 'DateInclusiveTo', 'TransmittalCategory', DB::raw('SUM(Amount) as amount'))
            ->groupBy('TerminalName', 'DateInclusiveFrom', 'DateInclusiveTo', 'TransmittalCategory')
            ->orderBy('TerminalName')
            ->orderBy('DateInclusiveFrom')
            ->orderBy('TransmittalCategory')
            ->get()
            ->map(fn ($o) => [
                'terminal' => $o->TerminalName ?: 'Unknown terminal',
                'range'    => Carbon::parse($o->DateInclusiveFrom)->format('M j, Y') . ' - ' . Carbon::parse($o->DateInclusiveTo)->format('M j, Y'),
                'category' => $o->TransmittalCategory,
                'amount'   => (float) $o->amount,
            ])
            ->values();

        $tripTotal  = round($all->sum('amount'), 2);
        $otherTotal = round($other->sum('amount'), 2);

        return [
            'trips'        => $trips,
            'other'        => $other,
            'trips_detail' => $tripsDetail,
            'other_detail' => $otherDetail,
            'trip_total'   => $tripTotal,
            'other_total'  => $otherTotal,
            'total'        => round($tripTotal + $otherTotal, 2),
        ];
    }

    /**
     * SaleTransmittal rows from ALL terminals that have been received (IsRecieved = 1),
     * not yet deposited (IsDeposited = 0), and fully inside the date range.
     * With $deposited = true it returns the ones already deposited instead (used by "See Details").
     */
    private function transmittalQuery(string $from, string $to, bool $deposited = false)
    {
        return DB::table('SaleTransmittal')
            ->where('IsRecieved', 1)
            ->where(function ($q) use ($deposited) {
                if ($deposited) {
                    $q->where('IsDeposited', 1);
                } else {
                    $q->where('IsDeposited', 0)->orWhereNull('IsDeposited');
                }
            })
            ->whereDate('DateInclusiveFrom', '>=', $from)
            ->whereDate('DateInclusiveTo', '<=', $to);
    }

    /** A saved deposit by ID, or 404. */
    private function deposit(int $id): object
    {
        $d = DB::table('WeekSaleDeposit')->where('ID', $id)->first();

        abort_unless($d, 404);

        return $d;
    }

    /** [Carbon moment, label] of a trip: the ETD with its time, or just the TripDate when the ETD can't be read. */
    private function moment(?string $etd, $tripDate): array
    {
        if ($etd) {
            try {
                $c = Carbon::createFromFormat('m/d/Y h:i A', trim($etd));

                return [$c, $c->format('M j, Y g:i A')];
            } catch (\Throwable $e) {
                // fall through to TripDate
            }
        }

        $c = Carbon::parse($tripDate)->startOfDay();

        return [$c, $c->format('M j, Y')];
    }
}
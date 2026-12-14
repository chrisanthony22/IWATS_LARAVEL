<?php

namespace App\Http\Controllers;

use App\Services\DataService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking Upgrade via Trip.
 *
 * 1) "Search" opens the Select Trip popup: Ferry (vessel) + Trip (route) + Date -> list of departures
 *    (served by departures(), one line per TripID + VesselID + ETD).
 * 2) "Select" fills the Trip / ETD / ETA boxes, "Load Passengers" opens the page for that departure.
 * 3) The page lists every passenger booked on that departure (all its t_ScheduleList rows: same TripID,
 *    VesselID and ETD, one row per accommodation) and upgrades the checked ones to a HIGHER accommodation
 *    of the same departure.
 *
 * Same rules as "Upgrade via QRNo":
 *  - the passenger is moved to the target schedule row (t_PassengerTransaction.SchedID);
 *  - GrossAmount / NetAmount stay untouched, the difference goes to UpgradeFee (added up if upgraded again);
 *  - the target fare must be higher than the fare the passenger holds now (GrossAmount + earlier UpgradeFee);
 *  - the target accommodation must still have a seat when SeatCount is set.
 */
class TripUpgradeController extends Controller
{
    /** t_PassengerTransaction.Status */
    private const STATUS_LABELS = [
        1  => 'Paid',
        2  => 'Reserved',
        3  => 'Cancelled',
        4  => 'Refunded',
        5  => 'Discount Claim',
        6  => 'Upgraded',
        21 => 'Paid Online',
        22 => 'For Payment Online',
    ];

    /**
     * Statuses that may be upgraded.
     * 3 (Cancelled), 4 (Refunded), 5 (Discount Claim) and 22 (For Payment Online) are NOT in this list:
     * they are disabled in the table and refused again by the server.
     */
    private const UPGRADABLE = [1, 2, 6, 21];

    /** Statuses that hold a seat when the seats left are counted (Cancelled and Refunded free the seat). */
    private const SEAT_STATUSES = [1, 2, 5, 6, 21, 22];

    /** Accommodation lookups, kept per vessel for the length of one request. */
    private array $maps = [];

    public function __construct(private DataService $data)
    {
    }

    /* ---------------- Page ---------------- */
    public function index(Request $request)
    {
        $etd      = $this->cleanEtd($request->query('etd'));
        $date     = $etd !== '' ? substr($etd, 0, 10) : '';        // the date is part of the departure
        $tripId   = (int) $request->query('trip_id');
        $vesselId = (int) $request->query('vessel_id');

        $routes       = $this->data->getTripLocations();
        $vessels      = $this->data->getVesselNames();
        $paymentTypes = $this->data->getPaymentTypes();

        $searched       = $date !== '' && $tripId && $vesselId;
        $departureFound = false;
        $selected       = null;
        $targets        = collect();
        $passengers     = collect();

        if ($searched) {
            $group = $this->schedulesFor($date, $tripId, $vesselId, true)
                ->where('key', $etd)
                ->values();

            $departureFound = $group->isNotEmpty();

            if ($departureFound) {
                $selected = $this->departureGroups($group)->first();   // fills the Trip / ETD / ETA boxes
                $schedIds = $group->pluck('ID')->map(fn ($i) => (int) $i)->all();

                // seats already taken per schedule row
                $booked = DB::table('t_PassengerTransaction')
                    ->whereIn('SchedID', $schedIds)
                    ->whereIn('Status', self::SEAT_STATUSES)
                    ->selectRaw('SchedID, COUNT(*) AS Cnt')
                    ->groupBy('SchedID')
                    ->pluck('Cnt', 'SchedID');

                // every accommodation of this departure (one schedule row each), cheapest first
                $targets = $group
                    ->map(function ($s) use ($vesselId, $booked) {
                        $a     = $this->resolveAccom($vesselId, (int) $s->Accom);
                        $taken = (int) ($booked[$s->ID] ?? 0);

                        return (object) [
                            'TargetSchedID' => (int) $s->ID,
                            'AccomName'     => $a['name'],
                            'Fare'          => $a['fare'],
                            'Seats'         => $a['seats'],
                            'Booked'        => $taken,
                            'Left'          => $a['seats'] > 0 ? max(0, $a['seats'] - $taken) : null,   // null = no seat limit
                        ];
                    })
                    ->sortBy('Fare')
                    ->values();

                $targetBySched = $targets->keyBy('TargetSchedID');

                $passengers = DB::table('t_PassengerTransaction as PT')
                    ->whereIn('PT.SchedID', $schedIds)
                    ->whereIn('PT.Status', array_keys(self::STATUS_LABELS))
                    ->select([
                        'PT.ID', 'PT.QRNo', 'PT.SchedID', 'PT.CustomerName', 'PT.CustomerType',
                        'PT.GrossAmount', 'PT.UpgradeFee', 'PT.Status', 'PT.InitialAccom', 'PT.UpgradedAccom',
                    ])
                    ->orderBy('PT.CustomerName')
                    ->orderBy('PT.ID')
                    ->get()
                    ->map(function ($p) use ($targets, $targetBySched) {
                        $cur     = $targetBySched[(int) $p->SchedID] ?? null;
                        $curName = $cur?->AccomName;

                        $p->StatusLabel  = self::STATUS_LABELS[(int) $p->Status] ?? ('Status ' . $p->Status);
                        $p->DisplayAccom = ($curName && ! str_starts_with($curName, 'Accom #'))
                            ? $curName
                            : ($p->UpgradedAccom ?: $p->InitialAccom ?: ($curName ?? 'N/A'));

                        // what the passenger holds now: the fare paid plus any earlier upgrade fee
                        $p->CurrentFare = (float) ($p->GrossAmount ?? $cur?->Fare ?? 0) + (float) ($p->UpgradeFee ?? 0);

                        // higher accommodations of the same departure (full ones stay listed but disabled)
                        $p->Options = $targets
                            ->filter(fn ($t) => $t->TargetSchedID !== (int) $p->SchedID && $t->Fare > $p->CurrentFare)
                            ->values();

                        $open = $p->Options->filter(fn ($o) => $o->Left !== 0);

                        // blocked statuses (3, 4, 5, 22 ...) never get a checkbox or a dropdown
                        $statusOk = in_array((int) $p->Status, self::UPGRADABLE, true);

                        $p->CanUpgrade = $statusOk && $open->isNotEmpty();
                        $p->Reason = ! $statusOk
                            ? 'Not upgradable (' . $p->StatusLabel . ')'
                            : ($p->Options->isEmpty() ? 'Highest accommodation' : 'No seats left');

                        return $p;
                    });
            }
        }

        return view('booking-upgrade.trip.index', compact(
            'date', 'tripId', 'vesselId', 'etd',
            'routes', 'vessels', 'paymentTypes',
            'searched', 'departureFound', 'selected',
            'targets', 'passengers'
        ));
    }

    /* ---------------- "Select Trip" popup: departures of a date (AJAX) ---------------- */
    public function departures(Request $request)
    {
        $date     = $this->cleanDate($request->query('date'));
        $tripId   = (int) $request->query('trip_id');       // 0 = all routes
        $vesselId = (int) $request->query('vessel_id');     // 0 = all vessels

        if ($date === '') {
            return response()->json(['trips' => []]);
        }

        return response()->json([
            'trips' => $this->departureGroups($this->schedulesFor($date, $tripId, $vesselId, false))->all(),
        ]);
    }

    /* ---------------- Upgrade the checked passengers ---------------- */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'date'                   => ['required', 'date_format:Y-m-d'],
            'trip_id'                => ['required', 'integer'],
            'vessel_id'              => ['required', 'integer'],
            'etd'                    => ['required', 'string', 'max:20'],
            'selected'               => ['required', 'array', 'min:1'],
            'selected.*'             => ['integer'],
            'upgrades'               => ['required', 'array'],
            'upgrades.*.to_sched_id' => ['nullable', 'integer'],
            'upgrade_payment_type'   => ['nullable', 'integer'],
            'upgrade_ref_no'         => ['nullable', 'string', 'max:100'],
            'upgrade_remarks'        => ['nullable', 'string', 'max:500'],
        ], [
            'selected.required' => 'Please select at least one passenger to upgrade.',
        ]);

        $items = [];
        foreach ($validated['selected'] as $ptId) {
            $toSchedId = $validated['upgrades'][$ptId]['to_sched_id'] ?? null;

            if (empty($toSchedId)) {
                return back()
                    ->withInput()
                    ->withErrors(['upgrades' => 'Please select a target accommodation ("Upgrade To") for every checked passenger.']);
            }

            $items[] = ['pt_id' => (int) $ptId, 'to_sched_id' => (int) $toSchedId];
        }

        $user     = auth()->user();
        $userName = $user->name ?? $user->username ?? 'SYSTEM';
        $userId   = (int) ($user->id ?? 0);
        $nowSql   = now('Asia/Manila')->format('Y-m-d H:i:s');

        [$count, $totalFee] = DB::transaction(function () use ($items, $validated, $userName, $userId, $nowSql) {
            $count = 0;
            $total = 0.0;

            foreach ($items as $item) {
                $pt = DB::table('t_PassengerTransaction')
                    ->where('ID', $item['pt_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $pt) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Passenger transaction #{$item['pt_id']} was not found.",
                    ]);
                }

                // the status is re-read here with the row locked, so a changed page or a crafted
                // request can never upgrade a Cancelled, Refunded, Discount Claim or For Payment Online ticket
                if (! in_array((int) $pt->Status, self::UPGRADABLE, true)) {
                    $label = self::STATUS_LABELS[(int) $pt->Status] ?? ('Status ' . $pt->Status);
                    throw ValidationException::withMessages([
                        'upgrades' => "{$pt->CustomerName} cannot be upgraded: the ticket is {$label}.",
                    ]);
                }

                $currentSched = DB::table('t_ScheduleList')->where('ID', $pt->SchedID)->first();

                // lock the target row too, so two users cannot take the last seat at the same time
                $targetSched = DB::table('t_ScheduleList')
                    ->where('ID', $item['to_sched_id'])
                    ->where('IsActive', 1)
                    ->whereRaw('ISNULL(IsCancel, 0) = 0')
                    ->lockForUpdate()
                    ->first();

                if (! $currentSched || ! $targetSched) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Active schedule record not found for {$pt->CustomerName}.",
                    ]);
                }

                if ((int) $targetSched->ID === (int) $currentSched->ID) {
                    throw ValidationException::withMessages([
                        'upgrades' => "{$pt->CustomerName} is already booked in that accommodation.",
                    ]);
                }

                // the target must be the same Trip, Vessel and ETD
                $sameTrip   = (int) $targetSched->TripID === (int) $currentSched->TripID;
                $sameVessel = (int) $targetSched->VesselID === (int) $currentSched->VesselID;
                $sameEtd    = $this->normalizeEtd($targetSched->ETD) === $this->normalizeEtd($currentSched->ETD);

                if (! $sameTrip || ! $sameVessel || ! $sameEtd) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Target schedule for {$pt->CustomerName} must match the same Trip, Vessel, and ETD.",
                    ]);
                }

                $current = $this->resolveAccom((int) $currentSched->VesselID, (int) $currentSched->Accom);
                $target  = $this->resolveAccom((int) $targetSched->VesselID, (int) $targetSched->Accom);

                // fare held now = fare paid + any earlier upgrade fee
                $baseFare = (float) ($pt->GrossAmount ?? $current['fare'] ?? 0) + (float) ($pt->UpgradeFee ?? 0);
                $newFare  = (float) $target['fare'];

                if ($newFare <= $baseFare) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Downgrading is not applicable. Target accommodation ({$target['name']} - ₱" . number_format($newFare, 2)
                            . ") must be higher than {$pt->CustomerName}'s current booked fare (₱" . number_format($baseFare, 2) . ").",
                    ]);
                }

                if ($target['seats'] > 0) {
                    $taken = DB::table('t_PassengerTransaction')
                        ->where('SchedID', $targetSched->ID)
                        ->whereIn('Status', self::SEAT_STATUSES)
                        ->count();

                    if ($taken >= $target['seats']) {
                        throw ValidationException::withMessages([
                            'upgrades' => "No remaining seats available in {$target['name']} for this departure.",
                        ]);
                    }
                }

                $upgradeFee  = round($newFare - $baseFare, 2);
                $initialName = $pt->InitialAccom ?: $current['name'];

                DB::table('t_PassengerTransaction')
                    ->where('ID', $pt->ID)
                    ->update([
                        'SchedID'            => $targetSched->ID,
                        'InitialAccom'       => $initialName,
                        'UpgradedAccom'      => $target['name'],
                        'UpgradeFee'         => round((float) ($pt->UpgradeFee ?? 0) + $upgradeFee, 2),
                        'UpgradeUser'        => $userName,
                        'UpdateDate'         => $nowSql,
                        'UpdateUserID'       => $userId,
                        'UpgradePaymentType' => $validated['upgrade_payment_type'] ?? 1,
                        'UpgradeRefNo'       => $validated['upgrade_ref_no'] ?? null,
                        'UpgradeRemarks'     => $validated['upgrade_remarks'] ?? null,
                    ]);

                $count++;
                $total += $upgradeFee;
            }

            return [$count, round($total, 2)];
        });

        return redirect()
            ->route('booking-upgrade.trip.index', [
                'trip_id'   => $validated['trip_id'],
                'vessel_id' => $validated['vessel_id'],
                'etd'       => $validated['etd'],
            ])
            ->with('success', "Successfully upgraded {$count} passenger(s). Total upgrade fee: ₱" . number_format($totalFee, 2) . '.');
    }

    /* ================================================================== */

    /**
     * Schedule rows (one per accommodation) of one date. Cancelled rows are always left out.
     * $tripId / $vesselId = 0 means all. $activeOnly = false also lists inactive rows (for the popup).
     */
    private function schedulesFor(string $date, int $tripId, int $vesselId, bool $activeOnly): Collection
    {
        $lo = Carbon::parse($date)->format('Ymd') . ' 00:00:00';                 // 'Ymd' is language-neutral for SQL Server
        $hi = Carbon::parse($date)->addDay()->format('Ymd') . ' 00:00:00';

        return DB::table('t_ScheduleList as SL')
            ->join('m_TripLocation as TL', 'SL.TripID', '=', 'TL.ID')
            ->join('m_Vessel_HD as VH', 'SL.VesselID', '=', 'VH.ID')
            ->whereRaw('ISNULL(SL.IsCancel, 0) = 0')
            ->whereRaw('CAST(SL.ETD AS DATETIME) >= ? AND CAST(SL.ETD AS DATETIME) < ?', [$lo, $hi])
            ->when($tripId,     fn ($q) => $q->where('SL.TripID', $tripId))
            ->when($vesselId,   fn ($q) => $q->where('SL.VesselID', $vesselId))
            ->when($activeOnly, fn ($q) => $q->where('SL.IsActive', 1))
            ->selectRaw('SL.ID, SL.TripID, SL.VesselID, SL.Accom, SL.ETA, SL.IsRoRo, SL.IsActive,
                         TL.TripLocation, VH.VesselName, CAST(SL.ETD AS DATETIME) AS ETDate')
            ->orderByRaw('CAST(SL.ETD AS DATETIME)')
            ->get()
            ->map(function ($s) {
                $at     = Carbon::parse($s->ETDate);
                $s->key = $at->format('Y-m-d H:i');       // same departure = same key, whatever the accommodation
                $s->at  = $at;

                return $s;
            });
    }

    /** One line per departure (TripID + VesselID + ETD): what the popup lists and the page header shows. */
    private function departureGroups(Collection $schedules): Collection
    {
        return $schedules
            ->groupBy(fn ($s) => $s->TripID . '|' . $s->VesselID . '|' . $s->key)
            ->map(function ($g) {
                $s = $g->first();

                return [
                    'trip_id'   => (int) $s->TripID,
                    'vessel_id' => (int) $s->VesselID,
                    'trip'      => $s->TripLocation,
                    'vessel'    => $s->VesselName,
                    'etd'       => $s->key,                                  // 2026-12-14 14:00
                    'date'      => $s->at->format('Y-m-d'),
                    'etd_text'  => $s->at->format('m/d/Y h:i A'),
                    'eta_text'  => $this->prettyDateTime($s->ETA),
                    'is_roro'   => (bool) $s->IsRoRo,
                    'is_active' => $g->contains(fn ($r) => (int) $r->IsActive === 1),
                ];
            })
            ->sortBy([['etd', 'asc'], ['trip', 'asc']])
            ->values();
    }

    private function prettyDateTime(?string $v): string
    {
        if (! $v) {
            return '';
        }
        try {
            return Carbon::parse($v)->format('m/d/Y h:i A');
        } catch (\Throwable $e) {
            return trim($v);
        }
    }

    private function cleanDate($v): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return '';
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $v)->format('Y-m-d');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function cleanEtd($v): string
    {
        $v = trim((string) $v);

        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v) ? $v : '';
    }

    private function normalizeEtd(?string $etd): string
    {
        if (! $etd) {
            return '';
        }
        try {
            return Carbon::parse($etd)->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return trim($etd);
        }
    }

    /** m_VesselAccom rows of the vessel and the m_AccomType list, loaded once per vessel. */
    private function accomMaps(int $vesselId): array
    {
        return $this->maps[$vesselId] ??= [
            'va' => DB::table('m_VesselAccom')->where('VesselID', $vesselId)->get()->keyBy('ID'),
            'at' => DB::table('m_AccomType')->get()->keyBy('ID'),
        ];
    }

    /**
     * Name, fare and seat count of a schedule row's accommodation.
     * t_ScheduleList.Accom is either an m_VesselAccom.ID of the vessel or an old m_AccomType.ID,
     * in which case the vessel's accommodation with the same name is used.
     * Returns ['name', 'fare', 'seats'].
     */
    private function resolveAccom(int $vesselId, int $accomId): array
    {
        $m    = $this->accomMaps($vesselId);
        $va   = $m['va'][$accomId] ?? null;
        $name = null;

        if (! $va) {
            $name = $m['at'][$accomId]->AccomName ?? null;

            if ($name !== null) {
                $va = $m['va']->first(fn ($r) => (int) $r->Active === 1
                    && strcasecmp(trim((string) $r->AccomName), trim((string) $name)) === 0);
            }

            if (! $va && $name === null) {
                $va = DB::table('m_VesselAccom')->where('ID', $accomId)->first();   // last resort: a row of another vessel
            }
        }

        return [
            'name'  => $va->AccomName ?? $name ?? ('Accom #' . $accomId),
            'fare'  => (float) ($va->Fare ?? 0),
            'seats' => (int) ($va->SeatCount ?? 0),
        ];
    }
}
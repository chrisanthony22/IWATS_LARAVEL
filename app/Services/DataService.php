<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * CENTRAL DATA FILE: every database read/write used by the system lives here.
 * Controllers stay thin and just call these methods.
 */
class DataService
{
    /**
     * Channel groups: dropdown choice => AgentGroup.category values it covers.
     * null = rows with an empty category. Text keys must match your data exactly.
     */
    private const CHANNEL_GROUPS = [
        'Agent' => ['Agent', 'Complimentary', null],
    ];

    /** First year shown on the Monthly Sales Graph. The last year is always the current year. */
    private const MONTHLY_START_YEAR = 2023;

    private function channelCategories(string $channel): array
    {
        return self::CHANNEL_GROUPS[$channel] ?? [$channel];
    }

    /* =====================================================================
     |  SHARED HELPERS
     ===================================================================== */

    private function filters(array $f): array
    {
        return array_merge([
            'month' => now()->month, 'year' => now()->year,
            'route' => 'ALL', 'vessel_name' => 'All', 'channel' => 'All',
        ], $f);
    }

    private function days(array $f): int
    {
        $f = $this->filters($f);
        return Carbon::create($f['year'], $f['month'])->daysInMonth;
    }

    /* =====================================================================
     |  READ: DROPDOWN OPTIONS
     ===================================================================== */

    /**
     * Cache query rows as plain arrays. Laravel 12/13 refuses to restore cached objects
     * (you get __PHP_Incomplete_Class), so we store arrays and rebuild the rows on the way out.
     */
    private function rememberRows(string $key, int $ttl, \Closure $query): Collection
    {
        $rows = Cache::remember($key, $ttl, fn () => $query()->map(fn ($r) => (array) $r)->all());

        return collect($rows)->map(fn ($r) => (object) $r);
    }

    public function getTripLocations(): Collection
    {
        return $this->rememberRows('dd:trip_locations', 600, fn () =>
            DB::table('m_TripLocation')->where('IsActive', 1)->orderBy('id', 'asc')->get());
    }

    public function getVesselNames(): Collection
    {
        return $this->rememberRows('dd:vessels', 600, fn () =>
            DB::table('m_Vessel_HD')->orderBy('id', 'asc')->get());
    }

    /** Terminals (AgentGroup.category = 'Terminal'), for the Sales Monitoring Terminal dropdown. */
    public function getTerminals(): Collection
    {
        return $this->rememberRows('dd:terminals', 600, fn () =>
            DB::table('AgentGroup')
                ->where('category', 'Terminal')
                ->select('ID', 'AgentGroupName')
                ->orderBy('AgentGroupName')
                ->get());
    }

    /* =====================================================================
     |  SALES MONITORING
     ===================================================================== */

    /**
     * One row per departure (ETD + TripID + VesselID, accommodations merged).
     * Passenger + vehicle sales are summed for the chosen terminal (PT.SaveAgentID).
     * Same rules as sm_LoadTripSalesPassenger2: statuses 1,4,5,6 | passenger net = NetAmount | vehicle net = AmountDue.
     *
     * Trip Status : ETD < now -> (all cancelled ? Cancelled : Completed), otherwise Open.
     * Status      : label of the newest OICTripSales record (TripSalesStatus), "Open" when nothing was posted.
     * Trips with 0 net sales are left out.
     */
    public function getSalesMonitoring(int $tripId, int $vesselId, int $terminalId, string $start, string $end): Collection
    {
        $etd = 'CAST(SL.ETD AS DATETIME)';
        $lo  = Carbon::parse($start)->format('Ymd') . ' 00:00:00';
        $hi  = Carbon::parse($end)->addDay()->format('Ymd') . ' 00:00:00';

        // 1) one scan of the schedule table
        $sched = DB::table('t_ScheduleList as SL')
            ->join('m_TripLocation as TL', 'SL.TripID', '=', 'TL.ID')
            ->join('m_Vessel_HD as VH', 'SL.VesselID', '=', 'VH.ID')
            ->whereRaw("$etd >= ? AND $etd < ?", [$lo, $hi])
            ->when($tripId,   fn ($q) => $q->where('SL.TripID', $tripId))
            ->when($vesselId, fn ($q) => $q->where('SL.VesselID', $vesselId))
            ->selectRaw("SL.ID, SL.TripID, SL.VesselID, TL.TripLocation, VH.VesselName, $etd AS ETDate, ISNULL(SL.IsCancel, 0) AS IsCancel")
            ->get();

        if ($sched->isEmpty()) {
            return collect();
        }

        // 2) sums per schedule row
        $perSched = [];
        foreach (array_chunk($sched->pluck('ID')->all(), 900) as $ids) {
            $sum = fn (string $table, string $grossCol, string $netCol) => DB::table("$table as PT")
                ->whereIn('PT.SchedID', $ids)
                ->where('PT.SaveAgentID', $terminalId)
                ->whereIn('PT.Status', ['1', '4', '5', '6'])
                ->selectRaw("PT.SchedID,
                            COALESCE(SUM(PT.$grossCol), 0)      AS Gross,
                            COALESCE(SUM(PT.Discount), 0)       AS Disc,
                            COALESCE(SUM(PT.Vat), 0)            AS Vat,
                            COALESCE(SUM(PT.AmountClaimed), 0)  AS Claims,
                            COALESCE(SUM(PT.$netCol), 0)        AS Net")
                ->groupBy('PT.SchedID');

            $rows = $sum('t_PassengerTransaction', 'GrossAmount', 'NetAmount')
                ->unionAll($sum('t_VehicleTransaction', 'Amount', 'AmountDue'))
                ->get();

            foreach ($rows as $r) {
                $t = $perSched[$r->SchedID] ??= ['gross' => 0.0, 'discount' => 0.0, 'vat' => 0.0, 'claims' => 0.0, 'net' => 0.0];
                $t['gross']    += (float) $r->Gross;
                $t['discount'] += (float) $r->Disc;
                $t['vat']      += (float) $r->Vat;
                $t['claims']   += (float) $r->Claims;
                $t['net']      += (float) $r->Net;
                $perSched[$r->SchedID] = $t;
            }
        }

        // 3) merge schedule rows that differ only by accommodation: ETD + TripID + VesselID
        $out = [];
        foreach ($sched as $s) {
            $etdAt = Carbon::parse($s->ETDate);
            $k = $s->TripID . '|' . $s->VesselID . '|' . $etdAt->format('Y-m-d H:i');

            $out[$k] ??= [
                'trip_id' => (int) $s->TripID, 'vessel_id' => (int) $s->VesselID,
                'etd_raw' => $etdAt->format('Y-m-d H:i:s'), 'etd' => $etdAt,
                'route' => $s->TripLocation, 'vessel' => $s->VesselName,
                'gross' => 0.0, 'discount' => 0.0, 'vat' => 0.0, 'claims' => 0.0, 'net' => 0.0,
                'all_cancelled' => true,
            ];

            foreach (($perSched[$s->ID] ?? []) as $field => $v) {
                $out[$k][$field] += $v;
            }
            if (! (int) $s->IsCancel) {
                $out[$k]['all_cancelled'] = false;
            }
        }

        // 4) saved status per departure, from OICTripSales (the newest record wins)
        $savedStatus = [];
        try {
            $recs = DB::table('OICTripSales as O')
                ->leftJoin('TripSalesStatus as S', 'S.ID', '=', 'O.TripSalesStatusID')
                ->where('O.AgentID', $terminalId)
                ->where('O.TripDate', '>=', Carbon::parse($start)->toDateString())
                ->where('O.TripDate', '<=', Carbon::parse($end)->toDateString())
                ->orderBy('O.ID')
                ->get(['O.TripID', 'O.VesselID', 'O.ETD', 'S.Status']);

            foreach ($recs as $r) {
                try {
                    $key = $r->TripID . '|' . $r->VesselID . '|' . Carbon::parse($r->ETD)->format('Y-m-d H:i');
                    $savedStatus[$key] = $r->Status;
                } catch (\Throwable $e) {
                    // unreadable ETD text: skip this record
                }
            }
        } catch (\Throwable $e) {
            report($e);   // a problem here must not break the report
        }

        $now = now('Asia/Manila')->startOfMinute();

        return collect($out)
            ->map(function ($x, $k) use ($now, $savedStatus) {
                $x['trip_status'] = $x['etd']->lt($now)
                    ? ($x['all_cancelled'] ? 'Cancelled' : 'Completed')
                    : 'Open';

                $x['status'] = $savedStatus[$k] ?? 'Open';

                unset($x['all_cancelled']);
                return (object) $x;
            })
            ->filter(fn ($x) => abs($x->net) >= 0.005)      // hide trips with 0 net sales
            ->sortBy(fn ($x) => $x->etd->timestamp)
            ->values();
    }

    /** Payment types (CASH, GCASH, ...). */
    public function getPaymentTypes(): Collection
    {
        return $this->rememberRows('dd:payment_types', 600, fn () =>
            DB::table('m_PaymentType')->select('ID', 'PaymentType')->orderBy('ID')->get());
    }

    /**
     * Payment breakdown of ONE departure for one terminal (same source rules as sm_LoadTripSalesPassenger2).
     * Each transaction takes the payment type of its closest SALES history row, defaulting to CASH.
     *
     *  cash    = cash saved on the trip's own day (walk-in), net of agent commission
     *  advance = cash saved on another day than the trip, net of agent commission (NOT part of cash)
     *  gcash / paymaya / qrph = payment types 2 / 3 / 9
     *  other   = every other payment type (card, bank transfer, AR, complimentary ...)
     *
     * Net Sales = cash + gcash + paymaya + qrph + advance + other (before commission).
     * Returns ['cash', 'gcash', 'paymaya', 'qrph', 'advance', 'other'].
     */
    public function getTripPayments(int $tripId, int $vesselId, int $terminalId, string $etd): array
    {
        $at = Carbon::parse($etd)->format('Ymd H:i:s');

        $sql = "
            SELECT X.PayType, X.IsAdv, SUM(X.Net) AS Net, SUM(X.Com) AS Com
            FROM (
                SELECT ISNULL(HS.PaymentType, 1) AS PayType,
                    CASE WHEN CAST(CAST(S.ETD AS DATETIME) AS DATE) <> CAST(PT.SaveDate AS DATE) THEN 1 ELSE 0 END AS IsAdv,
                    ISNULL(PT.NetAmount, 0) AS Net, ISNULL(PT.AgentComAmount, 0) AS Com
                FROM t_ScheduleList S
                JOIN t_PassengerTransaction PT ON PT.SchedID = S.ID
                OUTER APPLY (
                    SELECT TOP 1 HT.PaymentType FROM t_HistoricalTransaction HT
                    WHERE HT.QRNo = PT.QRNo AND HT.TransactionType = 'SALES'
                    ORDER BY ABS(DATEDIFF(SECOND, HT.TransactionDate, PT.SaveDate))
                ) HS
                WHERE S.TripID = ? AND S.VesselID = ? AND CAST(S.ETD AS DATETIME) = ?
                AND PT.SaveAgentID = ? AND PT.Status IN (1, 4, 5, 6)

                UNION ALL

                SELECT ISNULL(HS.PaymentType, 1),
                    CASE WHEN CAST(CAST(S.ETD AS DATETIME) AS DATE) <> CAST(VT.SaveDate AS DATE) THEN 1 ELSE 0 END,
                    ISNULL(VT.AmountDue, 0), ISNULL(VT.AgentComAmount, 0)
                FROM t_ScheduleList S
                JOIN t_VehicleTransaction VT ON VT.SchedID = S.ID
                OUTER APPLY (
                    SELECT TOP 1 HT.PaymentType FROM t_HistoricalTransaction HT
                    WHERE HT.QRNo = VT.VTransNo AND HT.TransactionType = 'SALES'
                    ORDER BY ABS(DATEDIFF(SECOND, HT.TransactionDate, VT.SaveDate))
                ) HS
                WHERE S.TripID = ? AND S.VesselID = ? AND CAST(S.ETD AS DATETIME) = ?
                AND VT.SaveAgentID = ? AND VT.Status IN (1, 4, 5, 6)
            ) X
            GROUP BY X.PayType, X.IsAdv";

        $out = ['cash' => 0.0, 'gcash' => 0.0, 'paymaya' => 0.0, 'qrph' => 0.0, 'advance' => 0.0, 'other' => 0.0];

        foreach (DB::select($sql, [$tripId, $vesselId, $at, $terminalId, $tripId, $vesselId, $at, $terminalId]) as $r) {
            $type = (int) $r->PayType ?: 1;                       // 0 / empty = cash, like the old system
            $net  = (float) $r->Net;
            $cash = $net - (float) $r->Com;                       // commission only comes off cash

            if ($type === 1) {
                if ((int) $r->IsAdv === 1) {
                    $out['advance'] += $cash;                     // paid on another day than the trip: Advance Book only
                } else {
                    $out['cash'] += $cash;                        // walk-in cash on the trip day
                }
                continue;
            }

            match ($type) {
                2       => $out['gcash'] += $net,
                3       => $out['paymaya'] += $net,
                9       => $out['qrph'] += $net,
                default => $out['other'] += $net,                 // card, bank transfer, AR, complimentary...
            };
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    /**
     * The saved OICTripSales record of ONE departure for one terminal, or null if none was saved yet.
     * The ETD is compared in PHP, so odd ETD text cannot break the query.
     */
    public function getOicTripSale(int $terminalId, int $tripId, int $vesselId, string $etd): ?array
    {
        $at = Carbon::parse($etd);

        $rows = DB::table('OICTripSales as O')
            ->leftJoin('TripSalesStatus as S', 'S.ID', '=', 'O.TripSalesStatusID')
            ->leftJoin('users as U', 'U.id', '=', 'O.PreparedBy')
            ->leftJoin('users as R', 'R.id', '=', 'O.RecievedBy')
            ->where('O.AgentID', $terminalId)
            ->where('O.TripID', $tripId)
            ->where('O.VesselID', $vesselId)
            ->where('O.TripDate', $at->toDateString())
            ->orderByDesc('O.ID')
            ->select('O.*', 'S.Status as StatusName', 'U.name as PreparedByName', 'R.name as ReceivedByName')
            ->get();

        $r = $rows->first(function ($x) use ($at) {
            try {
                return Carbon::parse($x->ETD)->format('Y-m-d H:i') === $at->format('Y-m-d H:i');
            } catch (\Throwable $e) {
                return false;
            }
        });

        if (! $r) {
            return null;
        }

        return [
            'id'               => (int) $r->ID,
            'files'            => $this->getOicTripFiles((int) $r->ID),
            'cash'             => round((float) ($r->CashSales ?? 0), 2),
            'gcash'            => round((float) ($r->Gcash ?? 0), 2),
            'paymaya'          => round((float) ($r->PayMaya ?? 0), 2),
            'qrph'             => round((float) ($r->QRPH ?? 0), 2),
            'advance'          => round((float) ($r->AdvanceBook ?? 0), 2),
            'surrendered'      => $r->AmountSurrendered === null ? null : round((float) $r->AmountSurrendered, 2),
            'status'           => $r->StatusName,
            'prepared_by'      => $r->PreparedByName,
            'created_on'       => $r->CreatedOn ? Carbon::parse($r->CreatedOn)->format('Y-m-d H:i:s') : null,
            'remarks'          => $r->Remarks,
            'received'         => $r->OIC2TotalCashRecieved === null ? null : round((float) $r->OIC2TotalCashRecieved, 2),
            'received_remarks' => $r->OIC2Remarks,
            'received_by'      => $r->ReceivedByName,
            'received_on'      => $r->DateRecieved ? Carbon::parse($r->DateRecieved)->format('M d, Y h:i A') : null,
        ];
    }

    /**
     * Posts one departure and stores its attachments. Everything is one unit:
     * if a file cannot be saved, the row is rolled back and any stored files are removed.
     * $files = array of Illuminate\Http\UploadedFile. Returns the new row's ID.
     */
    public function saveOicTripSale(int $terminalId, int $tripId, int $vesselId, string $etd,
                                    float $surrendered, ?string $remarks, int $userId, array $files = []): int
    {
        $at  = Carbon::parse($etd);
        $pay = $this->getTripPayments($tripId, $vesselId, $terminalId, $etd);

        $route    = $this->getTripLocations()->firstWhere('ID', $tripId)?->TripLocation;
        $vessel   = $this->getVesselNames()->firstWhere('ID', $vesselId)?->VesselName;
        $terminal = $this->getTerminals()->firstWhere('ID', $terminalId)?->AgentGroupName;
        $statusId = (int) (DB::table('TripSalesStatus')->where('Status', 'Posted')->value('ID') ?: 2);

        $disk   = Storage::disk('trip_sales');
        $stored = [];

        try {
            return DB::transaction(function () use ($terminalId, $tripId, $vesselId, $at, $pay, $route, $vessel,
                                                    $terminal, $statusId, $surrendered, $remarks, $userId, $files, $disk, &$stored) {
                $id = (int) DB::table('OICTripSales')->insertGetId([
                    'AgentID'           => $terminalId,
                    'CashSales'         => $pay['cash'],
                    'Gcash'             => $pay['gcash'],
                    'PayMaya'           => $pay['paymaya'],
                    'QRPH'              => $pay['qrph'],
                    'AdvanceBook'       => $pay['advance'],
                    'AmountSurrendered' => round($surrendered, 2),
                    'CashVariance'      => round($surrendered - $pay['cash'], 2),
                    'ETD'               => $at->format('m/d/Y h:i A'),
                    'TripDate'          => $at->toDateString(),
                    'TripLocation'      => $route,
                    'TripID'            => $tripId,
                    'VesselID'          => $vesselId,
                    'VesselName'        => $vessel,
                    'TripSalesStatusID' => $statusId,
                    'PreparedBy'        => $userId,
                    'CreatedOn'         => now('Asia/Manila')->format('Ymd H:i:s'),
                    'Remarks'           => $remarks,
                    'TerminalName'      => $terminal,
                ]);

                foreach ($files as $file) {
                    // the extension comes from the file's real content, never from the client's name
                    $ext  = strtolower($file->guessExtension() ?: 'bin');
                    $name = Str::uuid()->toString() . '.' . $ext;

                    $disk->putFileAs((string) $id, $file, $name);
                    $stored[] = $id . '/' . $name;

                    $original = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '', $file->getClientOriginalName());

                    DB::table('OICTripSalesFiles')->insert([
                        'OICTripSalesID' => $id,
                        'OriginalName'   => Str::limit($original ?: 'file.' . $ext, 250, ''),
                        'StoredName'     => $name,
                        'MimeType'       => $file->getMimeType() ?: 'application/octet-stream',
                        'FileSize'       => (int) $file->getSize(),
                        'UploadedBy'     => $userId,
                    ]);
                }

                return $id;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                $disk->delete($path);
            }
            throw $e;
        }
    }

    /**
     * "Change Status to Received": moves a Posted record to Received and stores what OIC2 received.
     * The WHERE on the Posted status protects against a double click or two OIC2 users at once.
     */
    public function receiveOicTripSale(int $terminalId, int $tripId, int $vesselId, string $etd,
                                    float $received, ?string $remarks, int $userId): void
    {
        $saved = $this->getOicTripSale($terminalId, $tripId, $vesselId, $etd);
        if (! $saved) {
            throw new \RuntimeException('Trip was not posted.');
        }

        $postedId   = (int) (DB::table('TripSalesStatus')->where('Status', 'Posted')->value('ID') ?: 2);
        $receivedId = (int) DB::table('TripSalesStatus')->whereIn('Status', ['Received', 'Recieved'])->value('ID');
        if (! $receivedId) {
            throw new \RuntimeException('TripSalesStatus has no "Received" row.');
        }

        $updated = DB::table('OICTripSales')
            ->where('ID', $saved['id'])
            ->where('TripSalesStatusID', $postedId)
            ->update([
                'TripSalesStatusID'     => $receivedId,
                'OIC2TotalCashRecieved' => round($received, 2),
                'OIC2Remarks'           => $remarks,
                'RecievedBy'            => $userId,
                'DateRecieved'          => now('Asia/Manila')->format('Ymd H:i:s'),
            ]);

        if ($updated !== 1) {
            throw new \RuntimeException('Trip is no longer waiting to be received.');
        }
    }

    /** Attachments of one saved record, each with its authenticated (relative) URL. */
    public function getOicTripFiles(int $recordId): array
    {
        return DB::table('OICTripSalesFiles')
            ->where('OICTripSalesID', $recordId)
            ->orderBy('ID')
            ->get(['ID', 'OriginalName', 'MimeType', 'FileSize'])
            ->map(fn ($f) => [
                'id'   => (int) $f->ID,
                'name' => $f->OriginalName,
                'mime' => $f->MimeType,
                'size' => (int) $f->FileSize,
                'url'  => route('sales-monitoring.file', (int) $f->ID, false),   // relative: always the current host
            ])->all();
    }

    /** One file with the terminal of its record (used to authorize the download). */
    public function getOicTripFile(int $fileId): ?object
    {
        return DB::table('OICTripSalesFiles as F')
            ->join('OICTripSales as O', 'O.ID', '=', 'F.OICTripSalesID')
            ->where('F.ID', $fileId)
            ->select('F.OriginalName', 'F.StoredName', 'F.MimeType', 'O.ID as RecordID', 'O.AgentID')
            ->first();
    }

    /* =====================================================================
     |  READ: VOYAGES (same logic as dashboard_LoadVoyage, no stored procedure)
     ===================================================================== */

    /** Shared base query. Pass 0 for any filter you want to skip. */
    private function voyageQuery(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0): Builder
    {
        $q = DB::table('t_ScheduleList as SL')
            ->join('m_TripLocation as TL', 'SL.TripID', '=', 'TL.ID')
            ->join('m_Vessel_HD as VH', 'SL.VesselID', '=', 'VH.ID');

        if ($range = $this->periodRange($month, $year)) {
            $q->whereRaw('CAST(SL.ETD AS DATETIME) >= ? AND CAST(SL.ETD AS DATETIME) < ?', $range);
        } elseif ($month) {
            $q->whereRaw('MONTH(CAST(SL.ETD AS DATETIME)) = ?', [$month]);
        }

        return $q
            ->when($tripId,   fn ($q) => $q->where('SL.TripID', $tripId))
            ->when($vesselId, fn ($q) => $q->where('SL.VesselID', $vesselId));
    }

    /** The number for the Total Cancelled Trips card. */
    public function cancelledTripsCount(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0): int
    {
        return $this->voyageQuery($tripId, $vesselId, $month, $year)
            ->where('SL.IsCancel', 1)
            ->whereNotNull('SL.Remarks')
            ->where('SL.Remarks', '!=', '')
            ->select('SL.TripID', 'SL.VesselID', 'SL.ETD')
            ->distinct()
            ->get()
            ->count();
    }

    /** The cancelled voyages themselves (for the "See Details" modal). */
    public function getCancelledTrips(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0): Collection
    {
        return $this->voyageQuery($tripId, $vesselId, $month, $year)
            ->where('SL.IsCancel', 1)
            ->whereNotNull('SL.Remarks')
            ->where('SL.Remarks', '!=', '')
            ->selectRaw('CAST(SL.ETD AS DATETIME) as ETDate, TL.InitialName, TL.TripLocation, VH.VesselName, SL.Remarks, SL.IsRoRo')
            ->distinct()
            ->orderBy('ETDate')
            ->get()
            ->map(function ($row) {
                $row->TripSched = Carbon::parse($row->ETDate)->format('M d, Y h:i A');
                return $row;
            });
    }

    /* =====================================================================
     |  READ: PASSENGER / VEHICLE CARDS
     ===================================================================== */

    /** Same filters for passengers and vehicles. 0 / 'All' = no filter. Channel = AgentGroup.category */
    private function applyScheduleFilters(Builder $q, int $tripId, int $vesselId, int $month, int $year, string $channel): Builder
    {
        if ($range = $this->periodRange($month, $year)) {
            $q->whereRaw('CAST(SL.ETD AS DATETIME) >= ? AND CAST(SL.ETD AS DATETIME) < ?', $range);
        } elseif ($month) {
            $q->whereRaw('MONTH(CAST(SL.ETD AS DATETIME)) = ?', [$month]);
        }

        $q->when($tripId,   fn ($q) => $q->where('SL.TripID', $tripId))
        ->when($vesselId, fn ($q) => $q->where('SL.VesselID', $vesselId));

        if ($channel !== '' && strtolower($channel) !== 'all') {
            $cats = $this->channelCategories($channel);
            $q->where(function ($w) use ($cats) {
                $w->whereIn('AG.category', array_values(array_filter($cats, fn ($c) => $c !== null)));
                if (in_array(null, $cats, true)) {
                    $w->orWhereNull('AG.category');          // empty category counts too
                }
            });
        }

        return $q;
    }

    /** Builds the card array the dashboard expects. */
    private function summaryCard(string $label, string $dailyLabel, int $count, float $sales, int $voyages, int $month, int $year): array
    {
        $days = $month
            ? Carbon::create($year ?: now('Asia/Manila')->year, $month)->daysInMonth
            : ($year ? (Carbon::create($year)->isLeapYear() ? 366 : 365) : 1);

        return ['total' => $count, 'label' => $label, 'stats' => [
            'Total Sales'      => number_format($sales, 2),
            'Total Voyage'     => number_format($voyages),
            $dailyLabel        => number_format(floor($count / $days)),
            'Ave. Sales Daily' => number_format($sales / $days, 2),
        ]];
    }

    /** Passenger card: Total Pax, Total Sales, Total Voyage, daily averages. */
    public function getPassengerSummary(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0, string $channel = 'All'): array
    {
        $q = DB::table('t_PassengerTransaction as PT')
            ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
            ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
            ->whereIn('PT.Status', [1, 4, 5, 21])
            ->whereNotIn('PT.SaveAgentID', [69, 99, 162, 1210]);

        $r = $this->applyScheduleFilters($q, $tripId, $vesselId, $month, $year, $channel)
            ->selectRaw('COALESCE(SUM(PT.GrossAmount), 0)
                         - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                         COUNT(PT.ID) AS PassCount,
                         COUNT(DISTINCT SL.ID) AS TotalTrips')
            ->first();

        return $this->summaryCard('Total Pax', 'Ave. Pax Daily', (int) $r->PassCount, (float) $r->TotalSales, (int) $r->TotalTrips, $month, $year);
    }

    /** Vehicle card: Total Cargo, Total Sales, Total Voyage, daily averages. */
    public function getVehicleSummary(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0, string $channel = 'All'): array
    {
        $q = DB::table('t_VehicleTransaction as PT')
            ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
            ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
            ->whereIn('PT.Status', ['1', '4', '5', '21']);

        $r = $this->applyScheduleFilters($q, $tripId, $vesselId, $month, $year, $channel)
            ->selectRaw('COALESCE(SUM(PT.Amount), 0)
                         - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                         COUNT(PT.VTransNo) AS VCount,
                         COUNT(DISTINCT SL.ID) AS TotalTrips')
            ->first();

        return $this->summaryCard('Total Cargo', 'Ave. Cargo Daily', (int) $r->VCount, (float) $r->TotalSales, (int) $r->TotalTrips, $month, $year);
    }

    /* =====================================================================
     |  READ: SALES BY CHANNEL (pie chart)
     ===================================================================== */

    /** Maps a raw AgentGroup.category to the channel group shown in the chart (Complimentary / empty -> Agent). */
    private function channelGroupOf(?string $category): string
    {
        foreach (self::CHANNEL_GROUPS as $group => $members) {
            if (in_array($category, $members, true)) {
                return $group;
            }
        }
        return $category ?? 'Unassigned';
    }

    /**
     * Pie chart data: sales and pax count per channel group.
     * Sales = passenger sales + vehicle sales. Pax = passenger count. Cargo = vehicle count.
     * The Channel dropdown does not apply here (the pie shows all channels).
     */
    public function getSalesByChannel(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0): array
    {
        $pax = $this->applyScheduleFilters(
            DB::table('t_PassengerTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', [1, 4, 5, 21])
                ->whereNotIn('PT.SaveAgentID', [69, 99, 162, 1210]),
            $tripId, $vesselId, $month, $year, 'All'
        )
            ->selectRaw("'pax' AS Kind, AG.category,
                        COALESCE(SUM(PT.GrossAmount), 0)
                        - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                        COUNT(PT.ID) AS Cnt")
            ->groupBy('AG.category');

        $veh = $this->applyScheduleFilters(
            DB::table('t_VehicleTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', ['1', '4', '5', '21']),
            $tripId, $vesselId, $month, $year, 'All'
        )
            ->selectRaw("'cargo' AS Kind, AG.category,
                        COALESCE(SUM(PT.Amount), 0)
                        - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                        COUNT(PT.VTransNo) AS Cnt")
            ->groupBy('AG.category');

        $out = [];
        foreach ($pax->unionAll($veh)->get() as $r) {
            $g = $this->channelGroupOf($r->category);
            $out[$g] ??= ['sales' => 0.0, 'pax' => 0, 'cargo' => 0];
            $out[$g]['sales']     += (float) $r->TotalSales;
            $out[$g][$r->Kind]    += (int) $r->Cnt;               // Kind is 'pax' or 'cargo'
        }

        uasort($out, fn ($a, $b) => $b['sales'] <=> $a['sales']);   // biggest first

        return [
            'labels' => array_keys($out),
            'sales'  => array_map(fn ($v) => round($v['sales'], 2), array_values($out)),
            'pax'    => array_map(fn ($v) => (int) $v['pax'], array_values($out)),
            'cargo'  => array_map(fn ($v) => (int) $v['cargo'], array_values($out)),
        ];
    }

    private function periodRange(int $month, int $year): ?array
    {
        if ($year && $month) {
            $s = Carbon::create($year, $month, 1)->startOfDay();
            $e = $s->copy()->addMonth();
        } elseif ($year) {
            $s = Carbon::create($year, 1, 1)->startOfDay();
            $e = $s->copy()->addYear();
        } else {
            return null;
        }
        return [$s->format('Ymd') . ' 00:00:00', $e->format('Ymd') . ' 00:00:00'];   // 'Ymd' is language-neutral for SQL Server
    }

    /* =====================================================================
     |  READ: TOP TRIPS PER ROUTE (bar chart)  -  replaces dashboard_TopTrips
     ===================================================================== */

    /**
     * One bar per departure time + TripID for the selected period, ordered by time of day (earliest first).
     * Uniqueness is ETD (time of day) + TripID only. The vessel is NOT part of it: if different vessels ran
     * the same time + trip, they are merged into one bar (the tooltip lists every vessel).
     * EVERY scheduled departure is listed, even if nothing was sold on it (its bar is simply 0).
     * Sales = passenger sales + vehicle sales. Also returns pax count and cargo count, so the chart's
     * "Show Data By" select can switch between Sales / Pax Count / Cargo Count.
     * Month, Year, Route and Vessel decide which departures are listed; Channel only narrows the numbers.
     */
    public function getTopTrips(int $tripId = 0, int $vesselId = 0, int $month = 0, int $year = 0, string $channel = 'All'): array
    {
        $includeCancelled = false;      // true = also list departures that were cancelled (they always show 0)

        $cols = "SL.TripID, TL.InitialName, VH.VesselName, CAST(SL.ETD AS DATETIME) AS ETDate";
        $grp  = "SL.TripID, TL.InitialName, VH.VesselName, CAST(SL.ETD AS DATETIME)";

        // 1) every scheduled departure for the filters, whether or not anything was sold (channel does not apply here)
        $scheduled = $this->applyScheduleFilters(
            DB::table('t_ScheduleList as SL')
                ->join('m_TripLocation as TL', 'SL.TripID', '=', 'TL.ID')
                ->join('m_Vessel_HD as VH', 'SL.VesselID', '=', 'VH.ID')
                ->when(! $includeCancelled, fn ($q) => $q->where(fn ($w) => $w->where('SL.IsCancel', 0)->orWhereNull('SL.IsCancel'))),
            $tripId, $vesselId, $month, $year, 'All'
        )
            ->selectRaw($cols)
            ->distinct()
            ->get();

        // 2) sales / counts per departure: passengers + vehicles in one query
        $base = fn (string $txTable) => DB::table('t_ScheduleList as SL')
            ->join('m_TripLocation as TL', 'SL.TripID', '=', 'TL.ID')
            ->join('m_Vessel_HD as VH', 'SL.VesselID', '=', 'VH.ID')
            ->join("$txTable as PT", 'PT.SchedID', '=', 'SL.ID')
            ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID');

        $paxQ = $this->applyScheduleFilters(
            $base('t_PassengerTransaction')
                ->whereIn('PT.Status', [1, 4, 5, 21])
                ->whereNotIn('PT.SaveAgentID', [69, 99, 162, 1210]),
            $tripId, $vesselId, $month, $year, $channel
        )
            ->selectRaw("'pax' AS Kind, $cols,
                        COALESCE(SUM(PT.GrossAmount), 0)
                        - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                        COUNT(PT.ID) AS Cnt")
            ->groupByRaw($grp);

        $vehQ = $this->applyScheduleFilters(
            $base('t_VehicleTransaction')->whereIn('PT.Status', ['1', '4', '5', '21']),
            $tripId, $vesselId, $month, $year, $channel
        )
            ->selectRaw("'cargo' AS Kind, $cols,
                        COALESCE(SUM(PT.Amount), 0)
                        - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                        COUNT(PT.VTransNo) AS Cnt")
            ->groupByRaw($grp);

        $sold = $paxQ->unionAll($vehQ)->get();

        // 3) one bar per time + TripID: departures first (all start at 0), then add the numbers
        $groups = [];
        $add = function ($r, ?string $kind) use (&$groups) {
            $timeString = date('h:i A', strtotime($r->ETDate));      // e.g. '07:30 AM'
            $key = $timeString . '|' . $r->TripID;                   // same departure time + same TripID = same bar (vessel is NOT part of it)
            $g = $groups[$key] ?? ['label' => trim($timeString . ' ' . $r->InitialName), 'timeLabel' => $timeString,
                                'vessels' => [], 'sales' => 0.0, 'pax' => 0, 'cargo' => 0, 'etds' => [],
                                'time' => date('H:i:s', strtotime($r->ETDate))];   // 24h time, used for sorting
            $g['vessels'][$r->VesselName] = true;
            if ($kind) {                                             // null = just a scheduled departure, nothing sold
                $g['sales'] += (float) $r->TotalSales;
                $g[$kind]   += (int) $r->Cnt;
            }
            $g['etds'][$r->ETDate] = true;                           // distinct departures
            $groups[$key] = $g;
        };
        foreach ($scheduled as $r) $add($r, null);
        foreach ($sold      as $r) $add($r, $r->Kind);               // Kind is 'pax' or 'cargo'

        $g = array_values($groups);
        usort($g, fn ($a, $b) => [$a['time'], $a['label']] <=> [$b['time'], $b['label']]);   // time of day, ascending

        return [
            'labels'    => array_column($g, 'label'),
            'sales'     => array_map(fn ($x) => round($x['sales'], 2), $g),
            'pax'       => array_column($g, 'pax'),
            'cargo'     => array_column($g, 'cargo'),
            'schedules' => array_map(fn ($x) => count($x['etds']), $g),
            'vessels'   => array_map(fn ($x) => implode(', ', array_keys($x['vessels'])), $g),
            'times'     => array_column($g, 'timeLabel'),
        ];
    }

    /* =====================================================================
     |  READ: MONTHLY SALES GRAPH (line chart)
     ===================================================================== */

    /**
     * Net sales (passenger + vehicle) for each month, from MONTHLY_START_YEAR up to the current year, in millions.
     * e.g. ['2023' => [18.2, 10.1, ... 12 values], '2024' => [...], ...]. Months that have not happened yet are null.
     * The end year moves forward by itself every January. Route, Vessel and Channel filters apply;
     * the Month and Year dropdowns do not (the graph always shows every month of every year).
     */
    public function getMonthlySales(int $tripId = 0, int $vesselId = 0, string $channel = 'All'): array
    {
        $from = self::MONTHLY_START_YEAR;
        $to   = now('Asia/Manila')->year;

        $monthly = fn ($query, string $salesSql) => $this->applyScheduleFilters($query, $tripId, $vesselId, 0, 0, $channel)
            ->whereRaw('CAST(SL.ETD AS DATETIME) >= ? AND CAST(SL.ETD AS DATETIME) < ?', [$from . '0101 00:00:00', ($to + 1) . '0101 00:00:00'])
            ->selectRaw("YEAR(CAST(SL.ETD AS DATETIME)) AS Yr, MONTH(CAST(SL.ETD AS DATETIME)) AS Mn, $salesSql AS TotalSales")
            ->groupByRaw('YEAR(CAST(SL.ETD AS DATETIME)), MONTH(CAST(SL.ETD AS DATETIME))');

        $pax = $monthly(
            DB::table('t_PassengerTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', [1, 4, 5, 21])
                ->whereNotIn('PT.SaveAgentID', [69, 99, 162, 1210]),
            'COALESCE(SUM(PT.GrossAmount), 0)
            - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0))'
        );

        $veh = $monthly(
            DB::table('t_VehicleTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', ['1', '4', '5', '21']),
            'COALESCE(SUM(PT.Amount), 0)
            - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0))'
        );

        $totals = [];                                                // [year][month] => pax sales + vehicle sales
        foreach ($pax->unionAll($veh)->get() as $r) {
            $totals[(int) $r->Yr][(int) $r->Mn] = ($totals[(int) $r->Yr][(int) $r->Mn] ?? 0) + (float) $r->TotalSales;
        }

        $now = now('Asia/Manila');
        $out = [];
        for ($y = $from; $y <= $to; $y++) {
            $out[(string) $y] = array_map(
                fn ($m) => ($y === $now->year && $m > $now->month)
                    ? null                                           // future month: leave the line unfinished
                    : round(($totals[$y][$m] ?? 0) / 1_000_000, 2),
                range(1, 12)
            );
        }
        return $out;
    }

    /** Channel dropdown options, from the real AgentGroup.category values (merged categories are hidden). */
    public function getChannelOptions(): array
    {
        return Cache::remember('dd:channels', 600, function () {
            $merged = collect(self::CHANNEL_GROUPS)->flatten()->filter()      // ->filter() drops null
                ->diff(array_keys(self::CHANNEL_GROUPS))->values()->all();    // = ['Complimentary']

            return DB::table('AgentGroup')
                ->whereNotNull('category')
                ->whereNotIn('category', $merged)
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->all();
        });
    }

    /* =====================================================================
     |  READ: AGENT SALES DASHBOARD (date range, not month/year)
     ===================================================================== */

    /** Column in the AgentGroup table that holds the agent's display name. */
    private const AGENT_NAME_COLUMN = 'AgentGroupName';

    /** Agent Name dropdown options (ALL is added by the controller). Only category "Agent" or empty. */
    public function getAgentOptions(): array
    {
        return Cache::remember('dd:agent_names:v2', 600, function () {
            $col = self::AGENT_NAME_COLUMN;

            return DB::table('AgentGroup')
                ->whereNotNull($col)
                ->where($col, '!=', '')
                ->where(fn ($w) => $w->where('category', 'Agent')->orWhereNull('category'))
                ->distinct()
                ->orderBy($col)
                ->pluck($col)
                ->all();
        });
    }

    /**
     * Date range (inclusive) + route + vessel + agent filters. 0 / 'ALL' = no filter.
     * Only AgentGroup rows whose category is "Agent" or empty (NULL) are included.
     */
    private function applyAgentFilters(Builder $q, int $tripId, int $vesselId, string $start, string $end, string $agentName): Builder
    {
        // 'Ymd' keeps the dates language-neutral for SQL Server
        $q->whereRaw('CAST(SL.ETD AS DATETIME) >= ?', [Carbon::parse($start)->format('Ymd') . ' 00:00:00'])
          ->whereRaw('CAST(SL.ETD AS DATETIME) < ?',  [Carbon::parse($end)->addDay()->format('Ymd') . ' 00:00:00'])
          ->when($tripId,   fn ($q) => $q->where('SL.TripID', $tripId))
          ->when($vesselId, fn ($q) => $q->where('SL.VesselID', $vesselId))
          ->where(fn ($w) => $w->where('AG.category', 'Agent')->orWhereNull('AG.category'));

        if ($agentName !== '' && strtoupper($agentName) !== 'ALL') {
            $q->where('AG.' . self::AGENT_NAME_COLUMN, $agentName);
        }

        return $q;
    }

    /**
     * Gross sales, net sales, pax count and cargo count per agent for a date range.
     * Same business rules as the main dashboard (passenger + vehicle, same statuses, same excluded agents).
     * Net = gross - (discount + amount claimed + agent commission).
     * EVERY agent with net sales above 0 is returned (no top-N limit here).
     * Returns:
     *   'agents' => [ ['id', 'name', 'gross', 'sales', 'pax', 'cargo'], ... ]   (biggest net sales first)
     *   'totals' => ['gross', 'sales', 'pax', 'cargo', 'agents']
     */
    public function getAgentSales(int $tripId = 0, int $vesselId = 0, string $start = '', string $end = '', string $agentName = 'ALL'): array
    {
        $nameCol = 'AG.' . self::AGENT_NAME_COLUMN;
        $cols    = "AG.ID AS AgentID, $nameCol AS AgentName";
        $grp     = "AG.ID, $nameCol";

        $pax = $this->applyAgentFilters(
            DB::table('t_PassengerTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', [1, 4, 5, 21])
                ->whereNotIn('PT.SaveAgentID', [69, 99, 162, 1210]),
            $tripId, $vesselId, $start, $end, $agentName
        )
            ->selectRaw("'pax' AS Kind, $cols,
                         COALESCE(SUM(PT.GrossAmount), 0) AS Gross,
                         COALESCE(SUM(PT.GrossAmount), 0)
                         - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                         COUNT(PT.ID) AS Cnt")
            ->groupByRaw($grp);

        $veh = $this->applyAgentFilters(
            DB::table('t_VehicleTransaction as PT')
                ->join('t_ScheduleList as SL', 'PT.SchedID', '=', 'SL.ID')
                ->join('AgentGroup as AG', 'PT.SaveAgentID', '=', 'AG.ID')
                ->whereIn('PT.Status', ['1', '4', '5', '21']),
            $tripId, $vesselId, $start, $end, $agentName
        )
            ->selectRaw("'cargo' AS Kind, $cols,
                         COALESCE(SUM(PT.Amount), 0) AS Gross,
                         COALESCE(SUM(PT.Amount), 0)
                         - (COALESCE(SUM(PT.Discount), 0) + COALESCE(SUM(PT.AmountClaimed), 0) + COALESCE(SUM(PT.AgentComAmount), 0)) AS TotalSales,
                         COUNT(PT.VTransNo) AS Cnt")
            ->groupByRaw($grp);

        $rows = $pax->unionAll($veh)->get();      // one round trip instead of two

        // merge passenger + vehicle rows into one line per agent
        $agents = [];
        foreach ($rows as $r) {
            $id = (int) $r->AgentID;
            $agents[$id] ??= [
                'id'    => $id,
                'name'  => trim((string) ($r->AgentName ?? '')) ?: ('Agent #' . $id),
                'gross' => 0.0, 'sales' => 0.0, 'pax' => 0, 'cargo' => 0,
            ];
            $agents[$id]['gross']    += (float) $r->Gross;
            $agents[$id]['sales']    += (float) $r->TotalSales;
            $agents[$id][$r->Kind]   += (int) $r->Cnt;       // Kind is 'pax' or 'cargo'
        }

        foreach ($agents as &$a) {
            $a['gross'] = round($a['gross'], 2);
            $a['sales'] = round($a['sales'], 2);
        }
        unset($a);

        // keep only agents that actually have sales, biggest first
        $agents = array_values(array_filter($agents, fn ($a) => $a['sales'] > 0));
        usort($agents, fn ($a, $b) => $b['sales'] <=> $a['sales']);

        return [
            'agents' => $agents,
            'totals' => [
                'gross'  => round(array_sum(array_column($agents, 'gross')), 2),
                'sales'  => round(array_sum(array_column($agents, 'sales')), 2),
                'pax'    => array_sum(array_column($agents, 'pax')),
                'cargo'  => array_sum(array_column($agents, 'cargo')),
                'agents' => count($agents),
            ],
        ];
    }

    /* =====================================================================
     |  AUDIT LOGS
     ===================================================================== */

    /** Filters -> query. Dates are inclusive. Search looks in description, user, IP, table and record id. */
    private function auditQuery(array $f): Builder
    {
        $q = DB::table('audit_logs')
            ->where('created_at', '>=', Carbon::parse($f['start'])->format('Ymd') . ' 00:00:00')
            ->where('created_at', '<',  Carbon::parse($f['end'])->addDay()->format('Ymd') . ' 00:00:00')   // 'Ymd' = language-neutral for SQL Server
            ->when($f['event'] !== '', fn ($q) => $q->where('event', $f['event']))
            ->when($f['table'] !== '', fn ($q) => $q->where('auditable_type', $f['table']))
            ->when($f['user'] > 0,     fn ($q) => $q->where('user_id', $f['user']));

        if ($f['q'] !== '') {
            $like = '%' . $f['q'] . '%';
            $q->where(fn ($w) => $w->where('description', 'like', $like)
                ->orWhere('user_name', 'like', $like)
                ->orWhere('ip_address', 'like', $like)
                ->orWhere('auditable_type', 'like', $like)
                ->orWhere('auditable_id', 'like', $like));
        }

        return $q;
    }

    /** One page of log rows, newest first. */
    public function getAuditLogs(array $f, int $perPage = 25): LengthAwarePaginator
    {
        return $this->auditQuery($f)->orderByDesc('id')->paginate($perPage);
    }

    /** Every matching row, in chunks (for the CSV export). $each receives one row object at a time. */
    public function streamAuditLogs(array $f, \Closure $each): void
    {
        $this->auditQuery($f)->orderBy('id')->chunkById(1000, function ($rows) use ($each) {
            foreach ($rows as $r) {
                $each($r);
            }
        }, 'id');
    }

    /** Overview numbers for the date range only (the other filters do not change them). */
    public function getAuditStats(array $f): array
    {
        $r = $this->auditQuery(array_merge($f, ['event' => '', 'table' => '', 'user' => 0, 'q' => '']))
            ->selectRaw("COUNT(*) AS total,
                        SUM(CASE WHEN event = 'login' THEN 1 ELSE 0 END) AS logins,
                        SUM(CASE WHEN event IN ('login_failed', 'lockout') THEN 1 ELSE 0 END) AS failed,
                        SUM(CASE WHEN event IN ('created', 'updated', 'deleted', 'restored') THEN 1 ELSE 0 END) AS changes")
            ->first();

        return ['total' => (int) $r->total, 'logins' => (int) $r->logins, 'failed' => (int) $r->failed, 'changes' => (int) $r->changes];
    }

    /** Dropdown options for the filters. Plain arrays, cached for 2 minutes. */
    public function getAuditOptions(): array
    {
        return Cache::remember('dd:audit_options', 120, fn () => [
            'events' => DB::table('audit_logs')->distinct()->orderBy('event')->pluck('event')->all(),
            'tables' => DB::table('audit_logs')->whereNotNull('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type')->all(),
            'users'  => DB::table('audit_logs')->whereNotNull('user_id')
                ->selectRaw('user_id, MAX(user_name) AS user_name')->groupBy('user_id')->orderBy('user_name')->get()
                ->map(fn ($u) => ['id' => (int) $u->user_id, 'name' => $u->user_name ?: ('User #' . $u->user_id)])->all(),
        ]);
    }

    /* =====================================================================
     |  USER ACCOUNT CRUD FUNCTIONS
     ===================================================================== */

    /** User Type dropdown options (ID, UserType). */
    public function getUserTypes(): Collection
    {
        return $this->rememberRows('dd:user_types', 300, fn () =>
            DB::table('IWMS_UserTypes')->select('ID', 'UserType')->orderBy('UserType')->get());
    }

    /** One page of users with their user type name. $q searches name + email. $typeId 0 = all types. */
    public function getUserAccounts(string $q = '', int $typeId = 0, int $perPage = 15): LengthAwarePaginator
    {
        return User::query()
            ->leftJoin('IWMS_UserTypes as UT', 'users.usertype_id', '=', 'UT.ID')
            ->select('users.id', 'users.name', 'users.email', 'users.usertype_id', 'users.created_at', 'UT.UserType as usertype_name')
            ->when($q !== '', function ($w) use ($q) {
                $like = '%' . $q . '%';
                $w->where(fn ($x) => $x->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like));
            })
            ->when($typeId > 0, fn ($w) => $w->where('users.usertype_id', $typeId))
            ->orderBy('users.name')
            ->orderBy('users.id')              // SQL Server paging needs a stable ORDER BY
            ->paginate($perPage);
    }

    /**
     * Creates the user with a random password and calls $notify($user, $plainPassword) to email it.
     * The plain password only exists inside this method and the $notify closure: it is never returned,
     * flashed, logged or shown. If $notify throws (mail failed), the insert is rolled back.
     */
    public function createUserAccount(array $d, \Closure $notify): User
    {
        return DB::transaction(function () use ($d, $notify) {
            $plain = Str::password(12, symbols: false);

            $user = new User();
            $user->forceFill([
                'name'              => $d['name'],
                'email'             => $d['email'],
                'usertype_id'       => (int) $d['usertype_id'],
                'password'          => Hash::make($plain),
                'email_verified_at' => now(),            // created by an admin, so no verification step
            ])->save();

            $notify($user, $plain);

            return $user;
        });
    }

    public function updateUserAccount(User $user, array $d): User
    {
        $user->forceFill([
            'name'        => $d['name'],
            'email'       => $d['email'],
            'usertype_id' => (int) $d['usertype_id'],
        ])->save();

        return $user;
    }

    /** Sets a new random password and emails it (same rules as createUserAccount). */
    public function resetUserPassword(User $user, \Closure $notify): void
    {
        DB::transaction(function () use ($user, $notify) {
            $plain = Str::password(12, symbols: false);

            $user->forceFill([
                'password'       => Hash::make($plain),
                'remember_token' => null,                 // signs out any "remember me" sessions
            ])->save();

            $notify($user, $plain);
        });
    }

    public function deleteUserAccount(User $user): void
    {
        $user->delete();
    }

    /* =====================================================================
     |  READ / WRITE: MODULE ACCESS (role based restrictions)
     ===================================================================== */

    /** Every module (screen) of the system, in display order. */
    public function getModules(): Collection
    {
        return $this->rememberRows('dd:modules', 300, fn () =>
            DB::table('IWMS_Modules')->select('ID', 'ModuleKey', 'ModuleName', 'SortOrder')
                ->orderBy('SortOrder')->orderBy('ModuleName')->get());
    }

    /** Flags for the edit screen: [moduleId => ['view' => bool, 'create' => bool, 'edit' => bool, 'delete' => bool]]. Not cached. */
    public function getAccessByModuleId(int $typeId): array
    {
        return DB::table('IWMS_UserTypeAccess')
            ->where('UserTypeID', $typeId)
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->ModuleID => [
                'view'   => (bool) $r->CanView,
                'create' => (bool) $r->CanCreate,
                'edit'   => (bool) $r->CanEdit,
                'delete' => (bool) $r->CanDelete,
            ]])
            ->all();
    }

    /** Flags used by the middleware, directive and nav: [moduleKey => flags]. Cached per user type for 5 minutes. */
    public function getAccessMap(int $typeId): array
    {
        return Cache::remember("access:type:{$typeId}", 300, fn () =>
            DB::table('IWMS_UserTypeAccess as A')
                ->join('IWMS_Modules as M', 'A.ModuleID', '=', 'M.ID')
                ->where('A.UserTypeID', $typeId)
                ->get(['M.ModuleKey', 'A.CanView', 'A.CanCreate', 'A.CanEdit', 'A.CanDelete'])
                ->mapWithKeys(fn ($r) => [$r->ModuleKey => [
                    'view'   => (bool) $r->CanView,
                    'create' => (bool) $r->CanCreate,
                    'edit'   => (bool) $r->CanEdit,
                    'delete' => (bool) $r->CanDelete,
                ]])
                ->all()
        );
    }

    /**
     * Replaces everything one user type may do. $rows = [moduleId => ['view' => bool, 'create' => bool, 'edit' => bool, 'delete' => bool]].
     * Modules with nothing ticked get no row at all (= no access). The cache is cleared so it applies immediately.
     */
    public function saveAccess(int $typeId, array $rows): void
    {
        DB::transaction(function () use ($typeId, $rows) {
            DB::table('IWMS_UserTypeAccess')->where('UserTypeID', $typeId)->delete();

            $insert = [];
            foreach ($rows as $moduleId => $f) {
                if ($f['view'] || $f['create'] || $f['edit'] || $f['delete']) {
                    $insert[] = [
                        'UserTypeID' => $typeId,
                        'ModuleID'   => (int) $moduleId,
                        'CanView'    => (int) $f['view'],
                        'CanCreate'  => (int) $f['create'],
                        'CanEdit'    => (int) $f['edit'],
                        'CanDelete'  => (int) $f['delete'],
                    ];
                }
            }
            if ($insert) {
                DB::table('IWMS_UserTypeAccess')->insert($insert);
            }
        });

        Cache::forget("access:type:{$typeId}");
    }

    /* =====================================================================
     |  WEEKLY DEPOSIT: ACCOUNTING / TREASURY CLOSING
     ===================================================================== */

    /** A user type may close deposits if its name contains one of these words (not case sensitive). */
    private const CLOSING_USER_TYPES = ['accounting', 'treasury'];

    public function canCloseWeeklyDeposit(int $typeId): bool
    {
        $name = $this->getUserTypes()->firstWhere('ID', $typeId)?->UserType;

        // also needs "Edit" on Weekly Deposit in Module Access, the same rule as the close route
        return $name !== null
            && Str::contains(Str::lower($name), self::CLOSING_USER_TYPES)
            && ($this->getAccessMap($typeId)['week-deposit']['edit'] ?? false);
    }

    /** Display name of one user, or null. */
    public function getUserName(?int $userId): ?string
    {
        return $userId ? DB::table('users')->where('id', $userId)->value('name') : null;
    }

    /**
     * "Mark as Closed": saves the accounting remarks, who closed it, when, and the attachments.
     * Returns false if the deposit is already closed (double click, or two users at once).
     * If a file cannot be saved, the update is rolled back and any stored files are removed.
     */
    public function closeWeeklyDeposit(int $id, ?string $remarks, int $userId, array $files = []): bool
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($id, $remarks, $userId, $files, &$stored) {
                $updated = DB::table('WeekSaleDeposit')
                    ->where('ID', $id)
                    ->whereNull('CloseDate')
                    ->update([
                        'AccountingRemarks' => $remarks,
                        'CloseBy'           => $userId,
                        'CloseDate'         => now('Asia/Manila')->format('Ymd H:i:s'),
                    ]);

                if ($updated !== 1) {
                    return false;
                }

                // kept apart from the OIC2 files: weekly-deposits/{ID}/accounting/
                $this->storeWeeklyDepositFiles("weekly-deposits/{$id}/accounting", $files, $stored);

                return true;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }
    }

    /**
     * Saves uploads under their cleaned-up original names, so "See Details" shows names people recognise.
     * Every saved path is added to $stored (used for clean-up when something fails).
     */
    public function storeWeeklyDepositFiles(string $dir, array $files, array &$stored = []): void
    {
        $disk = Storage::disk('local');

        foreach ($files as $file) {
            $base = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), '._') ?: 'file';
            $ext  = $file->extension();            // from the file's real content, not the uploaded name
            $name = "{$base}.{$ext}";

            for ($n = 1; $disk->exists("{$dir}/{$name}"); $n++) {
                $name = "{$base}_{$n}.{$ext}";     // same name uploaded twice
            }

            if (! $file->storeAs($dir, $name, 'local')) {
                throw new \RuntimeException("Could not save the file {$name}.");
            }

            $stored[] = "{$dir}/{$name}";
        }
    }

        /* =====================================================================
     |  TOP BAR: TERMINAL LOAD
     ===================================================================== */

    /** User types that see their terminal's load in the top bar (IWMS_UserTypes.ID): 5 = Ticketing, 6 = OIC, 7 = OIC 2. */
    private const LOAD_USER_TYPES = [5, 6, 7];

    /** Seconds the load is remembered per terminal. Set to 0 to always read it live. */
    private const LOAD_CACHE_SECONDS = 20;

    /**
     * Terminal name and current load for the top bar, or null when the user type may not see it
     * or the user has no terminal. Load = SUM of t_HistoricalTransaction.TransactionAmount for the
     * terminal (AgentGroupID), with NULL counted as 0.
     * Returns ['name' => string, 'load' => float].
     */
    public function getTerminalLoadFor(?int $typeId, ?int $agentGroupId): ?array
    {
        if (! $agentGroupId || ! in_array((int) $typeId, self::LOAD_USER_TYPES, true)) {
            return null;
        }

        $read = fn () => [
            'name' => (string) (DB::table('AgentGroup')->where('ID', $agentGroupId)->value('AgentGroupName') ?: ('Terminal #' . $agentGroupId)),
            'load' => round((float) DB::table('t_HistoricalTransaction')
                ->where('AgentGroupID', $agentGroupId)
                ->selectRaw('COALESCE(SUM(COALESCE(TransactionAmount, 0)), 0) AS TotalLoad')
                ->value('TotalLoad'), 2),
        ];

        return self::LOAD_CACHE_SECONDS > 0
            ? Cache::remember("load:terminal:{$agentGroupId}", self::LOAD_CACHE_SECONDS, $read)
            : $read();
    }
}
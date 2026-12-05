<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QrnoUpgradeController extends Controller
{
    private const STATUS_LABELS = [
        1  => 'Paid',
        4  => 'Checked-In',
        5  => 'Boarded',
        6  => 'Revalidated',
        21 => 'Complimentary',
    ];

    public function index(Request $request)
    {
        $qrNo = trim((string) $request->input('qr_no'));
        $passengers = collect();
        $scheduleOptionsBySchedId = [];
        $paymentTypes = DB::table('m_PaymentType')
            ->select('ID', 'PaymentType')
            ->orderBy('ID')
            ->get();

        if ($qrNo !== '') {
            $passengers = DB::table('t_PassengerTransaction as PT')
                ->join('t_ScheduleList as SL', 'SL.ID', '=', 'PT.SchedID')
                ->leftJoin('m_VesselAccom as VA', 'VA.ID', '=', 'SL.Accom')
                ->leftJoin('m_AccomType as AT', 'AT.ID', '=', 'SL.Accom')
                ->where('PT.QRNo', $qrNo)
                ->select([
                    'PT.ID',
                    'PT.QRNo',
                    'PT.SchedID',
                    'PT.CustomerName',
                    'PT.CustomerType',
                    'PT.GrossAmount',
                    'PT.Discount',
                    'PT.NetAmount',
                    'PT.Status',
                    'PT.InitialAccom',
                    'PT.UpgradedAccom',
                    'PT.UpgradeFee',
                    'SL.TripID',
                    'SL.VesselID',
                    'SL.ETD',
                    'SL.Accom as CurrentAccomID',
                    'VA.AccomName as VesselAccomName',
                    'AT.AccomName as AccomTypeName',
                    'VA.Fare as VesselAccomFare',
                ])
                ->orderBy('PT.ID')
                ->get()
                ->map(function ($p) {
                    $p->StatusLabel = self::STATUS_LABELS[(int) $p->Status] ?? ('Status ' . $p->Status);
                    $p->DisplayAccom = $p->VesselAccomName
                        ?? $p->AccomTypeName
                        ?? $p->UpgradedAccom
                        ?? $p->InitialAccom
                        ?? 'N/A';

                    // Current booked accommodation fare (GrossAmount on ticket, fallback to m_VesselAccom.Fare)
                    $p->CurrentBookedFare = (float) ($p->GrossAmount ?? $p->VesselAccomFare ?? 0);
                    return $p;
                });

            // Build "Upgrade To" options strictly from t_ScheduleList matching same TripID, VesselID, and ETD
            $uniqueSchedules = $passengers
                ->unique('SchedID')
                ->values();

            foreach ($uniqueSchedules as $sched) {
                $etdNorm = $this->normalizeEtd($sched->ETD);

                // Preload vessel accommodations for fallback name/fare lookup by VesselID + AccomName
                $vesselAccomsForVessel = DB::table('m_VesselAccom')
                    ->where('VesselID', $sched->VesselID)
                    ->where('Active', 1)
                    ->get();

                $matchingScheds = DB::table('t_ScheduleList as SL')
                    ->leftJoin('m_VesselAccom as VA', 'VA.ID', '=', 'SL.Accom')
                    ->leftJoin('m_AccomType as AT', 'AT.ID', '=', 'SL.Accom')
                    ->where('SL.TripID', $sched->TripID)
                    ->where('SL.VesselID', $sched->VesselID)
                    ->where('SL.IsActive', 1)
                    ->whereRaw('ISNULL(SL.IsCancel, 0) = 0')
                    ->select([
                        'SL.ID as TargetSchedID',
                        'SL.ETD',
                        'SL.Accom as TargetAccomID',
                        'VA.AccomName as VesselAccomName',
                        'VA.Fare as VesselAccomFare',
                        'VA.SeatCount as VesselSeatCount',
                        'AT.AccomName as AccomTypeName',
                    ])
                    ->get()
                    ->filter(function ($s) use ($sched, $etdNorm) {
                        if ((int) $s->TargetSchedID === (int) $sched->SchedID) {
                            return false;
                        }
                        return $this->normalizeEtd($s->ETD) === $etdNorm;
                    })
                    ->map(function ($s) use ($vesselAccomsForVessel) {
                        $accomName = $s->VesselAccomName ?? $s->AccomTypeName ?? ('Accom #' . $s->TargetAccomID);
                        $fare = $s->VesselAccomFare;

                        // If SL.Accom pointed to m_AccomType (legacy ID like 30, 32), match m_VesselAccom by name
                        if ($fare === null && $accomName) {
                            $matchedVa = $vesselAccomsForVessel->first(
                                fn ($va) => strcasecmp(trim((string) $va->AccomName), trim((string) $accomName)) === 0
                            );
                            if ($matchedVa) {
                                $fare = $matchedVa->Fare;
                            }
                        }

                        return (object) [
                            'TargetSchedID' => (int) $s->TargetSchedID,
                            'TargetAccomID' => (int) $s->TargetAccomID,
                            'AccomName'     => $accomName,
                            'Fare'          => (float) ($fare ?? 0),
                        ];
                    })
                    ->sortBy('Fare')
                    ->values();

                $scheduleOptionsBySchedId[(int) $sched->SchedID] = $matchingScheds;
            }
        }

        return view('booking-upgrade.qrno.index', compact(
            'qrNo',
            'passengers',
            'scheduleOptionsBySchedId',
            'paymentTypes'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'selected'                     => ['required', 'array', 'min:1'],
            'selected.*'                   => ['integer'],
            'upgrades'                     => ['required', 'array'],
            'upgrades.*.to_sched_id'       => ['nullable', 'integer'],
            'upgrade_payment_type'         => ['nullable', 'integer'],
            'upgrade_ref_no'               => ['nullable', 'string', 'max:100'],
            'upgrade_remarks'              => ['nullable', 'string', 'max:500'],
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

            $items[] = [
                'pt_id'       => (int) $ptId,
                'to_sched_id' => (int) $toSchedId,
            ];
        }

        $user     = auth()->user();
        $userName = $user->name ?? $user->username ?? 'SYSTEM';
        $userId   = (int) ($user->id ?? 0);
        $nowSql   = now('Asia/Manila')->format('Y-m-d H:i:s');

        $upgradedCount = DB::transaction(function () use ($items, $validated, $userName, $userId, $nowSql) {
            $count = 0;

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

                $currentSched = DB::table('t_ScheduleList')->where('ID', $pt->SchedID)->first();
                $targetSched  = DB::table('t_ScheduleList')
                    ->where('ID', $item['to_sched_id'])
                    ->where('IsActive', 1)
                    ->whereRaw('ISNULL(IsCancel, 0) = 0')
                    ->first();

                if (! $currentSched || ! $targetSched) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Active schedule record not found for {$pt->CustomerName}.",
                    ]);
                }

                // Enforce same TripID, VesselID, and ETD
                $sameTrip   = (int) $targetSched->TripID === (int) $currentSched->TripID;
                $sameVessel = (int) $targetSched->VesselID === (int) $currentSched->VesselID;
                $sameEtd    = $this->normalizeEtd($targetSched->ETD) === $this->normalizeEtd($currentSched->ETD);

                if (! $sameTrip || ! $sameVessel || ! $sameEtd) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Target schedule for {$pt->CustomerName} must match the same Trip, Vessel, and ETD.",
                    ]);
                }

                [$currentAccomName, $currentVesselAccom] = $this->resolveAccomDetails(
                    (int) $currentSched->VesselID,
                    (int) $currentSched->Accom
                );
                [$targetAccomName, $targetVesselAccom] = $this->resolveAccomDetails(
                    (int) $targetSched->VesselID,
                    (int) $targetSched->Accom
                );

                // Base booked fare uses original GrossAmount + any prior UpgradeFee if upgraded before
                $baseFare    = (float) ($pt->GrossAmount ?? $currentVesselAccom->Fare ?? 0) + (float) ($pt->UpgradeFee ?? 0);
                $newFare     = (float) ($targetVesselAccom->Fare ?? 0);

                // Downgrade check: target fare must be strictly higher than current booked fare
                if ($newFare <= $baseFare) {
                    throw ValidationException::withMessages([
                        'upgrades' => "Downgrading is not applicable. Target accommodation ({$targetAccomName} - ₱" . number_format($newFare, 2) . ") must be higher than {$pt->CustomerName}'s current booked fare (₱" . number_format($baseFare, 2) . ").",
                    ]);
                }

                // Capacity check if SeatCount is configured
                $seatCount = (int) ($targetVesselAccom->SeatCount ?? 0);
                if ($seatCount > 0) {
                    $bookedCount = DB::table('t_PassengerTransaction')
                        ->where('SchedID', $targetSched->ID)
                        ->whereIn('Status', [1, 4, 5, 6, 21])
                        ->count();

                    if ($bookedCount >= $seatCount) {
                        throw ValidationException::withMessages([
                            'upgrades' => "No remaining seats available in {$targetAccomName} for this departure.",
                        ]);
                    }
                }

                // Upgrade Fee = Upgraded Accom Fare - Current Booked Accom Fare (GrossAmount & NetAmount remain untouched)
                $upgradeFee  = round($newFare - $baseFare, 2);
                $initialName = $pt->InitialAccom ?: $currentAccomName;

                DB::table('t_PassengerTransaction')
                    ->where('ID', $pt->ID)
                    ->update([
                        'SchedID'            => $targetSched->ID,
                        'InitialAccom'       => $initialName,
                        'UpgradedAccom'      => $targetAccomName,
                        'UpgradeFee'         => round((float) ($pt->UpgradeFee ?? 0) + $upgradeFee, 2),
                        'UpgradeUser'        => $userName,
                        'UpdateDate'         => $nowSql,
                        'UpdateUserID'       => $userId,
                        'UpgradePaymentType' => $validated['upgrade_payment_type'] ?? 1,
                        'UpgradeRefNo'       => $validated['upgrade_ref_no'] ?? null,
                        'UpgradeRemarks'     => $validated['upgrade_remarks'] ?? null,
                    ]);

                $count++;
            }

            return $count;
        });

        return redirect()
            ->route('booking-upgrade.qrno.index', ['qr_no' => $request->input('qr_no')])
            ->with('success', "Successfully upgraded {$upgradedCount} passenger(s).");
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

    private function resolveAccomDetails(int $vesselId, int $accomId): array
    {
        $va = DB::table('m_VesselAccom')->where('ID', $accomId)->first();
        if ($va) {
            return [$va->AccomName, $va];
        }

        $at = DB::table('m_AccomType')->where('ID', $accomId)->first();
        $name = $at->AccomName ?? ('Accom #' . $accomId);

        $matchedVa = DB::table('m_VesselAccom')
            ->where('VesselID', $vesselId)
            ->where('Active', 1)
            ->get()
            ->first(fn ($row) => strcasecmp(trim((string) $row->AccomName), trim((string) $name)) === 0);

        return [$name, $matchedVa];
    }
}
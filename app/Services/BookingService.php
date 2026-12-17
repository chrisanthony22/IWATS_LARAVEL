<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Booking for passengers and vehicles, one-way or round trip.
 * Fares, VAT, discounts, commission, seats and load are all computed here on the server:
 * nothing is trusted from the browser. Everything is saved in ONE transaction.
 *
 * Input of book():
 * [
 *   'payment_type' => 1, 'reference' => null,
 *   'legs' => [                                   // 1 leg = one way, 2 legs = round trip
 *     [
 *       'sched_id'   => 123,                      // accommodation row the passengers book (no-vehicle booking)
 *       'passengers' => [ ['name','age','gender','contact','birthdate','type','address','id_no','file'], ... ],
 *       'vehicle'    => null | [
 *           'sched_id' => 124, 'brand_id' => 1, 'model' => 'VIOS', 'plate' => 'ABC123', 'shipper' => '', 'file' => null,
 *           'driver'  => ['name','age','address','contact','sched_id'],
 *           'helpers' => [ ['name','age','address','contact','sched_id'], ... ],
 *       ],
 *     ],
 *   ],
 * ]
 */
class BookingService
{
    private const PAY_TYPES = [1, 2, 3, 4, 7, 8, 9, 10];
    private const REF_TYPES = [2, 3, 4, 9, 10];       // payment types that need a reference number
    private const STATUS_PAID = 1;
    private const SEAT_STATUSES = '1, 5, 6, 20, 21';  // statuses that take a seat (same as LoadTripBooking)
    private const VAT = 0.12;

    /* ===================== lookups ===================== */

    public function agentOf(User $user): ?object
    {
        return DB::table('AgentGroup')->where('ID', (int) $user->agent_group_id)->first();
    }

    /** Same query as LoadTripBooking / seats left, with a custom WHERE. */
    private function seatSql(string $where): string
    {
        return "
            SELECT S.ID, S.TripID, T.TripLocation, S.VesselID, S.IsRoRo, V.VesselName, A.AccomName, VA.Fare,
                   CAST(S.ETD AS DATETIME) AS ETDate, S.ETA,
                   (VA.SeatCount + ISNULL(SA.AddSeats, 0)) AS SeatCount,
                   ISNULL(PT.SeatOccu, 0) AS SeatOccupied,
                   ((VA.SeatCount + ISNULL(SA.AddSeats, 0)) - ISNULL(PT.SeatOccu, 0) - ISNULL(SB.BlockSeats, 0)) AS SeatAvailable
            FROM t_ScheduleList S
            JOIN m_TripLocation T ON S.TripID = T.ID
            JOIN m_Vessel_HD V ON S.VesselID = V.ID
            JOIN m_AccomType A ON S.Accom = A.ID
            JOIN m_VesselAccom VA ON S.VesselID = VA.VesselID AND VA.AccomName = A.AccomName
            LEFT JOIN (
                SELECT SchedID, COUNT(*) AS SeatOccu FROM t_PassengerTransaction
                WHERE Status IN (" . self::SEAT_STATUSES . ") AND CustomerType != 'INFANT/TODDLER'
                GROUP BY SchedID
            ) PT ON PT.SchedID = S.ID
            LEFT JOIN (
                SELECT TripID, VesselID, AccomID, ETD, SUM(AdditionalSeats) AS AddSeats FROM t_SeatAddition
                GROUP BY TripID, VesselID, AccomID, ETD
            ) SA ON SA.TripID = S.TripID AND SA.VesselID = S.VesselID AND SA.AccomID = S.Accom
                AND CAST(SA.ETD AS DATETIME) = CAST(S.ETD AS DATETIME)
            LEFT JOIN (
                SELECT TripID, VesselID, AccomID, ETD, SUM(BlockedSeats) AS BlockSeats FROM t_SeatBlock
                GROUP BY TripID, VesselID, AccomID, ETD
            ) SB ON SB.TripID = S.TripID AND SB.VesselID = S.VesselID AND SB.AccomID = S.Accom
                AND CAST(SB.ETD AS DATETIME) = CAST(S.ETD AS DATETIME)
            WHERE S.IsActive = 1 AND ISNULL(S.IsCancel, 0) = 0 AND $where";
    }

    /** Departures of one trip (route) on one date: one row per accommodation. $vehicle = RoRo rows only. */
    public function departures(int $tripId, string $date, bool $vehicle = false): Collection
    {
        $sql = $this->seatSql('CAST(S.ETD AS DATE) = ? AND S.TripID = ?' . ($vehicle ? ' AND S.IsRoRo = 1' : ''))
             . ' ORDER BY CAST(S.ETD AS DATETIME), A.AccomName';

        return collect(DB::select($sql, [Carbon::parse($date)->format('Ymd'), $tripId]))
            ->map(function ($r) {
                $r->ETDate = Carbon::parse($r->ETDate, 'Asia/Manila');
                $r->Fare   = (float) $r->Fare;
                return $r;
            });
    }

    public function schedule(int $schedId): ?object
    {
        $r = collect(DB::select($this->seatSql('S.ID = ?'), [$schedId]))->first();
        if ($r) {
            $r->ETDate = Carbon::parse($r->ETDate, 'Asia/Manila');
            $r->Fare   = (float) $r->Fare;
        }
        return $r;
    }

    /** All accommodations of the departure that $schedId belongs to (same trip, vessel and ETD). */
    public function accomsOf(int $schedId): Collection
    {
        $sql = $this->seatSql('S.ID IN (
                SELECT S2.ID FROM t_ScheduleList S2
                JOIN t_ScheduleList X ON X.ID = ?
                 AND S2.TripID = X.TripID AND S2.VesselID = X.VesselID
                 AND CAST(S2.ETD AS DATETIME) = CAST(X.ETD AS DATETIME))') . ' ORDER BY VA.Fare';

        return collect(DB::select($sql, [$schedId]))->map(function ($r) {
            $r->ETDate = Carbon::parse($r->ETDate, 'Asia/Manila');
            $r->Fare   = (float) $r->Fare;
            return $r;
        });
    }

    /** Passenger types for one schedule row: regular list + promo types (same rules as LoadPassengerTypeWithPromo). */
    public function passengerTypes(int $schedId): Collection
    {
        $accom = (string) (DB::selectOne('SELECT A.AccomName FROM t_ScheduleList S JOIN m_AccomType A ON A.ID = S.Accom WHERE S.ID = ?', [$schedId])->AccomName ?? '');

        $base = DB::table('m_PassengerType')->where('IsActive', 1)->get()
            ->filter(fn ($t) => match ($t->PassengerType) {
                'Regular TC' => stripos($accom, 'Tourist') !== false,
                'Regular BC' => stripos($accom, 'Business') !== false,
                default      => true,
            })
            ->map(fn ($t) => (object) ['name' => $t->PassengerType, 'pct' => (float) $t->DiscountPercentage, 'vat_inclusive' => (int) $t->VatInclusive]);

        $s = DB::table('t_ScheduleList')->where('ID', $schedId)->first(['TripID', 'Accom', 'ETD']);
        $today = now('Asia/Manila')->format('Ymd');

        $promo = DB::table('islanter_iwatsuser.Promo_PassType')
            ->where('TripID', $s->TripID)->where('AccomID', $s->Accom)
            ->whereRaw('CAST(? AS DATE) BETWEEN CAST(DateFrom AS DATE) AND CAST(DateTo AS DATE)', [Carbon::parse($s->ETD)->format('Ymd')])
            ->whereRaw('CAST(? AS DATE) BETWEEN CAST(AvailFrom AS DATE) AND CAST(AvailTo AS DATE)', [$today])
            ->get()
            ->map(fn ($t) => (object) ['name' => $t->PassengerType, 'pct' => (float) $t->DiscountPercentage, 'vat_inclusive' => (int) $t->VatInclusive]);

        return $base->concat($promo)->unique('name')->values();
    }

    /** Vehicle brands, and models of a brand. */
    public function brands(): Collection
    {
        return DB::table('m_VehicleBrand')->where('IsActive', 1)->orderBy('BrandName')->get(['ID', 'BrandName']);
    }

    public function models(int $brandId): Collection
    {
        return DB::table('m_Vehicles')->where('Brand', $brandId)->where('IsActive', 1)->orderBy('Vehicle')->pluck('Vehicle');
    }

    /**
     * Category, price and helper limit of a vehicle on a trip (same rules as NEWGetVehicleCategoryByBrandModelTripLocation).
     * Returns ['cat_id', 'category', 'price', 'max_helpers'] or null when there is no price for this trip.
     */
    public function vehicleInfo(int $brandId, string $model, int $tripId, string $etd): ?array
    {
        $catId = DB::table('m_Vehicles')->where('Brand', $brandId)->where('Vehicle', $model)->value('Category');
        if (! $catId) {
            return null;
        }

        $date = Carbon::parse($etd)->format('Ymd');

        $promo = DB::table('islanter_iwatsuser.Promo_VehicleType')
            ->where('TripID', $tripId)->where('CatID', $catId)
            ->whereRaw('CAST(? AS DATE) BETWEEN CAST(DateFrom AS DATE) AND CAST(DateTo AS DATE)', [$date])
            ->orderByDesc('ID')->first();

        $cat = DB::table('m_Vehicle_Cat')->where('ID', $catId)->first();
        if (! $cat) {
            return null;
        }

        if ($promo) {
            $price = (float) $promo->Price;
        } else {
            if (! (int) $cat->IsActive) {
                return null;
            }
            $price = DB::table('m_VehiclePrice')->where('CatID', $catId)->where('TripID', $tripId)->value('Price');
            if ($price === null) {
                return null;
            }
            $price = (float) $price;
        }

        $hc = (int) ($cat->HelperCount ?? 0);
        $max = $hc === 0 ? 0 : (in_array($tripId, config('booking.helper_trip_ids'), true) ? $hc : 2);

        return ['cat_id' => (int) $catId, 'category' => $cat->Category, 'price' => $price, 'max_helpers' => $max];
    }

    /* ===================== pricing ===================== */

    private function r(float $v): float
    {
        return round($v, 2);
    }

    /** Fare, discount, VAT and net of ONE passenger of a given type. */
    public function price(float $fare, object $type): array
    {
        $pct = $type->pct;

        if ($type->vat_inclusive === 1) {                    // Senior, PWD: VAT removed first, then the discount
            $base     = $fare / 1.12;
            $discount = $this->r($base * $pct);
            $net      = $this->r($base - $discount);
            $vat      = 0.0;
        } elseif (strtoupper($type->name) === 'STUDENT') {   // VAT is taken on the full fare
            $discount = $this->r($fare * $pct);
            $net      = $this->r($fare - $discount);
            $vat      = $this->r($fare * self::VAT / 1.12);
        } else {
            $discount = $this->r($fare * $pct);
            $net      = $this->r($fare - $discount);
            $vat      = $this->r($net * self::VAT / 1.12);
        }

        return ['gross' => $this->r($fare), 'discount' => $discount, 'net' => $net, 'vat' => $vat];
    }

    /** Can this agent book a departure at $etd? (rules of the old loadVehicleBooking) */
    public function canBook(object $agent, Carbon $etd): bool
    {
        $now  = now('Asia/Manila');
        $late = in_array($agent->AgentGroupName, config('booking.late_agents'), true);

        if ($etd->toDateString() > $now->toDateString()) {
            return true;
        }
        if ($late) {
            return true;
        }
        if ($etd->toDateString() < $now->toDateString()) {
            return false;
        }

        return $now->diffInMinutes($etd, false) >= config('booking.min_minutes');
    }

    private function code(object $agent, int $userId, bool $vehicle): string
    {
        $abbr = collect(preg_split('/\s+/', str_replace('&', '', (string) $agent->AgentGroupName), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($w) => mb_substr($w, 0, 1))->implode('');

        return ($vehicle ? 'VTRNo-' . $abbr : 'QR-' . $abbr . $userId)
            . '-' . now('Asia/Manila')->format('Ymd') . '-' . Str::random(7);
    }

    /* ===================== booking ===================== */

    /** Saves the whole booking (all legs, passengers, vehicle, load deduction). Returns a summary. */
    public function book(User $user, array $d): array
    {
        $agent = $this->agentOf($user);
        if (! $agent) {
            throw new BookingException('Your account is not linked to an agent or terminal.');
        }

        // payment type: only agents with WithReference = 1 may choose, everyone else pays cash
        $pay = (int) ($agent->WithReference == 1 ? ($d['payment_type'] ?? 1) : 1);
        if (! in_array($pay, self::PAY_TYPES, true)) {
            throw new BookingException('Choose a valid payment type.');
        }
        $reference = trim((string) ($d['reference'] ?? ''));
        if (in_array($pay, self::REF_TYPES, true) && $reference === '') {
            throw new BookingException('Enter the reference number for this payment type.');
        }
        if (! in_array($pay, self::REF_TYPES, true)) {
            $reference = '';
        }

        $legs = array_values($d['legs'] ?? []);
        if (count($legs) < 1 || count($legs) > 2) {
            throw new BookingException('A booking has one leg (one way) or two legs (round trip).');
        }

        return DB::transaction(function () use ($user, $agent, $legs, $pay, $reference) {
            $saveDate = now('Asia/Manila')->format('Ymd H:i:s');
            $prepared = [];
            $need     = [];     // seats needed per schedule row
            $firstEtd = null;

            foreach ($legs as $i => $leg) {
                $p = $this->prepareLeg($user, $agent, $leg, $i + 1);

                if ($i === 0) {
                    $firstEtd = $p['etd'];
                } elseif ($p['etd']->lt($firstEtd)) {
                    throw new BookingException('The return trip cannot leave before the outbound trip.');
                }

                foreach ($p['seats'] as $sid => $n) {
                    $need[$sid] = ($need[$sid] ?? 0) + $n;
                }
                $prepared[] = $p;
            }

            // seats: lock each schedule row, then count again inside the transaction
            foreach ($need as $sid => $n) {
                DB::select('SELECT ID FROM t_ScheduleList WITH (UPDLOCK, ROWLOCK) WHERE ID = ?', [$sid]);
                $left = (int) $this->schedule((int) $sid)->SeatAvailable;
                if ($n > $left) {
                    throw new BookingException("Not enough seats: {$n} needed, {$left} left on one of the selected departures.");
                }
            }

            // load: locked read, so two bookings cannot spend the same load
            $deduct = round(array_sum(array_map(fn ($p) => max(0, $p['net'] - $p['commission']), $prepared)), 2);
            $balance = (float) DB::selectOne(
                'SELECT ISNULL(SUM(TransactionAmount), 0) AS B FROM t_HistoricalTransaction WITH (UPDLOCK, HOLDLOCK) WHERE AgentGroupID = ?',
                [$agent->ID]
            )->B;

            if ($deduct > $balance + 0.004) {
                throw new BookingException('Insufficient load balance. Needed ' . number_format($deduct, 2) . ', available ' . number_format($balance, 2) . '.');
            }

            $ref = $prepared[0]['vtr'] ?? $prepared[0]['qr'];
            $out = [];

            foreach ($prepared as $p) {
                $roundRef = count($prepared) > 1 ? $ref : null;

                foreach ($p['pax'] as $row) {
                    DB::table('t_PassengerTransaction')->insert($row + ['SaveDate' => $saveDate, 'RoundTripRef' => $roundRef]);
                }
                if ($p['vehicle']) {
                    DB::table('t_VehicleTransaction')->insert($p['vehicle'] + ['SaveDate' => $saveDate, 'RoundTripRef' => $roundRef]);
                }

                // net 0 (for example a fully free ticket) deducts nothing
                if ($p['net'] > 0) {
                    $com = $p['commission'];
                    DB::table('t_HistoricalTransaction')->insert([
                        'AgentGroupID' => $agent->ID, 'Username' => $user->name, 'TransactionType' => 'SALES',
                        'TransactionDate' => $saveDate, 'TransactionAmount' => -round($p['net'] - $com, 2),
                        'Commission' => $com, 'QRNo' => $p['vtr'] ?? $p['qr'], 'Reference' => $reference,
                        'Remarks' => '', 'PaymentType' => $pay,
                    ]);

                    // sub-agent commission: vehicle bookings only, like the old procedure
                    if ($p['vehicle']) {
                        foreach ([[$agent->MainAgent, $agent->MainAgentCom], [$agent->MainAgent2, $agent->MainAgentCom2]] as [$main, $pct]) {
                            if ((int) $main > 0 && (float) $pct > 0) {
                                DB::table('t_HistoricalTransaction')->insert([
                                    'AgentGroupID' => $main, 'Username' => $user->name,
                                    'TransactionType' => 'FROM ' . $agent->AgentGroupName, 'TransactionDate' => $saveDate,
                                    'TransactionAmount' => round($p['net'] * (float) $pct, 2), 'Commission' => 0,
                                    'QRNo' => $p['vtr'], 'Reference' => $p['vtr'],
                                    'Remarks' => 'COMMISSION FROM SUB AGENT', 'PaymentType' => $pay,
                                ]);
                            }
                        }
                    }
                }

                $out[] = ['code' => $p['vtr'] ?? $p['qr'], 'etd' => $p['etd']->format('M j, Y g:i A'), 'net' => $p['net']];
            }

            return ['legs' => $out, 'deducted' => $deduct, 'round_trip_ref' => count($prepared) > 1 ? $ref : null];
        });
    }

    /** Validates one leg and builds its rows. Nothing is written here. */
    private function prepareLeg(User $user, object $agent, array $leg, int $no): array
    {
        $hasVehicle = ! empty($leg['vehicle']);
        $veh        = $leg['vehicle'] ?? null;

        $baseId = (int) ($hasVehicle ? $veh['sched_id'] : ($leg['sched_id'] ?? 0));
        $base   = $this->schedule($baseId);
        if (! $base) {
            throw new BookingException("Leg {$no}: the selected departure is not available.");
        }
        if ($hasVehicle && ! (int) $base->IsRoRo) {
            throw new BookingException("Leg {$no}: this departure does not carry vehicles.");
        }
        if (! $this->canBook($agent, $base->ETDate)) {
            throw new BookingException("Leg {$no}: this departure can no longer be booked by your account.");
        }

        $accoms = $this->accomsOf($baseId)->keyBy('ID');
        $economy = $accoms->first(fn ($a) => stripos($a->AccomName, 'ECONOMY') !== false);
        $qr  = $this->code($agent, (int) $user->id, false);
        $vtr = $hasVehicle ? $this->code($agent, (int) $user->id, true) : null;
        $code = $vtr ?? $qr;

        $com  = (float) $agent->CommissionPercentage;
        $vcom = (float) $agent->VCommissionPercentage;
        $rows = [];
        $seats = [];
        $net = 0.0;
        $commission = 0.0;

        $addPax = function (string $name, $age, string $gender, ?string $contact, ?string $birth, string $type,
                            ?string $address, ?string $idNo, ?string $file, object $sched, array $pr) use (
            &$rows, &$seats, &$net, &$commission, $com, $user, $agent, $code
        ) {
            $c = $this->r($pr['net'] * $com);
            $rows[] = [
                'SchedID' => $sched->ID, 'QRNo' => $code, 'CustomerName' => mb_strtoupper(trim($name)),
                'Age' => (string) (int) $age, 'Gender' => $gender, 'Contact' => $contact, 'BirthDate' => $birth ?: null,
                'CustomerType' => $type, 'UploadedFile' => $file, 'GrossAmount' => $pr['gross'], 'Discount' => $pr['discount'],
                'NetAmount' => $pr['net'], 'Vat' => $pr['vat'], 'AgentComAmount' => $c, 'AgentDedAmount' => $this->r($pr['net'] - $c),
                'Status' => self::STATUS_PAID, 'SaveUser' => $user->name, 'SaveUserID' => $user->id,
                'SaveAgentID' => $agent->ID, 'address' => $address, 'IDNo' => $idNo,
            ];
            if (strtoupper($type) !== 'INFANT/TODDLER') {
                $seats[$sched->ID] = ($seats[$sched->ID] ?? 0) + 1;
            }
            $net += $pr['net'];
            $commission += $c;
        };

        // passengers (a vehicle booking has its own driver and helpers, and may have no other passengers)
        $passengers = $leg['passengers'] ?? [];
        if (! $hasVehicle && ! $passengers) {
            throw new BookingException("Leg {$no}: add at least one passenger.");
        }
        if ($passengers) {
            $paxSched = $accoms[(int) ($leg['sched_id'] ?? $baseId)] ?? null;
            if (! $paxSched) {
                throw new BookingException("Leg {$no}: the passenger accommodation is not part of this departure.");
            }
            $types = $this->passengerTypes((int) $paxSched->ID)->keyBy(fn ($t) => strtoupper($t->name));

            foreach ($passengers as $p) {
                $t = $types[strtoupper((string) ($p['type'] ?? ''))] ?? null;
                if (! $t) {
                    throw new BookingException("Leg {$no}: passenger type \"" . ($p['type'] ?? '') . '" is not available for this trip.');
                }
                if (trim((string) ($p['name'] ?? '')) === '' || ! in_array($p['gender'] ?? '', ['Male', 'Female'], true)) {
                    throw new BookingException("Leg {$no}: every passenger needs a name and a gender.");
                }
                $addPax($p['name'], $p['age'] ?? 0, $p['gender'], $p['contact'] ?? null, $p['birthdate'] ?? null,
                        $t->name, $p['address'] ?? null, $p['id_no'] ?? null, $p['file'] ?? null,
                        $paxSched, $this->price((float) $paxSched->Fare, $t));
            }
        }

        // vehicle, driver and helpers
        $vehicleRow = null;
        if ($hasVehicle) {
            $info = $this->vehicleInfo((int) $veh['brand_id'], (string) $veh['model'], (int) $base->TripID, $base->ETDate->format('Y-m-d H:i:s'));
            if (! $info) {
                throw new BookingException("Leg {$no}: no price is set for this vehicle on this trip.");
            }
            $helpers = array_values($veh['helpers'] ?? []);
            if (count($helpers) > $info['max_helpers']) {
                throw new BookingException("Leg {$no}: this vehicle allows up to {$info['max_helpers']} helper(s).");
            }
            if (trim((string) ($veh['plate'] ?? '')) === '' || empty($veh['driver']['name'])) {
                throw new BookingException("Leg {$no}: enter the plate number and the driver.");
            }

            $price = $this->r($info['price']);
            $vVat  = $this->r($price * self::VAT / 1.12);
            $vc    = $this->r($price * $vcom);
            $vehicleRow = [
                'SchedID' => $base->ID, 'VTransNo' => $vtr, 'V_BrandID' => (int) $veh['brand_id'],
                'V_ModelID' => (int) DB::table('m_Vehicles')->where('Brand', (int) $veh['brand_id'])->where('Vehicle', $veh['model'])->value('ID'),
                'V_CategoryID' => $info['cat_id'], 'PlateNo' => mb_strtoupper(trim($veh['plate'])),
                'Amount' => $price, 'Vat' => $vVat, 'AmountDue' => $price, 'Discount' => 0,
                'Status' => self::STATUS_PAID, 'SaveUser' => $user->name, 'SaveUserID' => $user->id,
                'SaveAgentID' => $agent->ID, 'AgentComAmount' => $vc, 'AgentDedAmount' => $this->r($price - $vc),
                'ShipperName' => mb_strtoupper(trim((string) ($veh['shipper'] ?? ''))), 'UploadedFile' => $veh['file'] ?? null,
            ];
            $net += $price;
            $commission += $vc;

            // driver and helpers pay the accommodation fare minus the Economy fare
            $crew = array_merge([['role' => 'DRIVER'] + $veh['driver']], array_map(fn ($h) => ['role' => 'HELPER'] + $h, $helpers));
            foreach ($crew as $m) {
                $sched = $accoms[(int) ($m['sched_id'] ?? $baseId)] ?? null;
                if (! $sched) {
                    throw new BookingException("Leg {$no}: a driver or helper accommodation is not part of this departure.");
                }
                if (trim((string) ($m['name'] ?? '')) === '') {
                    throw new BookingException("Leg {$no}: enter the name of every driver and helper.");
                }
                $fare = $economy ? max(0, $sched->Fare - $economy->Fare) : 0;
                $none = (object) ['name' => $m['role'], 'pct' => 0.0, 'vat_inclusive' => 0];
                $addPax($m['name'], $m['age'] ?? 0, 'Male', $m['contact'] ?? null, null, $m['role'],
                        $m['address'] ?? null, null, null, $sched, $this->price($fare, $none));
            }
        }

        return [
            'qr' => $qr, 'vtr' => $vtr, 'etd' => $base->ETDate, 'trip_id' => (int) $base->TripID,
            'pax' => $rows, 'vehicle' => $vehicleRow, 'seats' => $seats,
            'net' => $this->r($net), 'commission' => $this->r($commission),
        ];
    }
}
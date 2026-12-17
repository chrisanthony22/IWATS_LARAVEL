<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\BookingException;
use App\Services\BookingService;
use App\Services\DataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(private BookingService $svc) {}

    /* ---------------- page ---------------- */
    public function index(Request $request, DataService $data): View
    {
        $agent  = $this->svc->agentOf($request->user());
        $routes = $data->getTripLocations()->map(fn ($r) => ['id' => (int) $r->ID, 'name' => $r->TripLocation])->values();

        // suggested return route: "A - B" becomes "B - A" when such a route exists
        $byName  = $routes->pluck('id', 'name');
        $reverse = [];
        foreach ($routes as $r) {
            $p = explode(' - ', $r['name']);
            if (count($p) === 2 && isset($byName[$p[1] . ' - ' . $p[0]])) {
                $reverse[$r['id']] = $byName[$p[1] . ' - ' . $p[0]];
            }
        }

        return view('booking.index', [
            'agent'    => $agent,
            'routes'   => $routes,
            'reverse'  => $reverse,
            'brands'   => $this->svc->brands()->map(fn ($b) => ['id' => (int) $b->ID, 'name' => $b->BrandName])->values(),
            'payTypes' => DB::table('m_PaymentType')->orderBy('ID')->get(['ID', 'PaymentType'])
                            ->map(fn ($p) => ['id' => (int) $p->ID, 'name' => $p->PaymentType])->values(),
            'balance'  => $agent ? $this->balance((int) $agent->ID) : 0,
        ]);
    }

    private function balance(int $agentId): float
    {
        return round((float) DB::table('t_HistoricalTransaction')->where('AgentGroupID', $agentId)
            ->selectRaw('ISNULL(SUM(TransactionAmount), 0) AS B')->value('B'), 2);
    }

    /* ---------------- lookups (JSON) ---------------- */
    public function departures(Request $request): JsonResponse
    {
        $f = $request->validate([
            'trip_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'vehicle' => ['nullable', 'boolean'],
        ]);
        $agent = $this->svc->agentOf($request->user());
        abort_unless($agent, 422, 'Your account is not linked to an agent or terminal.');

        $groups = $this->svc->departures((int) $f['trip_id'], $f['date'], (bool) ($f['vehicle'] ?? false))
            ->groupBy(fn ($r) => $r->VesselID . '|' . $r->ETDate->format('Y-m-d H:i'))
            ->map(function ($rows, $key) use ($agent) {
                $first = $rows->first();
                return [
                    'key'      => $key,
                    'vessel'   => $first->VesselName,
                    'etd_text' => $first->ETDate->format('M j, Y g:i A'),
                    'eta_text' => $first->ETA ? \Carbon\Carbon::parse($first->ETA)->format('M j, Y g:i A') : '',
                    'is_roro'  => (bool) $first->IsRoRo,
                    'can_book' => $this->svc->canBook($agent, $first->ETDate),
                    'accoms'   => $rows->sortBy('Fare')->map(fn ($r) => [
                        'id' => (int) $r->ID, 'name' => $r->AccomName, 'fare' => (float) $r->Fare,
                        'left' => max(0, (int) $r->SeatAvailable),
                    ])->values(),
                ];
            })->values();

        return response()->json(['groups' => $groups]);
    }

    public function types(Request $request): JsonResponse
    {
        $id = (int) $request->validate(['sched_id' => ['required', 'integer']])['sched_id'];
        abort_unless($this->svc->schedule($id), 404);

        return response()->json(['types' => $this->svc->passengerTypes($id)->map(fn ($t) => [
            'name' => $t->name, 'pct' => $t->pct, 'vat_inclusive' => $t->vat_inclusive,
        ])->values()]);
    }

    public function models(Request $request): JsonResponse
    {
        $id = (int) $request->validate(['brand_id' => ['required', 'integer']])['brand_id'];

        return response()->json(['models' => $this->svc->models($id)->values()]);
    }

    public function vehicle(Request $request): JsonResponse
    {
        $f = $request->validate(['brand_id' => ['required', 'integer'], 'model' => ['required', 'string', 'max:100'], 'sched_id' => ['required', 'integer']]);
        $s = $this->svc->schedule((int) $f['sched_id']);
        abort_unless($s, 404);

        $info = $this->svc->vehicleInfo((int) $f['brand_id'], $f['model'], (int) $s->TripID, $s->ETDate->format('Y-m-d H:i:s'));

        return $info
            ? response()->json($info)
            : response()->json(['message' => 'No price is set for this vehicle on this trip.'], 422);
    }

    /* ---------------- private file viewer ---------------- */
    public function file(string $name)
    {
        abort_unless(preg_match('/^[A-Za-z0-9-]+\.(jpg|jpeg|png|pdf)$/', $name), 404);
        $disk = Storage::disk('booking_files');
        abort_unless($disk->exists($name), 404);

        return response()->file($disk->path($name), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /* ---------------- review (nothing is kept) and save ---------------- */
    public function quote(Request $request): JsonResponse
    {
        return $this->run($request, false);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->run($request, true);
    }

    private function run(Request $request, bool $save): JsonResponse
    {
        set_time_limit(120);
        $user = $request->user();

        try {
            [$payload, $paxFiles, $vehFile] = $this->parse($request);
        } catch (BookingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $agent = $this->svc->agentOf($user);

        // Review: run the real booking inside a transaction and roll it back, so the numbers are exactly the saved ones
        if (! $save) {
            DB::beginTransaction();
            try {
                $r = $this->svc->book($user, $payload);
            } catch (BookingException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['message' => 'Could not check this booking. Please try again.'], 500);
            } finally {
                DB::rollBack();
            }

            $r['balance'] = $this->balance((int) $agent->ID);
            return response()->json($r);
        }

        $disk = Storage::disk('booking_files');
        $stored = [];
        $names = [];
        $put = function ($file) use ($disk, &$stored) {
            $name = Str::uuid()->toString() . '.' . strtolower($file->guessExtension() ?: 'bin');
            $disk->putFileAs('', $file, $name);
            $stored[] = $name;
            return $name;
        };

        try {
            foreach ($paxFiles as $key => $f) {
                $names[$key] = $put($f);
            }
            $vehName = $vehFile ? $put($vehFile) : null;

            foreach ($payload['legs'] as &$leg) {
                foreach ($leg['passengers'] as &$p) {
                    $p['file'] = $names[$p['key']] ?? null;
                }
                unset($p);
                if (! empty($leg['vehicle'])) {
                    $leg['vehicle']['file'] = $vehName;
                }
            }
            unset($leg);

            $r = $this->svc->book($user, $payload);
        } catch (BookingException $e) {
            foreach ($stored as $n) { $disk->delete($n); }
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            foreach ($stored as $n) { $disk->delete($n); }
            report($e);
            return response()->json(['message' => 'Save failed. Nothing was saved, please try again.'], 500);
        }

        Audit::log('created',
            'Booked ' . implode(' / ', array_column($r['legs'], 'code')) . ' (' . count($r['legs']) . ' leg(s)), load deducted ' . number_format($r['deducted'], 2) . '.',
            ['t_PassengerTransaction', $r['legs'][0]['code']], null, ['deducted' => $r['deducted']]);

        $r['balance'] = $this->balance((int) $agent->ID);
        return response()->json($r);
    }

    /** Reads and checks the request. Returns [payload, passenger files by key, vehicle file]. */
    private function parse(Request $request): array
    {
        $payload = json_decode((string) $request->input('payload'), true);
        if (! is_array($payload)) {
            throw new BookingException('The booking data could not be read.');
        }

        $v = Validator::make($payload, [
            'payment_type' => ['nullable', 'integer'],
            'reference'    => ['nullable', 'string', 'max:50'],
            'legs'         => ['required', 'array', 'min:1', 'max:2'],
            'legs.*.sched_id' => ['required', 'integer'],
            'legs.*.passengers' => ['present', 'array', 'max:60'],
            'legs.*.passengers.*.key'    => ['required', 'integer'],
            'legs.*.passengers.*.name'   => ['required', 'string', 'max:150'],
            'legs.*.passengers.*.age'    => ['required', 'integer', 'between:0,130'],
            'legs.*.passengers.*.gender' => ['required', 'in:Male,Female'],
            'legs.*.passengers.*.contact' => ['required', 'string', 'max:50'],
            'legs.*.passengers.*.birthdate' => ['nullable', 'date'],
            'legs.*.passengers.*.type'    => ['required', 'string', 'max:50'],
            'legs.*.passengers.*.address' => ['required', 'string', 'max:50'],
            'legs.*.passengers.*.id_no'   => ['nullable', 'string', 'max:150'],
            'legs.*.vehicle'                => ['nullable', 'array'],
            'legs.*.vehicle.sched_id'       => ['required_with:legs.*.vehicle', 'integer'],
            'legs.*.vehicle.brand_id'       => ['required_with:legs.*.vehicle', 'integer'],
            'legs.*.vehicle.model'          => ['required_with:legs.*.vehicle', 'string', 'max:100'],
            'legs.*.vehicle.plate'          => ['required_with:legs.*.vehicle', 'string', 'max:20'],
            'legs.*.vehicle.shipper'        => ['nullable', 'string', 'max:100'],
            'legs.*.vehicle.driver'         => ['required_with:legs.*.vehicle', 'array'],
            'legs.*.vehicle.driver.name'    => ['required_with:legs.*.vehicle', 'string', 'max:150'],
            'legs.*.vehicle.driver.age'     => ['required_with:legs.*.vehicle', 'integer', 'between:0,130'],
            'legs.*.vehicle.driver.address' => ['required_with:legs.*.vehicle', 'string', 'max:50'],
            'legs.*.vehicle.driver.contact' => ['required_with:legs.*.vehicle', 'string', 'max:50'],
            'legs.*.vehicle.driver.sched_id' => ['required_with:legs.*.vehicle', 'integer'],
            'legs.*.vehicle.helpers'        => ['nullable', 'array', 'max:6'],
            'legs.*.vehicle.helpers.*.name'    => ['required', 'string', 'max:150'],
            'legs.*.vehicle.helpers.*.age'     => ['required', 'integer', 'between:0,130'],
            'legs.*.vehicle.helpers.*.address' => ['required', 'string', 'max:50'],
            'legs.*.vehicle.helpers.*.contact' => ['required', 'string', 'max:50'],
            'legs.*.vehicle.helpers.*.sched_id' => ['required', 'integer'],
        ]);
        if ($v->fails()) {
            throw new BookingException($v->errors()->first());
        }

        $fv = Validator::make($request->all(), [
            'pax_files'   => ['nullable', 'array', 'max:60'],
            'pax_files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'veh_file'    => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], ['pax_files.*.max' => 'Each file must be 5 MB or smaller.', 'veh_file.max' => 'Each file must be 5 MB or smaller.',
            'pax_files.*.mimes' => 'Files must be JPG, PNG or PDF.', 'veh_file.mimes' => 'Files must be JPG, PNG or PDF.']);
        if ($fv->fails()) {
            throw new BookingException($fv->errors()->first());
        }

        $paxFiles = $request->file('pax_files', []);
        $vehFile  = $request->file('veh_file');

        // ID rules (same people on every leg, so the first leg is enough)
        $noId = config('booking.no_id_types');
        $fileOnly = config('booking.file_only_types');
        foreach ($payload['legs'][0]['passengers'] as $p) {
            $t = strtoupper($p['type']);
            if (in_array($t, $noId, true)) {
                continue;
            }
            if (! isset($paxFiles[$p['key']])) {
                throw new BookingException($p['name'] . ': upload an ID (' . $p['type'] . ').');
            }
            if (! in_array($t, $fileOnly, true) && trim((string) ($p['id_no'] ?? '')) === '') {
                throw new BookingException($p['name'] . ': enter the ID number (' . $p['type'] . ').');
            }
        }

        $hasVehicle = collect($payload['legs'])->contains(fn ($l) => ! empty($l['vehicle']));
        if ($hasVehicle && ! $vehFile) {
            throw new BookingException('Upload the OR/CR of the vehicle.');
        }

        // every leg must carry the same people / vehicle choice
        foreach ($payload['legs'] as $l) {
            if (empty($l['vehicle']) === $hasVehicle ? false : true) {
                throw new BookingException('Both legs must either carry the vehicle or not.');
            }
        }

        return [$payload, $paxFiles, $vehFile];
    }
}
<?php

namespace App\Http\Controllers;

use App\Services\DataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\Audit;
use Illuminate\Support\Facades\Storage;

class SalesMonitoringController extends Controller
{
    private const OIC_TYPE_ID  = 6;   // IWMS_UserTypes: 6 = OIC
    private const OIC2_TYPE_ID = 7;   // TODO: set to the real OIC2 ID from IWMS_UserTypes

    public function __construct(private DataService $data) {}

    public function index(Request $request): View
    {
        set_time_limit(120);   // the database round trips are slow

        $isOic     = $this->isOic($request);
        $isOic2    = $this->isOic2($request);
        $terminals = $this->terminalsFor($request);
        $routes    = $this->data->getTripLocations();
        $vessels   = $this->data->getVesselNames();

        $f = $request->validate([
            'route_id'    => ['nullable', 'integer'],
            'vessel_id'   => ['nullable', 'integer'],
            'terminal_id' => ['nullable', 'integer'],
            'date_from'   => ['nullable', 'date'],
            'date_to'     => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $routeId = (int) ($f['route_id'] ?? 0);
        if (! $routes->contains('ID', $routeId)) {
            $routeId = (int) ($routes->first()->ID ?? 0);
        }

        $vesselId = (int) ($f['vessel_id'] ?? 0);          // 0 = All Vessel
        if ($vesselId && ! $vessels->contains('ID', $vesselId)) {
            $vesselId = 0;
        }

        $terminalId = $this->resolveTerminal($terminals, (int) ($f['terminal_id'] ?? 0), $isOic);

        $filters = [
            'route_id'    => $routeId,
            'vessel_id'   => $vesselId,
            'terminal_id' => $terminalId,
            'date_from'   => $f['date_from'] ?? now('Asia/Manila')->toDateString(),
            'date_to'     => $f['date_to']   ?? now('Asia/Manila')->toDateString(),
        ];

        $rows = $terminalId
            ? $this->data->getSalesMonitoring($routeId, $vesselId, $terminalId, $filters['date_from'], $filters['date_to'])
            : collect();

        return view('sales-monitoring.index', [
            'filters'   => $filters,
            'routes'    => $routes,
            'vessels'   => $vessels,
            'terminals' => $terminals,
            'isOic'     => $isOic,
            'isOic2'    => $isOic2,
            'rows'      => $rows,
        ]);
    }

    /** JSON for the See Details popup: the saved record if there is one, otherwise the live breakdown. */
    public function details(Request $request): JsonResponse
    {
        set_time_limit(120);

        $f = $request->validate([
            'trip_id'     => ['required', 'integer'],
            'vessel_id'   => ['required', 'integer'],
            'terminal_id' => ['nullable', 'integer'],
            'etd'         => ['required', 'date'],
        ]);

        $terminals  = $this->terminalsFor($request);
        $terminalId = $this->resolveTerminal($terminals, (int) ($f['terminal_id'] ?? 0), $this->isOic($request));

        if (! $terminalId) {
            return response()->json(['saved' => false, 'cash' => 0, 'gcash' => 0, 'paymaya' => 0, 'qrph' => 0, 'advance' => 0, 'other' => 0]);
        }

        $saved = $this->data->getOicTripSale($terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd']);

        if ($saved) {
            return response()->json(['saved' => true] + $saved);
        }

        return response()->json(['saved' => false] + $this->data->getTripPayments(
            (int) $f['trip_id'], (int) $f['vessel_id'], $terminalId, $f['etd']));
    }

    /** Post button: save the trip's breakdown and the surrendered amount into OICTripSales. */
    public function post(Request $request): JsonResponse
    {
        set_time_limit(120);

        if (! $this->isOic($request)) {
            return response()->json(['message' => 'Only OIC users can post trip sales.'], 403);
        }

        $f = $request->validate([
            'trip_id'     => ['required', 'integer'],
            'vessel_id'   => ['required', 'integer'],
            'terminal_id' => ['nullable', 'integer'],
            'etd'         => ['required', 'date'],
            'surrendered' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'remarks'     => ['nullable', 'string', 'max:500'],
            'files'       => ['nullable', 'array', 'max:5'],
            'files.*'     => ['file', 'mimes:pdf,png,jpg,jpeg,gif,webp', 'max:5120'],   // 5 MB, type checked from content
        ]);

        $terminals  = $this->terminalsFor($request);
        $terminalId = $this->resolveTerminal($terminals, (int) ($f['terminal_id'] ?? 0), true);

        if (! $terminalId) {
            return response()->json(['message' => 'No terminal is linked to your account.'], 422);
        }

        if ($this->data->getOicTripSale($terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd'])) {
            return response()->json(['message' => 'This trip was already posted.'], 409);
        }

        $files = $request->file('files', []);

        try {
            $id = $this->data->saveOicTripSale(
                $terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd'],
                (float) $f['surrendered'], $f['remarks'] ?? null, (int) $request->user()->id, $files);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Save failed. Nothing was saved, please try again.'], 500);
        }

        Audit::log('created', "Posted trip sales for terminal #{$terminalId}, trip #{$f['trip_id']}, vessel #{$f['vessel_id']} with " . count($files) . ' file(s).',
            ['OICTripSales', $id], null, ['surrendered' => $f['surrendered'], 'remarks' => $f['remarks'] ?? null]);

        $saved = $this->data->getOicTripSale($terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd']);

        return response()->json(['saved' => true, 'message' => 'Trip sales posted.'] + ($saved ?? []));
    }

    /** "Change Status to Received": OIC2 only, and only for a trip that is still Posted (For Receiving). */
    public function receive(Request $request): JsonResponse
    {
        set_time_limit(120);

        if (! $this->isOic2($request)) {
            return response()->json(['message' => 'Only OIC2 users can receive trip sales.'], 403);
        }

        $f = $request->validate([
            'trip_id'     => ['required', 'integer'],
            'vessel_id'   => ['required', 'integer'],
            'terminal_id' => ['nullable', 'integer'],
            'etd'         => ['required', 'date'],
            'received'    => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'remarks'     => ['nullable', 'string', 'max:500'],
        ]);

        $terminals  = $this->terminalsFor($request);
        $terminalId = $this->resolveTerminal($terminals, (int) ($f['terminal_id'] ?? 0), false);

        if (! $terminalId) {
            return response()->json(['message' => 'No terminal found.'], 422);
        }

        $saved = $this->data->getOicTripSale($terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd']);

        if (! $saved) {
            return response()->json(['message' => 'This trip has not been posted yet.'], 404);
        }
        if (($saved['status'] ?? '') !== 'Posted') {
            return response()->json(['message' => 'This trip is not waiting to be received.'], 409);
        }

        try {
            $this->data->receiveOicTripSale(
                $terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd'],
                (float) $f['received'], $f['remarks'] ?? null, (int) $request->user()->id);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Save failed. Nothing was saved, please try again.'], 500);
        }

        Audit::log('updated', "Received trip sales for terminal #{$terminalId}, trip #{$f['trip_id']}, vessel #{$f['vessel_id']}.",
            ['OICTripSales', $saved['id'] ?? null], ['status' => 'Posted'],
            ['status' => 'Received', 'received' => $f['received'], 'remarks' => $f['remarks'] ?? null]);

        $fresh = $this->data->getOicTripSale($terminalId, (int) $f['trip_id'], (int) $f['vessel_id'], $f['etd']);

        return response()->json(['saved' => true, 'message' => 'Trip sales marked as received.'] + ($fresh ?? []));
    }

    /** Streams one attachment. Only users allowed to see that terminal can open it. */
    public function file(Request $request, int $file)
    {
        $row = $this->data->getOicTripFile($file);
        abort_unless($row, 404);

        // OIC: their own terminal only. Audit / Accounting / admin: any terminal.
        abort_unless($this->terminalsFor($request)->contains('ID', (int) $row->AgentID), 403);

        $disk = Storage::disk('trip_sales');
        $path = $row->RecordID . '/' . $row->StoredName;
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type'           => $row->MimeType,
            'Content-Disposition'    => 'inline; filename="' . addslashes(preg_replace('/[^\x20-\x7E]/', '_', $row->OriginalName)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    private function isOic(Request $request): bool
    {
        return (int) $request->user()->usertype_id === self::OIC_TYPE_ID;
    }

    private function isOic2(Request $request): bool
    {
        return (int) $request->user()->usertype_id === self::OIC2_TYPE_ID;
    }

    /** OIC: only the terminal linked to the account. OIC2 / Audit / Accounting / others: every terminal. */
    private function terminalsFor(Request $request)
    {
        return $this->data->getTerminals()
            ->when($this->isOic($request), fn ($c) => $c->where('ID', (int) $request->user()->agent_group_id))
            ->values();
    }

    /** Enforced on the server: an OIC can never use another terminal, whatever the browser sends. */
    private function resolveTerminal($terminals, int $requested, bool $isOic): int
    {
        if ($isOic || ! $terminals->contains('ID', $requested)) {
            return (int) ($terminals->first()->ID ?? 0);
        }

        return $requested;
    }
}
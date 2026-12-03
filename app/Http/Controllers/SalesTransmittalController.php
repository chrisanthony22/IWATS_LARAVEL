<?php

namespace App\Http\Controllers;

use App\Services\Access;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sales Transmittal.
 * Reads the category list from TransmittalCategory and the transmittals from SaleTransmittal.
 * SaleTransmittal has one row per category line, so one "transmittal" on the page is the group of rows
 * saved together (same terminal, preparer, SavedDateTime and date range).
 *
 * Terminal = users.agent_group_id (AgentGroup.ID) of the signed-in user.
 * Date Inclusive can only clash with transmittals of the SAME terminal, so Abra and Batangas
 * can both use the same dates. OIC 2 (canReceive) can see and receive every terminal's transmittals.
 *
 * Attachments: the file itself goes to storage/app/private/sales-transmittal/{id}/ and its record to
 * SaleTransmittalFile, linked by SaleTransmittalID = the first line's ID (the "id" the page uses).
 * SaleTransmittalFile.Kind tells the sender's files ('transmittal') from the OIC 2's files ('received').
 */
class SalesTransmittalController extends Controller
{
    private const FILE_RULES = [
        'files'   => ['nullable', 'array', 'max:10'],
        'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,gif,webp', 'max:5120'],   // 5 MB each
    ];

    private const FILE_MESSAGES = [
        'files.max'        => 'You can attach up to 10 files.',
        'files.*.mimes'    => 'Only image (JPG, PNG, GIF, WEBP) and PDF files can be attached.',
        'files.*.max'      => 'Each file must be 5 MB or smaller.',
        'files.*.uploaded' => 'A file failed to upload. It may be larger than the server allows.',
    ];

    public function index(Request $request): View
    {
        $tid        = $this->terminalId($request);          // 0 = user has no terminal
        $canReceive = $this->canReceive($request);
        $seeAll     = $canReceive || $tid === 0;            // OIC 2 and terminal-less users (admin, accounting) see every terminal

        $rows = $this->baseQuery()
            ->when(! $seeAll, fn ($q) => $q->where('S.TerminalID', $tid))
            ->orderByDesc('S.SavedDateTime')
            ->orderBy('S.ID')
            ->get();

        $last = $tid
            ? DB::table('SaleTransmittal')->where('TerminalID', $tid)->max('DateInclusiveTo')
            : null;

        return view('sales-transmittal.index', [
            'transmittals'      => $this->withFiles($this->group($rows)->values()->all()),
            'categories'        => DB::table('TransmittalCategory')->where('IsActive', 1)->orderBy('ID')->pluck('Category')->all(),
            'lastDateInclusion' => $last ? $this->day($last) : 'None yet',
            'canReceive'        => $canReceive,
            'myTerminalId'      => $tid,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$tid, $tname] = $this->terminal($request);          // 403 if the user has no terminal

        $data = $request->validate(array_merge([
            'date_from'         => ['required', 'date'],
            'date_to'           => ['required', 'date', 'after_or_equal:date_from'],
            'remarks'           => ['nullable', 'string', 'max:500'],
            'lines'             => ['required', 'array', 'min:1'],
            'lines.*.category'  => ['required', 'string', Rule::exists('TransmittalCategory', 'Category')->where('IsActive', 1)],
            'lines.*.amount'    => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
        ], self::FILE_RULES), self::FILE_MESSAGES);

        // one row per category (add up repeats)
        $lines = [];
        foreach ($data['lines'] as $l) {
            $lines[$l['category']] = round(($lines[$l['category']] ?? 0) + (float) $l['amount'], 2);
        }

        $userId  = $request->user()->id;
        $now     = now()->format('Y-m-d H:i:s');          // same value on every row = how the rows stay grouped
        $from    = Carbon::parse($data['date_from'])->toDateString();
        $to      = Carbon::parse($data['date_to'])->toDateString();
        $uploads = $request->file('files') ?? [];

        // a day already included in a saved transmittal OF THIS TERMINAL cannot be included again
        $clash = DB::table('SaleTransmittal')
            ->where('TerminalID', $tid)
            ->where('DateInclusiveFrom', '<=', $to)
            ->where('DateInclusiveTo', '>=', $from)
            ->orderBy('DateInclusiveFrom')
            ->first(['DateInclusiveFrom', 'DateInclusiveTo']);

        if ($clash) {
            throw ValidationException::withMessages([
                'date_from' => 'Date Inclusive already covers dates in a saved transmittal ('
                    . $this->day($clash->DateInclusiveFrom) . ' to ' . $this->day($clash->DateInclusiveTo) . ').',
            ]);
        }

        $firstId = DB::transaction(function () use ($lines, $data, $userId, $now, $from, $to, $uploads, $tid, $tname) {
            $firstId = null;

            foreach ($lines as $category => $amount) {
                $id = DB::table('SaleTransmittal')->insertGetId([
                    'TransmittalCategory' => $category,
                    'Amount'              => $amount,
                    'TerminalName'        => $tname,
                    'TerminalID'          => $tid,
                    'IsRecieved'          => 0,
                    'SavedDateTime'       => $now,
                    'DateInclusiveFrom'   => $from,
                    'DateInclusiveTo'     => $to,
                    'Remarks'             => $data['remarks'] ?? null,
                    'CreatedBy'           => $userId,
                ]);
                $firstId ??= $id;
            }

            $this->saveFiles($uploads, $firstId, $userId, $now, 'transmittal');

            return $firstId;
        });

        $rows = $this->baseQuery()
            ->where('S.TerminalID', $tid)
            ->where('S.CreatedBy', $userId)
            ->where('S.SavedDateTime', $now)
            ->orderBy('S.ID')
            ->get();

        $transmittal = $this->withFiles($this->group($rows)->values()->all(), $firstId)[0] ?? null;

        return response()->json(['transmittal' => $transmittal], 201);
    }

    /** OIC 2: change a transmittal's status to Received, with the cash received, remarks and files. */
    public function receive(Request $request, int $id): JsonResponse
    {
        abort_unless($this->canReceive($request), 403, "You don't have access to this action.");

        $data = $request->validate(array_merge([
            'cash_received' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'remarks'       => ['nullable', 'string', 'max:500'],
        ], self::FILE_RULES), self::FILE_MESSAGES);

        // any terminal's transmittal can be received by OIC 2
        $first = DB::table('SaleTransmittal')
            ->where('ID', $id)
            ->first();

        abort_unless($first, 404, 'Transmittal not found.');

        $already = ValidationException::withMessages(['status' => 'This transmittal was already received.']);
        if ($first->IsRecieved) {
            throw $already;
        }

        $userId  = $request->user()->id;
        $now     = now()->format('Y-m-d H:i:s');
        $uploads = $request->file('files') ?? [];

        DB::transaction(function () use ($first, $id, $data, $userId, $now, $uploads, $already) {
            // every line of the transmittal becomes Received (only if it is still waiting)
            $changed = $this->groupScope(DB::table('SaleTransmittal'), $first)
                ->where('IsRecieved', 0)
                ->update([
                    'IsRecieved'       => 1,
                    'RecievedBy'       => $userId,
                    'RecievedDatetime' => $now,
                ]);

            if (! $changed) {
                throw $already;
            }

            // the amount and remarks belong to the whole transmittal, so they are kept on its first line only
            DB::table('SaleTransmittal')->where('ID', $id)->update([
                'OIC2CashRecieved' => round((float) $data['cash_received'], 2),
                'OIC2Remarks'      => $data['remarks'] ?? null,
            ]);

            $this->saveFiles($uploads, $id, $userId, $now, 'received');
        });

        $rows = $this->groupScope($this->baseQuery(), $first, 'S.')
            ->orderBy('S.ID')
            ->get();

        return response()->json([
            'transmittal' => $this->withFiles($this->group($rows)->values()->all(), $id)[0] ?? null,
        ]);
    }

    /** Streams an attachment (shown inline, so the page can preview it). */
    public function file(Request $request, int $file)
    {
        $tid    = $this->terminalId($request);
        $seeAll = $this->canReceive($request) || $tid === 0;

        $row = DB::table('SaleTransmittalFile as F')
            ->join('SaleTransmittal as S', 'S.ID', '=', 'F.SaleTransmittalID')
            ->where('F.ID', $file)
            ->when(! $seeAll, fn ($q) => $q->where('S.TerminalID', $tid))
            ->select('F.*')
            ->first();

        abort_unless($row && Storage::exists($row->FilePath), 404);

        return Storage::response($row->FilePath, $row->FileName, [
            'Content-Type' => $row->MimeType ?: 'application/octet-stream',
        ]);
    }

    /* ---------- helpers ---------- */

    /** AgentGroup.ID of the signed-in user's terminal (users.agent_group_id), 0 if none. */
    private function terminalId(Request $request): int
    {
        return (int) ($request->user()->agent_group_id ?? 0);
    }

    /** [terminalId, terminalName] of the signed-in user. 403 when no terminal is assigned. */
    private function terminal(Request $request): array
    {
        $id = $this->terminalId($request);
        abort_if($id <= 0, 403, 'No terminal is assigned to your account.');

        $name = DB::table('AgentGroup')->where('ID', $id)->value('AgentGroupName');

        return [$id, $name ?: ('Terminal #' . $id)];
    }

    /**
     * Who may change a transmittal to Received: only the OIC 2 user type(s) listed in
     * config('iwats.oic2_type_ids') (OIC2_USERTYPE_IDS in .env), who also have Edit access on this module.
     */
    private function canReceive(Request $request): bool
    {
        $user = $request->user();

        return $user !== null
            && in_array((int) ($user->usertype_id ?? 0), config('iwats.oic2_type_ids', []), true)
            && Access::can($user, 'sales-transmittal', 'edit');
    }

    private function baseQuery()
    {
        return DB::table('SaleTransmittal as S')
            ->leftJoin('users as C', 'C.id', '=', 'S.CreatedBy')
            ->leftJoin('users as R', 'R.id', '=', 'S.RecievedBy')
            ->select('S.*', 'C.name as CreatedName', 'R.name as RecievedName');
    }

    /** Limits a query to the rows that were saved together with $first (one transmittal). */
    private function groupScope($query, object $first, string $alias = '')
    {
        return $query
            ->where($alias . 'TerminalID', $first->TerminalID)
            ->where($alias . 'CreatedBy', $first->CreatedBy)
            ->where($alias . 'SavedDateTime', $first->SavedDateTime)
            ->where($alias . 'DateInclusiveFrom', $first->DateInclusiveFrom)
            ->where($alias . 'DateInclusiveTo', $first->DateInclusiveTo);
    }

    private function saveFiles(array $uploads, int $transmittalId, int $userId, string $now, string $kind): void
    {
        foreach ($uploads as $file) {
            $name = Str::limit($file->getClientOriginalName(), 250, '');
            $mime = $file->getMimeType();
            $size = $file->getSize();
            $path = $file->store('sales-transmittal/' . $transmittalId);

            if (! $path) {
                throw new \RuntimeException('Could not store the uploaded file.');
            }

            $row = [
                'SaleTransmittalID' => $transmittalId,
                'FileName'          => $name,
                'FilePath'          => $path,
                'MimeType'          => $mime,
                'FileSize'          => $size,
                'UploadedBy'        => $userId,
                'UploadedDateTime'  => $now,
            ];

            if ($kind !== 'transmittal') {
                $row['Kind'] = $kind;
            }

            DB::table('SaleTransmittalFile')->insert($row);
        }
    }

    private function group(Collection $rows): Collection
    {
        return $rows
            ->groupBy(fn ($r) => implode('|', [$r->TerminalID, $r->CreatedBy, $r->SavedDateTime, $r->DateInclusiveFrom, $r->DateInclusiveTo]))
            ->map(fn (Collection $g) => $this->shape($g));
    }

    /** Turns the rows of one transmittal into the array the page expects. */
    private function shape(Collection $g): array
    {
        $f        = $g->sortBy('ID')->first();      // the first line
        $received = (bool) $f->IsRecieved;

        return [
            'id'               => (int) $f->ID,
            'terminal_id'      => (int) $f->TerminalID,
            'from'             => $f->TerminalName ?: ('Terminal #' . $f->TerminalID),
            'prepared_by'      => $f->CreatedName ?? 'Unknown',
            'date_from'        => $this->day($f->DateInclusiveFrom),
            'date_to'          => $this->day($f->DateInclusiveTo),
            'from_iso'         => $f->DateInclusiveFrom ? Carbon::parse($f->DateInclusiveFrom)->toDateString() : null,
            'to_iso'           => $f->DateInclusiveTo ? Carbon::parse($f->DateInclusiveTo)->toDateString() : null,
            'status'           => $received ? 'Received' : 'For Receiving',
            'received_by'      => $received ? $f->RecievedName : null,
            'received_on'      => $received && $f->RecievedDatetime ? $this->dayTime($f->RecievedDatetime) : null,
            'received_amount'  => $received && $f->OIC2CashRecieved !== null ? (float) $f->OIC2CashRecieved : null,
            'oic2_remarks'     => (string) ($f->OIC2Remarks ?? ''),
            'transaction_date' => $this->dayTime($f->SavedDateTime),
            'remarks'          => (string) ($g->sortBy('ID')->pluck('Remarks')->filter()->first() ?? ''),
            'lines'            => $g->sortBy('ID')->map(fn ($r) => ['category' => $r->TransmittalCategory, 'amount' => (float) $r->Amount])->values()->all(),
            'files'            => [],
            'received_files'   => [],
        ];
    }

    /** Adds each transmittal's saved attachments (name, type and the url the page opens in the preview). */
    private function withFiles(array $items, ?int $onlyId = null): array
    {
        $ids = array_column($items, 'id');

        $query = DB::table('SaleTransmittalFile as F')
            ->whereIn('F.SaleTransmittalID', $ids ?: [0])
            ->select('F.*')
            ->orderBy('F.ID');

        if ($onlyId) {
            $query->where('F.SaleTransmittalID', $onlyId);
        }

        $files = $query->get()->groupBy('SaleTransmittalID');

        $card = fn ($f) => [
            'name' => $f->FileName,
            'type' => str_starts_with((string) $f->MimeType, 'image/') ? 'img' : 'pdf',
            'url'  => route('sales-transmittal.file', $f->ID),
        ];

        foreach ($items as &$t) {
            $all = $files[$t['id']] ?? collect();

            $t['files']          = $all->filter(fn ($f) => ($f->Kind ?? 'transmittal') !== 'received')->map($card)->values()->all();
            $t['received_files'] = $all->filter(fn ($f) => ($f->Kind ?? '') === 'received')->map($card)->values()->all();
        }
        unset($t);

        return $items;
    }

    private function day($v): string     { return $v ? Carbon::parse($v)->format('M d, Y') : ''; }
    private function dayTime($v): string { return $v ? Carbon::parse($v)->format('M d, Y h:i A') : ''; }
}
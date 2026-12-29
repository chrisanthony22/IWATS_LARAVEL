<?php

namespace App\Http\Controllers;

use App\Support\TripSalesParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Developer's Maintenance > Import Trip Sales
 * Upload an .xlsx, preview it, then "Save to DB" fills dbo.OICTripSales.
 * Only user types listed in config('iwats.developer_type_ids') (default: 1 = admin) may use it.
 */
class DeveloperMaintenanceController extends Controller
{
    private const TABLE = 'OICTripSales';
    private const CHUNK = 80;                 // 80 rows x 24 columns stays under SQL Server's 2100 parameter limit

    /** FK columns that may be stored as NULL when the referenced row does not exist. */
    private const NULLABLE_FKS = ['PreparedBy', 'RecievedBy'];

    // ------------------------------------------------------------------ pages

    public function index(Request $request): View
    {
        $this->guard($request);
        $this->cleanOldFiles();

        $token   = (string) $request->query('token', '');
        $payload = $this->load($token);
        $preview = $payload ? $this->analyze($payload['rows']) : null;

        if ($token !== '' && ! $payload) {
            // a token was given but its saved upload is missing or unreadable: say so instead of showing a blank form
            $request->session()->now('lost', 'That upload could not be found or has expired. Please upload the file again.');
        }

        return view('developer-maintenance.trip-sales', [
            'token'   => $payload ? $token : null,
            'payload' => $payload,
            'preview' => $preview,
            'sample'  => $payload ? array_slice($payload['rows'], 0, 15) : [],
            'result'  => session('result'),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->guard($request);

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:20480'],
        ], [
            'file.required'   => 'Choose an Excel (.xlsx) file first.',
            'file.extensions' => 'Only .xlsx files are accepted.',
            'file.max'        => 'The file is larger than 20 MB.',
        ]);

        @set_time_limit(300);

        try {
            $parsed = TripSalesParser::parse($request->file('file')->getRealPath());
        } catch (Throwable $e) {
            return back()->withErrors(['file' => 'Could not read the file: ' . $e->getMessage()]);
        }

        if ($parsed['error']) {
            return back()->withErrors(['file' => $parsed['error']]);
        }
        if (! $parsed['rows']) {
            return back()->withErrors(['file' => 'No valid rows were found in the file.']);
        }

        $token = bin2hex(random_bytes(16));   // 32 hex characters, matches the token check below
        File::ensureDirectoryExists($this->dir());
        $json = json_encode([
            'name'     => $request->file('file')->getClientOriginalName(),
            'user'     => $request->user()->id,
            'total'    => $parsed['total'],
            'rows'     => $parsed['rows'],
            'invalid'  => $parsed['invalid'],
        ], JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false || File::put($this->path($token), $json) === false) {
            return back()->withErrors(['file' => 'The file was read but the preview could not be stored. Check that storage/app is writable.']);
        }

        return redirect()->route('developer.trip-sales.index', ['token' => $token]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->guard($request);

        $data = $request->validate([
            'token'        => ['required', 'regex:/^[a-f0-9]{32}$/'],
            'mode'         => ['required', 'in:skip,overwrite'],
            'null_missing' => ['nullable', 'boolean'],
        ]);

        $payload = $this->load($data['token']);
        if (! $payload) {
            return redirect()->route('developer.trip-sales.index')
                ->withErrors(['file' => 'That upload has expired. Please upload the file again.']);
        }

        @set_time_limit(600);

        $overwrite   = $data['mode'] === 'overwrite';
        $nullMissing = (bool) ($data['null_missing'] ?? false);
        $analysis    = $this->analyze($payload['rows']);

        // Decide what happens to every row.
        $insert  = [];
        $update  = [];
        $skipped = 0;      // already in the table (skip mode)
        $blocked = 0;      // foreign key value does not exist

        foreach ($payload['rows'] as $row) {
            $exists = isset($analysis['existing'][$row['ID']]);

            foreach ($analysis['fk'] as $col => $info) {
                $val = $row[$col] ?? null;
                if ($val !== null && isset($info['missing'][$val])) {
                    if ($nullMissing && in_array($col, self::NULLABLE_FKS, true)) {
                        $row[$col] = null;
                    } else {
                        $blocked++;
                        continue 2;
                    }
                }
            }

            if ($exists) {
                if ($overwrite) {
                    $update[] = $row;
                } else {
                    $skipped++;
                }
            } else {
                $insert[] = $row;
            }
        }

        $identity = $this->hasIdentityId();

        // Use the REAL column types of the table the app is connected to, and stop early with a clear message
        // if the file cannot fit them (for example decimals going into an int column).
        $meta    = $this->columnMeta();
        $problem = $this->checkFit(array_merge($insert, $update), $meta);
        if ($problem) {
            return redirect()->route('developer.trip-sales.index', ['token' => $data['token']])
                ->withErrors(['file' => $problem]);
        }

        try {
            DB::transaction(function () use ($insert, $update, $identity, $meta) {
                if ($identity && $insert) {
                    DB::unprepared('SET IDENTITY_INSERT [dbo].[' . self::TABLE . '] ON');
                }

                try {
                    foreach (array_chunk($insert, self::CHUNK) as $chunk) {
                        $this->insertChunk($chunk, $meta);
                    }
                } finally {
                    if ($identity && $insert) {
                        DB::unprepared('SET IDENTITY_INSERT [dbo].[' . self::TABLE . '] OFF');
                    }
                }

                foreach ($update as $row) {
                    $this->updateRow($row, $meta);
                }
            });
        } catch (Throwable $e) {
            return redirect()->route('developer.trip-sales.index', ['token' => $data['token']])
                ->withErrors(['file' => 'Nothing was saved. The database refused the data: ' . Str::limit($e->getMessage(), 600)]);
        }

        @unlink($this->path($data['token']));

        return redirect()->route('developer.trip-sales.index')->with('result', [
            'file'     => $payload['name'],
            'inserted' => count($insert),
            'updated'  => count($update),
            'skipped'  => $skipped,
            'blocked'  => $blocked,
            'invalid'  => count($payload['invalid']),
        ]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->guard($request);

        $token = (string) $request->input('token', '');
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            @unlink($this->path($token));
        }

        return redirect()->route('developer.trip-sales.index');
    }

    // ---------------------------------------------------------------- helpers

    private function guard(Request $request): void
    {
        abort_unless(
            in_array((int) ($request->user()->usertype_id ?? 0), (array) config('iwats.developer_type_ids', [1]), true),
            403,
            "Developer's Maintenance is restricted."
        );
    }

    /**
     * What is already in the table, and which foreign key values do not exist.
     *
     * @param  array<int,array> $rows
     * @return array{existing: array<int,true>, fk: array<string,array{table:string,missing:array<int,int>,rows:int}>}
     */
    private function analyze(array $rows): array
    {
        $ids      = array_column($rows, 'ID');
        $existing = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table(self::TABLE)->whereIn('ID', $chunk)->pluck('ID') as $id) {
                $existing[(int) $id] = true;
            }
        }

        $fk = [];
        try {
            $defs = DB::select("
                SELECT pc.name AS col, OBJECT_SCHEMA_NAME(fkc.referenced_object_id) AS sch,
                       OBJECT_NAME(fkc.referenced_object_id) AS tbl, rc.name AS refcol
                FROM sys.foreign_key_columns fkc
                JOIN sys.columns pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id
                JOIN sys.columns rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id
                WHERE fkc.parent_object_id = OBJECT_ID('dbo." . self::TABLE . "')");

            foreach ($defs as $d) {
                $col = $d->col;
                if (! in_array($col, ['TripSalesStatusID', 'PreparedBy', 'RecievedBy'], true)) {
                    continue;
                }

                $values = array_values(array_unique(array_filter(array_column($rows, $col), fn ($v) => $v !== null)));
                $found  = [];
                foreach (array_chunk($values, 1000) as $chunk) {
                    foreach (DB::table($d->sch . '.' . $d->tbl)->whereIn($d->refcol, $chunk)->pluck($d->refcol) as $v) {
                        $found[(int) $v] = true;
                    }
                }

                $missing = [];
                foreach ($values as $v) {
                    if (! isset($found[(int) $v])) {
                        $missing[(int) $v] = (int) $v;
                    }
                }

                $affected = 0;
                foreach ($rows as $r) {
                    if ($r[$col] !== null && isset($missing[$r[$col]])) {
                        $affected++;
                    }
                }

                $fk[$col] = ['table' => $d->tbl, 'missing' => $missing, 'rows' => $affected];
            }
        } catch (Throwable $e) {
            $fk = [];   // could not inspect the keys; the database will still enforce them on save
        }

        return ['existing' => $existing, 'fk' => $fk];
    }

    /**
     * Live column types of dbo.OICTripSales, keyed by column name.
     *
     * @return array<string,array{type:string,len:?int,prec:?int,scale:?int}>
     */
    private function columnMeta(): array
    {
        $out = [];
        $rows = DB::select(
            "SELECT COLUMN_NAME AS name, DATA_TYPE AS type, CHARACTER_MAXIMUM_LENGTH AS len,
                    NUMERIC_PRECISION AS prec, NUMERIC_SCALE AS scale
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = 'dbo' AND TABLE_NAME = ?",
            [self::TABLE]
        );
        foreach ($rows as $r) {
            $out[$r->name] = [
                'type'  => strtolower($r->type),
                'len'   => $r->len !== null ? (int) $r->len : null,
                'prec'  => $r->prec !== null ? (int) $r->prec : null,
                'scale' => $r->scale !== null ? (int) $r->scale : null,
            ];
        }

        return $out;
    }

    private function isIntType(string $t): bool
    {
        return in_array($t, ['int', 'bigint', 'smallint', 'tinyint'], true);
    }

    /** Returns a message if the data cannot be stored in the table as it really is, or null when it fits. */
    private function checkFit(array $rows, array $meta): ?string
    {
        if (! $rows) {
            return null;
        }

        $missing = array_values(array_diff(array_keys($rows[0]), array_keys($meta)));
        if ($missing) {
            return 'The table ' . self::TABLE . ' in this database has no column named: ' . implode(', ', $missing)
                . '. Nothing was saved.';
        }

        foreach ($rows[0] as $col => $_) {
            $t = $meta[$col]['type'];
            if (! $this->isIntType($t)) {
                continue;
            }
            foreach ($rows as $r) {
                $v = $r[$col];
                if ($v !== null && (float) $v != floor((float) $v)) {
                    return "Column {$col} is of type {$t} in the database this app is connected to, but the file has "
                        . "decimal values such as {$v} (ID {$r['ID']}). Change the column to decimal(9,2) "
                        . "(ALTER TABLE dbo." . self::TABLE . " ALTER COLUMN {$col} DECIMAL(9,2) NULL) or fix the file. Nothing was saved.";
                }
            }
        }

        return null;
    }

    /** SQL expression that converts one bound value into the column's real type. */
    private function castExpr(array $m): string
    {
        $t = $m['type'];

        return match (true) {
            $this->isIntType($t)                        => "CAST(? AS {$t})",
            in_array($t, ['decimal', 'numeric'], true)  => 'CAST(? AS decimal(' . ($m['prec'] ?? 18) . ',' . ($m['scale'] ?? 0) . '))',
            in_array($t, ['float', 'real'], true)       => "CAST(? AS {$t})",
            in_array($t, ['date', 'datetime', 'datetime2', 'smalldatetime'], true) => "CAST(? AS {$t})",
            in_array($t, ['varchar', 'nvarchar', 'char', 'nchar'], true)
                                                        => 'CAST(? AS nvarchar(' . (($m['len'] ?? -1) > 0 ? $m['len'] : 'max') . '))',
            default                                     => '?',
        };
    }

    /** PHP value to send for a column (strings for decimals and dates, so nothing depends on float formatting). */
    private function bindValue(mixed $v, array $m): mixed
    {
        if ($v === null) {
            return null;
        }

        $t = $m['type'];

        if ($this->isIntType($t)) {
            return (int) $v;
        }
        if (in_array($t, ['decimal', 'numeric'], true)) {
            return number_format((float) $v, $m['scale'] ?? 2, '.', '');
        }
        if (in_array($t, ['datetime', 'datetime2', 'smalldatetime'], true)) {
            return str_replace(' ', 'T', (string) $v);      // ISO 8601, independent of the server language
        }

        return is_float($v) ? (string) $v : $v;
    }

    private function insertChunk(array $rows, array $meta): void
    {
        $cols    = array_keys($rows[0]);
        $oneRow  = '(' . implode(', ', array_map(fn ($c) => $this->castExpr($meta[$c]), $cols)) . ')';
        $sql     = 'INSERT INTO [dbo].[' . self::TABLE . '] (' . implode(', ', array_map(fn ($c) => "[$c]", $cols)) . ') VALUES '
                 . implode(', ', array_fill(0, count($rows), $oneRow));

        $bindings = [];
        foreach ($rows as $r) {
            foreach ($cols as $c) {
                $bindings[] = $this->bindValue($r[$c], $meta[$c]);
            }
        }

        DB::insert($sql, $bindings);
    }

    private function updateRow(array $row, array $meta): void
    {
        $id = $row['ID'];
        unset($row['ID']);

        $sets     = [];
        $bindings = [];
        foreach ($row as $c => $v) {
            $sets[]     = "[$c] = " . $this->castExpr($meta[$c]);
            $bindings[] = $this->bindValue($v, $meta[$c]);
        }
        $bindings[] = (int) $id;

        DB::update('UPDATE [dbo].[' . self::TABLE . '] SET ' . implode(', ', $sets) . ' WHERE [ID] = ?', $bindings);
    }

    private function hasIdentityId(): bool
    {
        try {
            $r = DB::selectOne("SELECT COLUMNPROPERTY(OBJECT_ID('dbo." . self::TABLE . "'), 'ID', 'IsIdentity') AS is_identity");
            return (int) ($r->is_identity ?? 0) === 1;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function dir(): string
    {
        return storage_path('app/dev-import');
    }

    private function path(string $token): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . $token . '.json';
    }

    /** @return array<string,mixed>|null */
    private function load(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token) || ! is_file($this->path($token))) {
            return null;
        }

        $data = json_decode((string) file_get_contents($this->path($token)), true);

        return is_array($data) ? $data : null;
    }

    /** Remove uploads older than one day. */
    private function cleanOldFiles(): void
    {
        if (! is_dir($this->dir())) {
            return;
        }
        foreach (glob($this->dir() . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
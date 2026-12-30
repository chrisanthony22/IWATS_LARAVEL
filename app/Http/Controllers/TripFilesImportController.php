<?php

namespace App\Http\Controllers;

use App\Support\TripFilesInventory;
use App\Support\TripFilesParser;
use App\Support\ZipLite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Throwable;

/**
 * Developer's Maintenance > Import Trip Sales Files
 *
 * 1. Upload the Excel list of files (Id, FileName, MimeType, FileSize, CreatedOn, TripSalesID).
 * 2. Provide the real files: copy the .zip files (or loose files / folders) into the "drop" folder on the server;
 *    every .zip found there is extracted when you press "Upload and preview". A single .zip can still be uploaded here.
 * 3. Review, then "Save to DB": every file found is copied into the trip-sales folder under a new
 *    stored name and a row is added to dbo.OICTripSalesFiles.
 *
 * Only user types listed in config('iwats.developer_type_ids') (default: 1 = admin) may use it.
 */
class TripFilesImportController extends Controller
{
    private const FILES_TABLE = 'OICTripSalesFiles';
    private const TRIP_TABLE  = 'OICTripSales';
    private const CHUNK       = 100;      // 100 rows x 7 columns stays under SQL Server's 2100 parameter limit

    /** Same types the Sales Monitoring upload accepts. */
    private const ALLOWED = [
        'pdf'  => 'application/pdf',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    // ------------------------------------------------------------------ pages

    public function index(Request $request): View
    {
        $this->guard($request);
        $this->cleanOld();

        $token   = (string) $request->query('token', '');
        $payload = $this->load($token);
        $plan    = $payload ? $this->plan($payload['rows'], $token) : null;

        if ($token !== '' && ! $payload) {
            $request->session()->now('lost', 'That upload could not be found or has expired. Please upload the files again.');
        }

        return view('developer-maintenance.trip-files', [
            'token'    => $payload ? $token : null,
            'payload'  => $payload,
            'plan'     => $plan,
            'sample'   => $payload ? array_slice($payload['rows'], 0, 15, true) : [],
            'dropDir'  => $this->dropDir(),
            'targetDir' => $this->targetDir(),
            'result'   => session('result'),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->guard($request);

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:20480'],
            'zip'  => ['nullable', 'file', 'extensions:zip'],
        ], [
            'file.required'   => 'Choose the Excel (.xlsx) list of files first.',
            'file.extensions' => 'The list must be an .xlsx file.',
            'zip.extensions'  => 'The files must be uploaded as a .zip.',
        ]);

        @set_time_limit(1800);
        @ini_set('memory_limit', '512M');

        try {
            $parsed = TripFilesParser::parse($request->file('file')->getRealPath());
        } catch (Throwable $e) {
            return back()->withErrors(['file' => 'Could not read the Excel file: ' . $e->getMessage()]);
        }
        if ($parsed['error']) {
            return back()->withErrors(['file' => $parsed['error']]);
        }
        if (! $parsed['rows']) {
            return back()->withErrors(['file' => 'No valid rows were found in the Excel file.']);
        }

        $token = bin2hex(random_bytes(16));
        File::ensureDirectoryExists($this->uploadsDir($token));

        // 1) optional single zip uploaded through the page  -> uploads/{token}/_upload
        $zipInfo = ['files' => 0, 'skipped' => 0, 'zips' => 0, 'failed' => []];
        if ($request->hasFile('zip')) {
            try {
                $one = $this->extractZip($request->file('zip')->getRealPath(), $this->uploadsDir($token) . DIRECTORY_SEPARATOR . '_upload');
                $zipInfo['files']   += $one['files'];
                $zipInfo['skipped'] += $one['skipped'];
                $zipInfo['zips']++;
            } catch (Throwable $e) {
                File::deleteDirectory($this->uploadsDir($token));
                return back()->withErrors(['zip' => 'Could not read the zip file: ' . $e->getMessage()]);
            }
        }

        // 2) every .zip already sitting in the server drop folder -> uploads/{token}/zips/{n}
        //    (each zip gets its own folder, so equal file names in different zips never overwrite each other)
        $n = 0;
        foreach (glob($this->dropDir() . DIRECTORY_SEPARATOR . '*') ?: [] as $zf) {
            if (! is_file($zf) || strtolower(pathinfo($zf, PATHINFO_EXTENSION)) !== 'zip') {
                continue;
            }
            $n++;
            try {
                $one = $this->extractZip($zf, $this->uploadsDir($token) . DIRECTORY_SEPARATOR . 'zips' . DIRECTORY_SEPARATOR . str_pad((string) $n, 4, '0', STR_PAD_LEFT));
                $zipInfo['files']   += $one['files'];
                $zipInfo['skipped'] += $one['skipped'];
                $zipInfo['zips']++;
            } catch (Throwable $e) {
                $zipInfo['failed'][] = basename($zf) . ' (' . $e->getMessage() . ')';
            }
        }

        $json = json_encode([
            'name'    => $request->file('file')->getClientOriginalName(),
            'user'    => $request->user()->id,
            'total'   => $parsed['total'],
            'rows'    => $parsed['rows'],
            'invalid' => $parsed['invalid'],
            'zip'     => $zipInfo,
        ], JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false || File::put($this->payloadPath($token), $json) === false) {
            return back()->withErrors(['file' => 'The list was read but the preview could not be stored. Check that storage/app is writable.']);
        }

        return redirect()->route('developer.trip-files.index', ['token' => $token]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->guard($request);

        $data = $request->validate([
            'token' => ['required', 'regex:/^[a-f0-9]{32}$/'],
        ]);

        $payload = $this->load($data['token']);
        if (! $payload) {
            return redirect()->route('developer.trip-files.index')
                ->withErrors(['file' => 'That upload has expired. Please upload the list again.']);
        }

        @set_time_limit(1800);

        $plan    = $this->plan($payload['rows'], $data['token']);
        $copied  = [];      // files written to disk, removed again if the database refuses the rows
        $inserts = [];

        try {
            foreach ($payload['rows'] as $i => $row) {
                if (($plan['status'][$i] ?? '') !== 'ok') {
                    continue;
                }

                $ext    = strtolower(pathinfo($row['FileName'], PATHINFO_EXTENSION));
                $stored = bin2hex(random_bytes(16)) . '.' . $ext;
                $dir    = $this->targetDir() . DIRECTORY_SEPARATOR . $row['TripSalesID'];
                File::ensureDirectoryExists($dir);

                $dest = $dir . DIRECTORY_SEPARATOR . $stored;
                if (! @copy($plan['src'][$i], $dest)) {
                    throw new \RuntimeException('Could not copy "' . $row['FileName'] . '" into ' . $dir);
                }
                $copied[] = $dest;

                $inserts[] = [
                    'OICTripSalesID' => $row['TripSalesID'],
                    'OriginalName'   => $row['FileName'],
                    'StoredName'     => $stored,
                    'MimeType'       => self::ALLOWED[$ext],
                    'FileSize'       => (int) filesize($dest),
                    'UploadedBy'     => null,
                    'UploadedOn'     => $row['UploadedOn'] ?? now()->format('Y-m-d\TH:i:s'),
                ];
            }

            DB::transaction(function () use ($inserts) {
                foreach (array_chunk($inserts, self::CHUNK) as $chunk) {
                    DB::table(self::FILES_TABLE)->insert($chunk);
                }
            });
        } catch (Throwable $e) {
            foreach ($copied as $f) {
                @unlink($f);
            }
            return redirect()->route('developer.trip-files.index', ['token' => $data['token']])
                ->withErrors(['file' => 'Nothing was saved. ' . mb_substr($e->getMessage(), 0, 600)]);
        }

        File::deleteDirectory($this->uploadsDir($data['token']));
        @unlink($this->payloadPath($data['token']));

        return redirect()->route('developer.trip-files.index')->with('result', [
            'file'     => $payload['name'],
            'saved'    => count($inserts),
            'counts'   => $plan['counts'],
            'invalid'  => count($payload['invalid']),
        ]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->guard($request);

        $token = (string) $request->input('token', '');
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            File::deleteDirectory($this->uploadsDir($token));
            @unlink($this->payloadPath($token));
        }

        return redirect()->route('developer.trip-files.index');
    }

    // ---------------------------------------------------------------- planning

    /**
     * Decides what will happen to every Excel row.
     * status: ok | exists | missing | no_trip | type
     *
     * @param  array<int,array> $rows
     * @return array{status:array<int,string>, src:array<int,string>, counts:array<string,int>, found:int}
     */
    private function plan(array $rows, string $token): array
    {
        $up    = $this->uploadsDir($token);
        $roots = array_merge(
            [$up . DIRECTORY_SEPARATOR . '_upload'],
            glob($up . DIRECTORY_SEPARATOR . 'zips' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [],
            [$this->dropDir()]
        );
        $inv = new TripFilesInventory($roots);

        // trips that exist
        $trips = [];
        $ids   = array_values(array_unique(array_column($rows, 'TripSalesID')));
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table(self::TRIP_TABLE)->whereIn('ID', $chunk)->pluck('ID') as $id) {
                $trips[(int) $id] = true;
            }
        }

        // files already in the table (same trip, same name, same size)
        $have = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table(self::FILES_TABLE)->whereIn('OICTripSalesID', $chunk)->get(['OICTripSalesID', 'OriginalName', 'FileSize']) as $f) {
                $have[$f->OICTripSalesID . '|' . mb_strtolower($f->OriginalName) . '|' . $f->FileSize] = true;
            }
        }

        $finfo  = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $status = [];
        $src    = [];
        $counts = ['ok' => 0, 'exists' => 0, 'missing' => 0, 'no_trip' => 0, 'type' => 0];

        foreach ($rows as $i => $r) {
            $ext = strtolower(pathinfo($r['FileName'], PATHINFO_EXTENSION));

            if (! isset($trips[$r['TripSalesID']])) {
                $s = 'no_trip';
            } elseif (! isset(self::ALLOWED[$ext])) {
                $s = 'type';
            } elseif (! ($path = $inv->find($r['FileName'], $r['TripSalesID'], $r['OldID']))) {
                $s = 'missing';
            } else {
                $s = 'ok';
                if ($finfo) {
                    $sniffed = finfo_file($finfo, $path);
                    if ($sniffed !== self::ALLOWED[$ext] && ! ($ext === 'jpg' && $sniffed === 'image/jpeg')) {
                        $s = 'type';
                    }
                }
                if ($s === 'ok') {
                    $key = $r['TripSalesID'] . '|' . mb_strtolower($r['FileName']) . '|' . filesize($path);
                    if (isset($have[$key])) {
                        $s = 'exists';
                    } else {
                        $src[$i]   = $path;
                        $have[$key] = true;      // a second identical row in the same list counts as already added
                    }
                }
            }

            $status[$i] = $s;
            $counts[$s]++;
        }

        if ($finfo) {
            finfo_close($finfo);
        }

        return ['status' => $status, 'src' => $src, 'counts' => $counts, 'found' => $inv->count()];
    }

    // ----------------------------------------------------------------- helpers

    private function guard(Request $request): void
    {
        abort_unless(
            in_array((int) ($request->user()->usertype_id ?? 0), (array) config('iwats.developer_type_ids', [1]), true),
            403,
            "Developer's Maintenance is restricted."
        );
    }

    /** Where the app keeps trip sales files. Change with 'trip_files_dir' in config/iwats.php if yours differs. */
    private function targetDir(): string
    {
        return (string) config('iwats.trip_files_dir', storage_path('app/private/trip-sales'));
    }

    private function root(): string
    {
        return storage_path('app/dev-import/trip-files');
    }

    /** Folder you can copy files into (FTP / Plesk File Manager) instead of uploading a zip. */
    private function dropDir(): string
    {
        return $this->root() . DIRECTORY_SEPARATOR . 'drop';
    }

    private function uploadsDir(string $token): string
    {
        return $this->root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $token;
    }

    private function payloadPath(string $token): string
    {
        return $this->root() . DIRECTORY_SEPARATOR . $token . '.json';
    }

    /** @return array<string,mixed>|null */
    private function load(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token) || ! is_file($this->payloadPath($token))) {
            return null;
        }

        $data = json_decode((string) file_get_contents($this->payloadPath($token)), true);

        return is_array($data) ? $data : null;
    }

    /**
     * Extracts a zip into $dest. Unsafe paths ("..", absolute paths, drive letters) and names that
     * Windows cannot store are skipped, so nothing can be written outside $dest.
     *
     * @return array{files:int, skipped:int}
     */
    private function extractZip(string $zipPath, string $dest): array
    {
        $zip   = new ZipLite($zipPath);
        $files = 0;
        $skipped = 0;

        try {
            foreach ($zip->names() as $name) {
                $rel = ltrim(str_replace('\\', '/', $name), '/');

                if ($rel === '' || str_ends_with($rel, '/')) {
                    continue;                                    // a folder entry
                }
                if (str_starts_with($rel, '__MACOSX/') || basename($rel) === '.DS_Store' || basename($rel) === 'Thumbs.db') {
                    continue;
                }
                $parts = explode('/', $rel);
                if (in_array('..', $parts, true) || in_array('.', $parts, true)
                    || preg_match('/^[A-Za-z]:/', $rel) || preg_match('/[<>:"|?*\x00-\x1F]/', $rel)) {
                    $skipped++;
                    continue;
                }

                $content = $zip->getFromName($name);
                if ($content === false) {
                    $skipped++;
                    continue;
                }

                $target = $dest . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                File::ensureDirectoryExists(dirname($target));
                file_put_contents($target, $content);
                $files++;
            }
        } finally {
            $zip->close();
        }

        return ['files' => $files, 'skipped' => $skipped];
    }

    /** Removes uploads older than one day. */
    private function cleanOld(): void
    {
        $up = $this->root() . DIRECTORY_SEPARATOR . 'uploads';
        if (is_dir($up)) {
            foreach (glob($up . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $d) {
                if (filemtime($d) < time() - 86400) {
                    File::deleteDirectory($d);
                }
            }
        }
        foreach (glob($this->root() . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
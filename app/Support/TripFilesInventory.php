<?php

namespace App\Support;

/**
 * Index of the real files that were placed on the server (a drop folder and/or an extracted zip),
 * and the rule that matches a row of the Excel list to one of them. Pure PHP.
 *
 * A row is matched, in this order, to a file named:
 *   {TripSalesID}/{FileName}     (a sub-folder per trip)
 *   {Id}_{FileName}  or  {Id}-{FileName}
 *   {FileName}                   (anywhere in the folder, by name)
 */
class TripFilesInventory
{
    /** @var array<string,string> lower-case relative path => absolute path */
    private array $paths = [];

    /** @var array<string,string> lower-case file name => absolute path (first one wins) */
    private array $byName = [];

    /** @param array<int,string> $roots folders to scan; earlier folders win */
    public function __construct(array $roots)
    {
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $root = rtrim(str_replace('\\', '/', $root), '/');
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if (! $f->isFile()) {
                    continue;
                }
                $abs = str_replace('\\', '/', $f->getPathname());
                $rel = mb_strtolower(ltrim(substr($abs, strlen($root)), '/'));
                $this->paths[$rel] ??= $abs;
                $this->byName[mb_strtolower($f->getFilename())] ??= $abs;
            }
        }
    }

    public function count(): int
    {
        return count($this->paths);
    }

    public function find(string $fileName, int $tripId, ?int $oldId): ?string
    {
        $n = mb_strtolower($fileName);

        $candidates = ["$tripId/$n"];
        if ($oldId !== null) {
            $candidates[] = "{$oldId}_$n";
            $candidates[] = "{$oldId}-$n";
        }
        $candidates[] = $n;

        foreach ($candidates as $c) {
            if (isset($this->paths[$c])) {
                return $this->paths[$c];
            }
        }

        return $this->byName[$n] ?? null;
    }
}
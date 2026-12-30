<?php

namespace App\Support;

use RuntimeException;

/**
 * Minimal read-only ZIP reader (stored and deflate entries) for servers where PHP's
 * "zip" extension is not enabled. Only what .xlsx files need: open, getFromName, close.
 */
class ZipLite
{
    /** @var resource|null */
    private $fh;

    /** @var array<string, array{method:int, csize:int, usize:int, offset:int}> */
    private array $entries = [];

    public function __construct(string $path)
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }
        $this->fh = $fh;

        $size = filesize($path);
        $len  = (int) min($size, 65557);
        fseek($fh, $size - $len);
        $tail = (string) fread($fh, $len);

        $pos = strrpos($tail, "PK\x05\x06");
        if ($pos === false || strlen($tail) < $pos + 22) {
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }

        $end = unpack('vdisk/vcddisk/vdiskentries/ventries/Vcdsize/Vcdoffset/vcomment', substr($tail, $pos + 4, 18));
        if ($end['cdoffset'] === 0xFFFFFFFF) {
            throw new RuntimeException('ZIP64 files are not supported.');
        }

        fseek($fh, $end['cdoffset']);
        $cd = (string) fread($fh, $end['cdsize']);

        $p = 0;
        for ($i = 0; $i < $end['entries']; $i++) {
            if (substr($cd, $p, 4) !== "PK\x01\x02") {
                break;
            }
            $h = unpack(
                'vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/vxlen/vclen/vdisk/vint/Vext/Voffset',
                substr($cd, $p + 4, 42)
            );
            $name = substr($cd, $p + 46, $h['nlen']);
            $this->entries[$name] = [
                'method' => $h['method'],
                'csize'  => $h['csize'],
                'usize'  => $h['usize'],
                'offset' => $h['offset'],
            ];
            $p += 46 + $h['nlen'] + $h['xlen'] + $h['clen'];
        }

        if (! $this->entries) {
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }
    }

    /** @return string|false */
    public function getFromName(string $name)
    {
        $e = $this->entries[$name] ?? null;
        if (! $e || ! $this->fh) {
            return false;
        }

        fseek($this->fh, $e['offset']);
        $local = (string) fread($this->fh, 30);
        if (strlen($local) < 30 || substr($local, 0, 4) !== "PK\x03\x04") {
            return false;
        }

        $l = unpack('vnlen/vxlen', substr($local, 26, 4));
        fseek($this->fh, $e['offset'] + 30 + $l['nlen'] + $l['xlen']);
        $data = $e['csize'] > 0 ? (string) fread($this->fh, $e['csize']) : '';

        return match ($e['method']) {
            0       => $data,
            8       => $e['csize'] === 0 ? '' : gzinflate($data),
            default => false,
        };
    }

    /** @return array<int,string> every entry name in the archive (folders end with "/") */
    public function names(): array
    {
        return array_keys($this->entries);
    }

    public function close(): void
    {
        if ($this->fh) {
            fclose($this->fh);
            $this->fh = null;
        }
    }
}
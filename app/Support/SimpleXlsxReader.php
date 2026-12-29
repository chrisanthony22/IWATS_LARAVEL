<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Small streaming .xlsx reader that needs no Composer package (only PHP's zip, xmlreader
 * and simplexml extensions, which Laravel hosts normally have).
 *
 * Reads the FIRST sheet of the workbook and yields one dense array of cell values per
 * non-empty row, keyed by the Excel row number:  [ 2 => ['a', 12.5, null, ...], ... ]
 * Numbers come back as int/float, text as string, empty cells as null.
 */
class SimpleXlsxReader
{
    /** @return \Generator<int, array<int, mixed>> */
    public static function rows(string $path): \Generator
    {
        $zip = self::openZip($path);

        try {
            $sheetPath = self::firstSheetPath($zip);
            $shared    = self::sharedStrings($zip);

            // XMLReader needs a real stream; extract just that sheet to a temp file.
            $xml = $zip->getFromName($sheetPath);
            if ($xml === false) {
                throw new RuntimeException('Could not read the first worksheet.');
            }
        } finally {
            $zip->close();
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $xml);
        unset($xml);

        $x = new XMLReader();
        if (! $x->open($tmp)) {
            @unlink($tmp);
            throw new RuntimeException('Could not open the worksheet XML.');
        }

        try {
            $rowNo = 0;
            $cells = [];

            while ($x->read()) {
                if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'row') {
                    $rowNo = (int) $x->getAttribute('r') ?: $rowNo + 1;
                    $cells = [];
                    if ($x->isEmptyElement) {
                        continue;
                    }
                } elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'c') {
                    $ref  = (string) $x->getAttribute('r');
                    $type = (string) $x->getAttribute('t');
                    $col  = self::colIndex($ref, count($cells));
                    $val  = null;

                    if (! $x->isEmptyElement) {
                        $depth  = $x->depth;
                        $v      = null;
                        $inline = '';
                        while ($x->read()) {
                            if ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'c' && $x->depth === $depth) {
                                break;
                            }
                            if ($x->nodeType === XMLReader::ELEMENT) {
                                if ($x->localName === 'v') {
                                    $v = $x->readString();
                                } elseif ($x->localName === 't') {
                                    $inline .= $x->readString();
                                }
                            }
                        }

                        $val = match ($type) {
                            's'         => $v !== null ? ($shared[(int) $v] ?? null) : null,
                            'inlineStr' => $inline,
                            'str'       => $v,
                            'b'         => $v === null ? null : ($v === '1'),
                            'e'         => null,
                            default     => ($v === null || $v === '') ? null : (is_numeric($v) ? $v + 0 : $v),
                        };
                    }

                    $cells[$col] = $val;
                } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'row') {
                    if ($cells) {
                        $max   = max(array_keys($cells));
                        $dense = array_fill(0, $max + 1, null);
                        foreach ($cells as $i => $c) {
                            $dense[$i] = $c;
                        }
                        if (array_filter($dense, fn ($c) => $c !== null && $c !== '')) {
                            yield $rowNo => $dense;
                        }
                    }
                    $cells = [];
                }
            }
        } finally {
            $x->close();
            @unlink($tmp);
        }
    }

    /** Set to true in tests to force the built-in reader even when PHP's zip extension exists. */
    public static bool $forceLite = false;

    /** Uses PHP's zip extension when it is enabled, otherwise the built-in ZipLite reader. */
    private static function openZip(string $path): object
    {
        if (! self::$forceLite && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                throw new RuntimeException('The file is not a valid .xlsx workbook.');
            }
            return $zip;
        }

        return new ZipLite($path);
    }

    /** "AB12" -> 27 (zero based). Falls back to the next free column when there is no ref. */
    private static function colIndex(string $ref, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return $fallback;
        }
        $n = 0;
        foreach (str_split(strtoupper($m[1])) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n - 1;
    }

    private static function firstSheetPath(object $zip): string
    {
        $wb   = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb === false || $rels === false) {
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }

        $wbXml = simplexml_load_string($wb);
        $wbXml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $wbXml->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $first = $wbXml->xpath('//m:sheets/m:sheet[1]');
        if (! $first) {
            throw new RuntimeException('The workbook has no sheets.');
        }
        $rid = (string) $first[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

        $relXml = simplexml_load_string($rels);
        foreach ($relXml->Relationship as $rel) {
            if ((string) $rel['Id'] === $rid) {
                $target = (string) $rel['Target'];
                return ltrim(str_starts_with($target, '/') ? $target : 'xl/' . $target, '/');
            }
        }

        throw new RuntimeException('Could not locate the first worksheet.');
    }

    /** @return array<int, string> */
    private static function sharedStrings(object $zip): array
    {
        $raw = $zip->getFromName('xl/sharedStrings.xml');
        if ($raw === false) {
            return [];
        }

        $xml = simplexml_load_string($raw);
        $out = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $out[] = (string) $si->t;
                continue;
            }
            $text = '';
            foreach ($si->r as $run) {   // rich text runs (phonetic <rPh> is ignored)
                $text .= (string) $run->t;
            }
            $out[] = $text;
        }

        return $out;
    }
}
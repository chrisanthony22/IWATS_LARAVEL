<?php

namespace App\Support;

/**
 * Reads the "trip sales files" .xlsx exported from OutSystems:
 *   Id, FileName, MimeType, FileSize, CreatedOn, TripSalesID
 * Pure PHP (no database or framework calls).
 */
class TripFilesParser
{
    /** key => accepted header names (lower-case letters and digits only) */
    private const HEADERS = [
        'OldID'       => ['id', 'fileid', 'oldid', 'oldfileid'],
        'FileName'    => ['filename', 'originalname', 'name'],
        'MimeType'    => ['mimetype', 'contenttype', 'mime'],
        'FileSize'    => ['filesize', 'size', 'bytes'],
        'UploadedOn'  => ['createdon', 'uploadedon', 'createddate', 'uploadeddate'],
        'TripSalesID' => ['tripsalesid', 'oictripsalesid', 'tripsaleid'],
    ];

    private const REQUIRED = ['FileName', 'TripSalesID'];

    /**
     * @return array{rows: array<int,array>, invalid: array<int,array{line:int,errors:array<int,string>}>, total:int, error:?string}
     */
    public static function parse(string $path): array
    {
        $map = null;
        $rows = [];
        $invalid = [];
        $total = 0;
        $seenOld = [];

        foreach (SimpleXlsxReader::rows($path) as $line => $cells) {
            if ($map === null) {
                $map = self::headerMap($cells);
                $missing = array_values(array_diff(self::REQUIRED, array_values($map)));
                if ($missing) {
                    return ['rows' => [], 'invalid' => [], 'total' => 0,
                        'error' => 'Missing column(s) in row 1: ' . implode(', ', $missing)
                            . '. Expected: Id, FileName, MimeType, FileSize, CreatedOn, TripSalesID.'];
                }
                continue;
            }

            $total++;
            $raw = [];
            foreach ($map as $i => $col) {
                $raw[$col] = $cells[$i] ?? null;
            }

            [$row, $errors] = self::normalize($raw);

            if ($row !== null && $row['OldID'] !== null) {
                if (isset($seenOld[$row['OldID']])) {
                    $errors[] = 'Duplicate file Id ' . $row['OldID'] . ' (first seen on row ' . $seenOld[$row['OldID']] . ').';
                }
            }

            if ($errors) {
                $invalid[] = ['line' => $line, 'errors' => $errors];
                continue;
            }

            if ($row['OldID'] !== null) {
                $seenOld[$row['OldID']] = $line;
            }
            $rows[] = $row;
        }

        if ($map === null) {
            return ['rows' => [], 'invalid' => [], 'total' => 0, 'error' => 'The sheet is empty.'];
        }

        return ['rows' => $rows, 'invalid' => $invalid, 'total' => $total, 'error' => null];
    }

    private static function headerMap(array $header): array
    {
        $lookup = [];
        foreach (self::HEADERS as $col => $names) {
            foreach ($names as $n) {
                $lookup[$n] = $col;
            }
        }

        $map = [];
        foreach ($header as $i => $h) {
            $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $h));
            if ($key === '' && $i === 0) {
                $map[$i] = 'OldID';
            } elseif (isset($lookup[$key]) && ! in_array($lookup[$key], $map, true)) {
                $map[$i] = $lookup[$key];
            }
        }

        return $map;
    }

    /** @return array{0:?array,1:array<int,string>} */
    private static function normalize(array $raw): array
    {
        $errors = [];
        $out = [];

        foreach (['OldID', 'TripSalesID', 'FileSize'] as $col) {
            $v = $raw[$col] ?? null;
            $v = is_string($v) ? trim($v) : $v;
            if ($v === null || $v === '') {
                $out[$col] = null;
            } elseif (is_numeric($v) && (float) $v == (int) $v) {
                $out[$col] = (int) $v;
            } else {
                $errors[] = "$col must be a whole number (got \"$v\").";
                $out[$col] = null;
            }
        }
        if ($out['TripSalesID'] === null || $out['TripSalesID'] <= 0) {
            $errors[] = 'TripSalesID is required.';
        }

        $name = $raw['FileName'] ?? null;
        $name = is_string($name) ? trim($name) : ($name === null ? null : (string) $name);
        if ($name === null || $name === '') {
            $errors[] = 'FileName is required.';
            $name = '';
        }
        // never keep folder parts or control characters from the sheet
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('\\', '/', $name)));
        $name = basename($name);
        if (mb_strlen($name) > 255) {
            $errors[] = 'FileName is longer than 255 characters.';
        }
        $out['FileName'] = $name;

        $mime = $raw['MimeType'] ?? null;
        $mime = is_string($mime) ? trim($mime) : null;
        $out['MimeType'] = ($mime === null || $mime === '') ? null : mb_substr($mime, 0, 100);

        $out['UploadedOn'] = null;
        $on = $raw['UploadedOn'] ?? null;
        if ($on !== null && $on !== '') {
            $out['UploadedOn'] = self::date($on);
            if ($out['UploadedOn'] === null) {
                $errors[] = 'CreatedOn is not a valid date.';
            }
        }

        return [$errors ? null : $out, array_values(array_unique($errors))];
    }

    /** Returns "YYYY-MM-DDTHH:MM:SS" exactly as written (no time zone change). */
    private static function date(mixed $v): ?string
    {
        if (is_numeric($v)) {
            $n = (float) $v;
            if ($n < 1 || $n > 2958465) {
                return null;
            }
            $days = (int) floor($n);
            $secs = (int) round(($n - $days) * 86400);
            return (new \DateTimeImmutable('1899-12-30 00:00:00'))->modify("+$days days +$secs seconds")->format('Y-m-d\TH:i:s');
        }

        $s = (string) $v;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?)?/', $s, $m)) {
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }
            return sprintf('%s-%s-%sT%02d:%02d:%02d', $m[1], $m[2], $m[3], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
        }

        $ts = strtotime($s);
        return $ts === false ? null : date('Y-m-d\TH:i:s', $ts);
    }
}
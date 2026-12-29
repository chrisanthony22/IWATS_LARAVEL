<?php

namespace App\Support;

/**
 * Reads a Trip Sales .xlsx and turns every row into a clean array that matches the
 * dbo.OICTripSales columns. Pure PHP: no database and no framework calls, so it can be
 * tested on its own.
 */
class TripSalesParser
{
    /** DB column => accepted header names (compared lower-case, letters and digits only). */
    private const HEADERS = [
        'ID'                    => ['id'],
        'AgentID'               => ['agentid'],
        'CashSales'             => ['cashsales'],
        'Gcash'                 => ['gcash'],
        'PayMaya'               => ['paymaya'],
        'QRPH'                  => ['qrph'],
        'AdvanceBook'           => ['advancebook'],
        'AmountSurrendered'     => ['amountsurrendered'],
        'CashVariance'          => ['cashvariance'],
        'ETD'                   => ['etd'],
        'TripDate'              => ['tripdate'],
        'TripLocation'          => ['triplocation'],
        'TripID'                => ['tripid'],
        'VesselID'              => ['vesselid'],
        'VesselName'            => ['vesselname'],
        'TripSalesStatusID'     => ['tripsalesstatusid'],
        'PreparedBy'            => ['preparedby'],
        'CreatedOn'             => ['createdon'],
        'Remarks'               => ['remarks'],
        'TerminalName'          => ['terminalname'],
        'DateRecieved'          => ['daterecieved', 'datereceived'],
        'OIC2TotalCashRecieved' => ['oic2totalcashrecieved', 'oic2totalcashreceived'],
        'RecievedBy'            => ['recievedby', 'receivedby'],
        'OIC2Remarks'           => ['oic2remarks'],
    ];

    /** Columns the file must have (everything else may be missing and becomes NULL). */
    private const REQUIRED = ['ID', 'AgentID', 'ETD', 'TripDate', 'TripID', 'VesselID', 'TripSalesStatusID', 'CreatedOn'];

    private const INTS     = ['ID', 'AgentID', 'TripID', 'VesselID', 'TripSalesStatusID', 'PreparedBy', 'RecievedBy'];
    private const MONEY    = ['CashSales', 'Gcash', 'PayMaya', 'QRPH', 'AdvanceBook', 'AmountSurrendered', 'CashVariance', 'OIC2TotalCashRecieved'];
    private const MAXLEN   = ['ETD' => 100, 'TripLocation' => 500, 'VesselName' => 200, 'TerminalName' => 500, 'Remarks' => 500, 'OIC2Remarks' => 500];

    /** Columns where 0 in the file means "nobody" and must be stored as NULL (they are foreign keys). */
    private const ZERO_IS_NULL = ['PreparedBy', 'RecievedBy'];

    /**
     * @return array{rows: array<int,array>, invalid: array<int,array{line:int,errors:array<int,string>}>, total:int, error:?string}
     */
    public static function parse(string $path): array
    {
        $map     = null;   // column index => DB column
        $rows    = [];
        $invalid = [];
        $total   = 0;
        $seen    = [];

        foreach (SimpleXlsxReader::rows($path) as $line => $cells) {
            if ($map === null) {
                $map = self::headerMap($cells);
                $missing = array_values(array_diff(self::REQUIRED, array_values($map)));
                if ($missing) {
                    return ['rows' => [], 'invalid' => [], 'total' => 0,
                        'error' => 'Missing column(s) in row 1: ' . implode(', ', $missing)
                            . '. The first column (the ID) may have an empty header.'];
                }
                continue;
            }

            $total++;
            $raw = [];
            foreach ($map as $i => $col) {
                $raw[$col] = $cells[$i] ?? null;
            }

            [$row, $errors] = self::normalize($raw);

            if ($row !== null && isset($seen[$row['ID']])) {
                $errors[] = 'Duplicate ID ' . $row['ID'] . ' (first seen on row ' . $seen[$row['ID']] . ').';
            }

            if ($errors) {
                $invalid[] = ['line' => $line, 'errors' => $errors];
                continue;
            }

            $seen[$row['ID']] = $line;
            $rows[] = $row;
        }

        if ($map === null) {
            return ['rows' => [], 'invalid' => [], 'total' => 0, 'error' => 'The sheet is empty.'];
        }

        return ['rows' => $rows, 'invalid' => $invalid, 'total' => $total, 'error' => null];
    }

    /** @param array<int,mixed> $header */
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
                $map[$i] = 'ID';                       // the ID column has no header in your file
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
        $out    = [];

        foreach (self::HEADERS as $col => $_) {
            $v = $raw[$col] ?? null;
            if (is_string($v)) {
                $v = trim($v);
                if ($v === '') {
                    $v = null;
                }
            }

            if (in_array($col, self::INTS, true)) {
                if ($v === null) {
                    $out[$col] = null;
                } elseif (is_numeric($v) && (float) $v == (int) $v) {
                    $out[$col] = (int) $v;
                } else {
                    $errors[] = "$col must be a whole number (got \"$v\").";
                    $out[$col] = null;
                }
                if (in_array($col, self::ZERO_IS_NULL, true) && $out[$col] === 0) {
                    $out[$col] = null;
                }
            } elseif (in_array($col, self::MONEY, true)) {
                if ($v === null) {
                    $out[$col] = null;
                } elseif (is_numeric($v)) {
                    $n = round((float) $v, 2);
                    if (abs($n) >= 10000000) {
                        $errors[] = "$col is too large for decimal(9,2) ($n).";
                    }
                    $out[$col] = $n;
                } else {
                    $errors[] = "$col must be a number (got \"$v\").";
                    $out[$col] = null;
                }
            } elseif ($col === 'TripDate') {
                $out[$col] = $v === null ? null : self::date($v, false);
                if ($out[$col] === null) {
                    $errors[] = 'TripDate is missing or not a valid date.';
                }
            } elseif ($col === 'CreatedOn') {
                $out[$col] = $v === null ? null : self::date($v, true);
                if ($out[$col] === null) {
                    $errors[] = 'CreatedOn is missing or not a valid date.';
                }
            } elseif ($col === 'DateRecieved') {
                $out[$col] = $v === null ? null : self::date($v, true);
                if ($v !== null && $out[$col] === null) {
                    $errors[] = 'DateRecieved is not a valid date.';
                }
            } elseif ($col === 'ETD') {
                $out[$col] = is_numeric($v) ? self::serial((float) $v)?->format('m/d/Y g:i A') : ($v === null ? null : (string) $v);
                if ($out[$col] === null) {
                    $errors[] = 'ETD is missing.';
                }
            } else {
                $out[$col] = $v === null ? null : (string) $v;
            }

            if (isset(self::MAXLEN[$col]) && is_string($out[$col]) && mb_strlen($out[$col]) > self::MAXLEN[$col]) {
                $errors[] = "$col is longer than " . self::MAXLEN[$col] . ' characters.';
            }
        }

        foreach (['ID', 'AgentID', 'TripID', 'VesselID', 'TripSalesStatusID'] as $must) {
            if ($out[$must] === null) {
                $errors[] = "$must is required.";
            }
        }

        return [$errors ? null : $out, array_values(array_unique($errors))];
    }

    /** Text such as 2025-01-18, 2025-01-18T00:01:09Z or 01/18/2025, or an Excel serial number. */
    private static function date(mixed $v, bool $withTime): ?string
    {
        if (is_numeric($v)) {
            $d = self::serial((float) $v);
            return $d?->format($withTime ? 'Y-m-d H:i:s' : 'Y-m-d');
        }

        $s = (string) $v;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?)?/', $s, $m)) {
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }
            $date = "$m[1]-$m[2]-$m[3]";
            return $withTime ? $date . sprintf(' %02d:%02d:%02d', $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0) : $date;
        }

        $ts = strtotime($s);
        return $ts === false ? null : date($withTime ? 'Y-m-d H:i:s' : 'Y-m-d', $ts);
    }

    private static function serial(float $n): ?\DateTimeImmutable
    {
        if ($n < 1 || $n > 2958465) {
            return null;
        }
        $days = (int) floor($n);
        $secs = (int) round(($n - $days) * 86400);

        return (new \DateTimeImmutable('1899-12-30 00:00:00'))->modify("+$days days +$secs seconds");
    }
}
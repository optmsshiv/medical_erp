<?php
/**
 * core/Fy.php — ONE definition of the financial year for the whole tenant app.
 *
 * WHY THIS FILE EXISTS
 *   api/v1/wholesale.php has owned fyLabel() since R106: the invoice number INV-26-0124 is
 *   built from it, and it reads the store's own `fy_start` setting (Settings > Store Settings >
 *   Financial year start) with April as the default. The top-bar calendar chip has to show the
 *   SAME year the invoices are numbered with, or a store that moved its FY to March would read
 *   "2026-27" in the header while its bills say INV-27-…. Two implementations of one rule is
 *   exactly the bug class fixed in R107 (the GSTIN had two front doors). So the rule lives here
 *   once; tools/sttest section L asserts, for all twelve possible fy_start values, that this
 *   file and wholesale.php's shipped fyLabel() print byte-identical labels.
 *
 * DEPLOYMENT
 *   Nothing requires wholesale.php to change in this round — it is the billing path and is left
 *   untouched on purpose. When it is next edited, delete its local fyLabel() and require this
 *   file; until then the equality test is what keeps the pair honest.
 *
 *   Upload to: <app root>/core/Fy.php    (needs nothing else; PHP 7.4+)
 */
final class Fy
{
    /** The month names Settings writes into settings.fy_start / fy_end. */
    private const MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
        'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
        'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
    ];

    /* Memoised per request — this now runs on every top-bar refresh. Same approach as
       wholesale.php::fyLabel(), so one SELECT per request at most. */
    private static $startMonth = null;
    private static $endMonth = null;

    private static function setting(PDO $pdo, $key, $default)
    {
        try {
            $st = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :k');
            $st->execute(['k' => $key]);
            $v = strtolower(trim((string) $st->fetchColumn()));
            return isset(self::MONTHS[$v]) ? self::MONTHS[$v] : $default;
        } catch (Throwable $e) {
            /* A tenant with no settings table keeps the national default, exactly as R106 did. */
            return $default;
        }
    }

    /** 1-12 — the month the store's year begins in. April unless fy_start says otherwise. */
    public static function startMonth(PDO $pdo = null)
    {
        if ($pdo === null) { return 4; }        // no handle: national default, not memoised
        if (self::$startMonth === null) {
            self::$startMonth = self::setting($pdo, 'fy_start', 4);
        }
        return self::$startMonth;
    }

    /** 1-12 — normally the month before the start. fy_end is display, never load-bearing. */
    public static function endMonth(PDO $pdo = null)
    {
        if ($pdo === null) { $sm = 4; return $sm === 1 ? 12 : $sm - 1; }
        if (self::$endMonth === null) {
            $sm = self::startMonth($pdo);
            self::$endMonth = self::setting($pdo, 'fy_end', $sm === 1 ? 12 : $sm - 1);
        }
        return self::$endMonth;
    }

    /**
     * Everything the calendar chip and the activity page need, in one call.
     * $at: null/'' = now, or a timestamp / 'YYYY-MM-DD'.
     */
    public static function info(PDO $pdo = null, $at = '')
    {
        $sm = self::startMonth($pdo);
        $em = self::endMonth($pdo);
        $ts = ($at === '' || $at === null) ? time()
            : (is_int($at) ? $at : (strtotime((string) $at) ?: time()));
        $m = (int) date('n', $ts);
        $y = (int) date('Y', $ts);

        // The FY that contains $ts: starts in month $sm of startYear, ends in month $em.
        if ($m >= $sm) { $startYear = $y; } else { $startYear = $y - 1; }
        $endYear = $startYear + 1;

        $fromTs = mktime(0, 0, 0, $sm, 1, $startYear);
        $endCalYear = ($em >= $sm) ? $startYear : $endYear;      // Jan-Mar ends inside endYear
        $toTs = mktime(23, 59, 59, $em + 1, 0, $endCalYear);      // day 0 of next month = its last day

        $names = array_flip(self::MONTHS);
        $pos = ((($m - $sm) % 12) + 12) % 12;                     // 0 = first month of the FY

        return [
            'label' => $startYear . '-' . substr((string) $endYear, -2),
            'startYear' => $startYear,
            'endYear' => $endYear,
            'from' => date('Y-m-d', $fromTs),
            'to' => date('Y-m-d', $toTs),
            'quarter' => 'Q' . (intdiv($pos, 3) + 1),
            'quarterNo' => intdiv($pos, 3) + 1,
            'month' => $m,
            'monthName' => $names[$m],
            'startMonthName' => $names[$sm],
            'endMonthName' => $names[$em],
            'daysLeft' => (int) floor(($toTs - $ts) / 86400),
            'yearProgress' => round(min(1, max(0, ($ts - $fromTs) / max(1, $toTs - $fromTs))), 4),
        ];
    }

    /** Byte-identical to api/v1/wholesale.php::fyLabel(). */
    public static function label(PDO $pdo = null)
    {
        $i = self::info($pdo);
        return $i['startYear'] . '-' . substr((string) $i['endYear'], -2);
    }
}

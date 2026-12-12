<?php
/**
 * Ledger — how account-level payments settle bills. Pure PHP: no DB access,
 * no session, nothing that can hard-fail a tenant on a missing table.
 *
 * Two disjoint books hold a supplier's money:
 *   purchases.amount_paid / balance_due  — what the bill settled at the counter
 *   the payments table                   — account-level payments (Suppliers >
 *                                          Profile "Make Payment", the Supplier
 *                                          Dues ledger, the Payments page).
 * api/v1/payments.php is the ONLY writer of the payments table, and bill-level
 * collections are never mirrored into it, so the two books add up — they do not
 * overlap.
 *
 * An account payment settles the ACCOUNT, never a bill row: nothing here is
 * written to the database. The receipts are apportioned onto bills oldest-first
 * at READ time. That is deliberate — the allocation is derived, so editing or
 * deleting a payment instantly reopens the right bill, and no trigger has to be
 * kept in sync.
 */

if (!class_exists('Ledger')) {
    class Ledger
    {
        /**
         * Apportion account receipts onto bills, oldest bill first.
         *
         * @param array  $bills    rows carrying id, $partyKey, $dateKey, amount_paid, balance_due
         * @param array  $pool     [partyId => rupees received at account level]
         * @param string $partyKey the row column holding the party id
         * @param string $dateKey  the row column used for oldest-first ordering
         * @return array the rows, with these fields added:
         *               bill_amount_paid / bill_balance_due (untouched originals),
         *               paid_by_account (this bill's share of the receipts),
         *               and amount_paid / balance_due rewritten to the EFFECTIVE
         *               figures a human should see on the bill.
         */
        public static function settleBills(array $bills, array $pool, string $partyKey = 'supplier_id', string $dateKey = 'invoice_date'): array
        {
            if (!$pool) {
                foreach ($bills as $i => $row) {
                    $bills[$i]['bill_amount_paid'] = round((float) ($row['amount_paid'] ?? 0), 2);
                    $bills[$i]['bill_balance_due'] = round((float) ($row['balance_due'] ?? 0), 2);
                    $bills[$i]['paid_by_account'] = 0.0;
                }
                return $bills;
            }

            $groups = [];
            foreach ($bills as $i => $row) {
                $groups[(int) ($row[$partyKey] ?? 0)][] = $i;
            }

            foreach ($groups as $partyId => $idx) {
                $left = round((float) ($pool[$partyId] ?? 0), 2);
                usort($idx, function (int $a, int $b) use ($bills, $dateKey): int {
                    $da = substr((string) ($bills[$a][$dateKey] ?? ''), 0, 10);
                    $db = substr((string) ($bills[$b][$dateKey] ?? ''), 0, 10);
                    if ($da === $db) {
                        return (int) ($bills[$a]['id'] ?? 0) <=> (int) ($bills[$b]['id'] ?? 0);
                    }
                    if ($da === '') {
                        return 1;
                    }
                    if ($db === '') {
                        return -1;
                    }
                    return strcmp($da, $db);
                });

                foreach ($idx as $i) {
                    $billPaid = round((float) ($bills[$i]['amount_paid'] ?? 0), 2);
                    $billDue = round((float) ($bills[$i]['balance_due'] ?? 0), 2);
                    $applied = ($left > 0.009 && $billDue > 0.009) ? round(min($left, $billDue), 2) : 0.0;
                    $left = round($left - $applied, 2);

                    $bills[$i]['bill_amount_paid'] = $billPaid;
                    $bills[$i]['bill_balance_due'] = $billDue;
                    $bills[$i]['paid_by_account'] = $applied;
                    $bills[$i]['amount_paid'] = round($billPaid + $applied, 2);
                    $bills[$i]['balance_due'] = round($billDue - $applied, 2);
                }
            }

            return $bills;
        }

        /**
         * Bill status from EFFECTIVE figures, in the vocabulary the purchase
         * ledger already uses (Paid / Partial / Due) so MF.statusBadge colours it.
         * Returns: 'Returned' when a return credit wiped the bill, else the
         * payment position.
         */
        public static function billStatus(array $row): string
        {
            $grand = round((float) ($row['grand_total'] ?? 0), 2);
            $credit = round((float) ($row['return_credit'] ?? 0), 2);
            $due = round((float) ($row['balance_due'] ?? 0), 2);
            $paid = round((float) ($row['amount_paid'] ?? 0), 2);
            if ($credit > 0.009 && $grand > 0 && $credit + 0.05 >= $grand) {
                return 'Returned';
            }
            if ($due <= 0.009) {
                return 'Paid';
            }
            return $paid > 0.009 ? 'Partial' : 'Due';
        }

        /**
         * Wall time from a DATETIME/TIMESTAMP string: HH:MM:SS when the column
         * carries seconds, HH:MM when it stops at minutes, and '' when it is a
         * plain date. Never guesses a timezone, never invents 12:00:00.
         */
        public static function time($value): string
        {
            $text = (string) $value;
            if (strlen($text) < 16 || substr($text, 10, 1) !== ' ') {
                return '';
            }
            return strlen($text) >= 19 ? substr($text, 11, 8) : substr($text, 11, 5);
        }
    }
}

<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__,2).'/core/GstDefault.php';
require dirname(__DIR__, 2) . '/models/Customer.php';
require dirname(__DIR__, 2) . '/models/Medicine.php';
require dirname(__DIR__, 2) . '/models/Sale.php';
require dirname(__DIR__, 2) . '/models/SaleItem.php';

if (!Auth::check()) {
    Json::error('Not authenticated.', 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Json::error('Method not allowed.', 405);
}

// Only cart lines explicitly marked as substitutions carry this evidence. Ordinary sales
// remain ordinary sales; this cannot identify an unlabelled substitution by a modified client.
function saleSubHash(array $m): string {
    $fields=['id','name','brand_ref','brand_name','generic_name','composition','generic_group','generic_group_id','dosage_form','unit','pack_size','pack_qty','sub_unit','allow_loose_sale','schedule_class','schedule_id','class_id','rx_required','status','substitute_revision']; $data=[];
    foreach ($fields as $f) $data[$f]=(string)($m[$f]??'');
    return hash('sha256',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function saleSubValidate(PDO $pdo, array $item, int $target, int $customer, int $doctor, int $prescription): int {
    $sub=$item['substitute'] ?? null; if ($sub===null) return 0;
    if (!is_array($sub)) throw new RuntimeException('Invalid substitution details.');
    $source=(int)($sub['sourceId']??0); $event=(int)($sub['eventId']??0); $user=Auth::user() ?: []; $actor=(int)($user['id']??0);
    if (!$source || !$event || !$actor || $source===$target) throw new RuntimeException('Invalid substitution confirmation.');
    $ust=$pdo->prepare('SELECT role,status,is_authorised_pharmacist,verified,license_no FROM users WHERE id=? FOR UPDATE'); $ust->execute([$actor]); $u=$ust->fetch(PDO::FETCH_ASSOC);
    if (!$u || strtolower((string)$u['status'])!=='active') throw new RuntimeException('The pharmacist account is no longer active.');
    require_once dirname(__DIR__,2).'/core/MenuGate.php';
    require_once dirname(__DIR__,2).'/core/PharmacistAccess.php';
    if (!pharmacistMayApprove($u)) throw new RuntimeException('An authorised pharmacist must confirm and complete the substituted sale.');
    $st=$pdo->prepare('SELECT id,name,brand_ref,brand_name,generic_name,composition,generic_group,generic_group_id,dosage_form,unit,pack_size,pack_qty,sub_unit,allow_loose_sale,schedule_class,schedule_id,class_id,rx_required,status,substitute_revision FROM medicines WHERE id IN (?,?) ORDER BY id FOR UPDATE');
    $st->execute([min($source,$target),max($source,$target)]); $meds=[]; foreach($st->fetchAll(PDO::FETCH_ASSOC) as $m) $meds[(int)$m['id']]=$m;
    if (!isset($meds[$source],$meds[$target]) || strtolower((string)$meds[$source]['status'])!=='active' || strtolower((string)$meds[$target]['status'])!=='active') throw new RuntimeException('A substituted medicine is no longer active.');
    $ah=saleSubHash($meds[$source]); $bh=saleSubHash($meds[$target]);
    $st=$pdo->prepare('SELECT * FROM medicine_substitute_links WHERE source_id=? AND target_id=? FOR UPDATE'); $st->execute([$source,$target]); $link=$st->fetch(PDO::FETCH_ASSOC);
    $st=$pdo->prepare("SELECT * FROM medicine_substitute_events WHERE id=? AND event='confirmed' FOR UPDATE"); $st->execute([$event]); $ev=$st->fetch(PDO::FETCH_ASSOC);
    if (!$link || !$ev || (int)$ev['source_id']!==$source || (int)$ev['target_id']!==$target || (int)$ev['actor_id']!==$actor || $ev['sale_id']!==null || (int)$ev['customer_id']!==$customer || (int)$ev['doctor_id']!==$doctor || (int)$ev['prescription_id']!==$prescription || (int)$ev['link_event_id']!==(int)$link['approval_event_id'] || !hash_equals((string)$link['source_hash'],$ah) || !hash_equals((string)$link['target_hash'],$bh) || !hash_equals((string)$ev['source_hash'],$ah) || !hash_equals((string)$ev['target_hash'],$bh)) throw new RuntimeException('Substitute approval or confirmation changed. Remove this cart line and ask the pharmacist to review it again.');
    return $event;
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$customerId    = (int) ($input['customerId'] ?? 0);
$prescriptionId = (int) ($input['prescriptionId'] ?? 0);
$doctorId = (int) ($input['doctorId'] ?? 0);
$capturePending = !empty($input['rxCapturePending']);
$paymentMode   = $input['paymentMode'] ?? 'cash';
$globalDiscPct = min(100, max(0, (float) ($input['globalDiscPct'] ?? 0)));
$splitCash     = (float) ($input['splitCash'] ?? 0);
$splitUpi      = (float) ($input['splitUpi'] ?? 0);
$items         = $input['items'] ?? [];

$saleCustomerRecord = $customerId ? Customer::find($customerId) : null;
if (!$saleCustomerRecord) {
    Json::error('Select a customer.', 422);
}
if (!in_array($paymentMode, ['cash', 'upi', 'card', 'credit', 'split'], true)) {
    $paymentMode = 'cash';
}
if (!is_array($items) || count($items) === 0) {
    Json::error('Cart is empty.', 422);
}

$pdo = Tenant::db();

try {
    $pdo->beginTransaction();
    $gstConfig=GstDefault::config($pdo,true);
    $doctorName = '';
    if ($doctorId > 0) {
        $doctorStmt = $pdo->prepare('SELECT name FROM doctors WHERE id = ? LIMIT 1');
        $doctorStmt->execute([$doctorId]);
        $doctorRow = $doctorStmt->fetch(PDO::FETCH_ASSOC);
        if (!$doctorRow) throw new RuntimeException('Selected doctor was not found.');
        $doctorName = (string) $doctorRow['name'];
    }
    if ($capturePending && $prescriptionId > 0) throw new RuntimeException('An attached prescription cannot also be marked capture-later.');
    $queueCodes = []; $queueItems = [];

    if ($prescriptionId > 0) {
        $rxStmt = $pdo->prepare('SELECT id, customer_id, status FROM prescriptions WHERE id = :id FOR UPDATE');
        $rxStmt->execute(['id' => $prescriptionId]);
        $rx = $rxStmt->fetch(PDO::FETCH_ASSOC);
        if (!$rx) throw new RuntimeException('Selected prescription was not found.');
        $saleCustomer = Customer::find($customerId);
        $isWalkIn = strtolower(trim((string) ($saleCustomer['name'] ?? ''))) === 'walk-in customer';
        if (!$isWalkIn && (int) ($rx['customer_id'] ?? 0) !== $customerId) throw new RuntimeException('The prescription does not belong to the selected customer.');
        if (strtolower(trim((string) ($rx['status'] ?? ''))) === 'dispensed') throw new RuntimeException('This prescription has already been dispensed.');
    }

    $lines = []; $substitutionEvents = [];
    $subtotal = 0.0;
    $discount = 0.0;
    $gstAmount = 0.0;

    foreach ($items as $item) {
        $medId    = (int) ($item['medId'] ?? 0);
        $batchId  = (int) ($item['batchId'] ?? 0);
        $qty      = (int) ($item['qty'] ?? 0);

        if (!$medId || !$batchId || $qty <= 0) {
            continue;
        }

        $medicine = Medicine::find($medId);
        if (!$medicine) {
            continue;
        }
        // Enforce on the server too: a modified client cannot post an H1 sale
        // against any duplicate/default walk-in account.
        $schedule = strtoupper(trim((string) ($medicine['schedule_class'] ?? '')));
        $schedule = preg_replace('/^SCHEDULE\s+/', '', $schedule);
        if (preg_match('/^H1(?![A-Z0-9])/', $schedule)) {
            $customerName = trim((string) ($saleCustomerRecord['name'] ?? ''));
            if ($customerName === '' || preg_match('/^walk[\s-]*in(?:\s+customer)?$/i', $customerName)) {
                throw new RuntimeException('Select a named customer for Schedule H1 medicine. Walk-in is not allowed.');
            }
        }

        $subEvent=saleSubValidate($pdo,$item,$medId,$customerId,$doctorId,$prescriptionId);
        if ($subEvent) { if (isset($substitutionEvents[$subEvent])) throw new RuntimeException('Substitution confirmation cannot be reused.'); $substitutionEvents[$subEvent]=true; }

        // Lock the batch row so two simultaneous sales can't both oversell it.
        $stmt = $pdo->prepare('SELECT * FROM batches WHERE id = :id AND medicine_id = :medId FOR UPDATE');
        $stmt->execute(['id' => $batchId, 'medId' => $medId]);
        $batch = $stmt->fetch();

        if (!$batch) {
            throw new RuntimeException("Batch not found for {$medicine['name']}.");
        }

        if ($subEvent && (empty($batch['expiry_date']) || (string)$batch['expiry_date'] < date('Y-m-d'))) throw new RuntimeException('The substitute batch is expired or has no expiry.');

        $unit = ($item['unit'] ?? 'pack') === 'loose' ? 'loose' : 'pack';
        $packQty = max(1, (int) $medicine['pack_qty']);
        $allowLoose = !empty($medicine['allow_loose_sale']);

        if ($unit === 'loose' && !$allowLoose) {
            throw new RuntimeException("Loose sale is not enabled for {$medicine['name']}.");
        }

        $sealedAvailable = (int) $batch['quantity'] - (int) $batch['reserved'];
        $looseAvailable  = (int) $batch['loose_qty'];
        $strippedBreak   = 0; // sealed packs that need opening to cover this line

        if ($unit === 'loose') {
            $totalLooseAvailable = $looseAvailable + $sealedAvailable * $packQty;
            if ($qty > $totalLooseAvailable) {
                $label = $medicine['sub_unit'] ?: 'unit';
                throw new RuntimeException("Only {$totalLooseAvailable} {$label}(s) of {$medicine['name']} (batch {$batch['batch_no']}) available.");
            }
            if ($qty > $looseAvailable) {
                $strippedBreak = (int) ceil(($qty - $looseAvailable) / $packQty);
            }
        } else {
            if ($qty > $sealedAvailable) {
                throw new RuntimeException("Only {$sealedAvailable} unit(s) of {$medicine['name']} (batch {$batch['batch_no']}) available.");
            }
        }

        $defaultRate = $unit === 'loose' ? $medicine['mrp'] / $packQty : $medicine['mrp'];
        $rate    = max(0, (float) ($item['rate'] ?? $defaultRate));
        $discPct = min(100, max(0, (float) ($item['discPct'] ?? 0)));
        $gstSt=$pdo->prepare('SELECT gst_rate FROM medicines WHERE id=? FOR UPDATE'); $gstSt->execute([$medId]); $gstRow=$gstSt->fetch(PDO::FETCH_ASSOC);
        $effective=GstDefault::resolve($gstRow['gst_rate']??null,$gstConfig);
        $shown=$item['gstPct']??null; $source=(string)($item['gstSource']??'');
        if ($effective['rate']===null) throw new RuntimeException('GST is not set for '.$medicine['name'].'. Review Medicine Master or Tax Settings.');
        if ($shown===null || $shown==='' || !is_numeric($shown) || !is_finite((float)$shown) || abs((float)$shown-$effective['rate'])>0.000001 || $source!==$effective['source']) throw new RuntimeException('GST rate or source changed for '.$medicine['name'].'. Review the bill again.');
        $gstPct=$effective['rate'];

        $gross = $qty * $rate;
        $lineDisc = $gross * ($discPct / 100);
        $net = $gross - $lineDisc;
        // GST is already included in MRP — extract it rather than add it.
        $lineGst = $gstPct > 0 ? $net - $net / (1 + $gstPct / 100) : 0;

        $subtotal += $gross;
        $discount += $lineDisc;
        $gstAmount += $lineGst;

        if ($capturePending && (!empty($medicine['rx_required']) || preg_match('/^(H1|H|X|NDPS)(?![A-Z0-9])/', $schedule))) {
            $queueCodes[] = $schedule !== '' ? $schedule : 'Rx item';
            $queueItems[] = (string)($medicine['name'] ?? 'Medicine') . ' x' . $qty;
        }
        $lines[] = [
            'medId' => $medId, 'batchId' => $batchId, 'batchNo' => $batch['batch_no'],
            'qty' => $qty, 'rate' => $rate, 'discPct' => $discPct, 'gstPct' => $gstPct, 'amount' => $net,
            'unit' => $unit, 'packQty' => $packQty, 'strippedBreak' => $strippedBreak,
        ];
    }

    if (count($lines) === 0) {
        throw new RuntimeException('Cart has no valid items.');
    }

    // Bill-level discount applies to (subtotal - line discounts), same as the UI.
    $billDiscount = ($subtotal - $discount) * ($globalDiscPct / 100);
    $discount += $billDiscount;
    $net = $subtotal - $discount;
    $grand = round($net);
    $roundOff = $grand - $net;

    // Credit-sale guard: Walk-in Customer can't run a tab.
    if ($paymentMode === 'credit') {
        $customer = Customer::find($customerId);
        if ($customer['name'] === 'Walk-in Customer') {
            throw new RuntimeException('Credit sales are not allowed for Walk-in Customer.');
        }
    }

    $cashAmount = 0.0;
    $upiAmount = 0.0;
    $amountPaid = 0.0;

    if ($paymentMode === 'split') {
        if (!is_numeric($input['splitCash'] ?? null) || !is_numeric($input['splitUpi'] ?? null)
            || !is_finite($splitCash) || !is_finite($splitUpi) || $splitCash < 0 || $splitUpi < 0
            || abs($splitCash * 100 - round($splitCash * 100)) > 0.000001
            || abs($splitUpi * 100 - round($splitUpi * 100)) > 0.000001
            || (int) round($splitCash * 100) + (int) round($splitUpi * 100) !== (int) round($grand * 100)) {
            throw new RuntimeException('Split amounts must be non-negative, use at most two decimal places, and equal the Grand Total.');
        }
        $cashAmount = $splitCash;
        $upiAmount = $splitUpi;
        $amountPaid = $splitCash + $splitUpi;
    } elseif ($paymentMode === 'credit') {
        $amountPaid = 0.0;
    } else {
        $amountPaid = $grand;
    }

    $balanceDue = max(0, $grand - $amountPaid);

    $saleId = Sale::create([
        'customer_id'  => $customerId,
        'doctor_id'    => $doctorId > 0 ? $doctorId : null,
        'invoice_no'   => 'PENDING', // filled in right below, once we have the id
        'sale_date'    => date('Y-m-d'),
        'subtotal'     => $subtotal,
        'discount'     => $discount,
        'channel'      => 'retail',
        'gst_amount'   => $gstAmount,
        'cgst'         => $gstAmount / 2,
        'sgst'         => $gstAmount / 2,
        'igst'         => 0,
        'round_off'    => $roundOff,
        'grand_total'  => $grand,
        'payment_mode' => $paymentMode,
        'cash_amount'  => $cashAmount,
        'upi_amount'   => $upiAmount,
        'amount_paid'  => $amountPaid,
        'balance_due'  => $balanceDue,
    ]);

    $invoiceNo = 'INV-' . date('y') . '-' . str_pad((string) $saleId, 4, '0', STR_PAD_LEFT);
    Sale::update($saleId, ['invoice_no' => $invoiceNo]);
    foreach (array_keys($substitutionEvents) as $eventId) { $st=$pdo->prepare('UPDATE medicine_substitute_events SET sale_id=? WHERE id=? AND sale_id IS NULL'); $st->execute([$saleId,$eventId]); if ($st->rowCount()!==1) throw new RuntimeException('Substitution confirmation has already been used.'); }
    if ($capturePending) {
        if (!$queueItems) throw new RuntimeException('No prescription-controlled item found for capture-later.');
        $actor = Auth::user(); $actor = is_array($actor) ? $actor : [];
        $cashier = trim((string)($actor['name'] ?? ''));
        if ($cashier === '') $cashier = trim((string)($actor['email'] ?? ''));
        $clip = function($v, $n) { $v = trim((string)$v); return function_exists('mb_substr') ? mb_substr($v, 0, $n) : substr($v, 0, $n); };
        $st = $pdo->prepare('INSERT INTO rx_capture_context (sale_id, customer_name, customer_phone, doctor_id, doctor_name, cashier_name) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([$saleId, $clip($saleCustomerRecord['name'] ?? '',150), $clip($saleCustomerRecord['phone'] ?? '',32), $doctorId ?: null, $clip($doctorName,150), $clip($cashier,150)]);
        $detail = 'schedules: ' . implode(', ', array_unique($queueCodes)) . ' · items: ' . implode('; ', $queueItems) . ' · queued for capture';
        $st = $pdo->prepare("INSERT INTO sale_audit (invoice_no, event, detail) VALUES (?, 'RX_CAPTURE_PENDING', ?)");
        $st->execute([$invoiceNo, $clip($detail,8000)]);
    }
    if ($prescriptionId > 0) {
        // Link and dispense inside the same transaction as the sale and stock updates.
        $linkStmt = $pdo->prepare('UPDATE sales SET prescription_id = :rx WHERE id = :id');
        $linkStmt->execute(['rx' => $prescriptionId, 'id' => $saleId]);
        $dispense = $pdo->prepare("UPDATE prescriptions SET status = 'Dispensed' WHERE id = :id");
        $dispense->execute(['id' => $prescriptionId]);
    }

    foreach ($lines as $line) {
        SaleItem::create([
            'sale_id'     => $saleId,
            'medicine_id' => $line['medId'],
            'batch_id'    => $line['batchId'],
            'qty'         => $line['qty'],
            'rate'        => $line['rate'],
            'disc_pct'    => $line['discPct'],
            'gst_pct'     => $line['gstPct'],
            'amount'      => $line['amount'],
            'unit_sold'         => $line['unit'],
            'pack_qty_at_sale'  => $line['packQty'],
        ]);

        if ($line['unit'] === 'loose') {
            // Break `strippedBreak` sealed packs into loose stock, then sell `qty`
            // sub-units out of the resulting loose pool. The WHERE re-checks both
            // sealed availability (for the break) and total loose availability
            // (for the sale) — same safety-net role as the plain-pack UPDATE below.
            $stmt = $pdo->prepare(
                'UPDATE batches
                 SET quantity = quantity - :breakQty,
                     loose_qty = loose_qty + (:breakQty2 * :packQty) - :qty
                 WHERE id = :id
                   AND (quantity - reserved) >= :breakQty3
                   AND (loose_qty + ((quantity - reserved) * :packQty2)) >= :qty2'
            );
            $stmt->execute([
                'breakQty' => $line['strippedBreak'], 'breakQty2' => $line['strippedBreak'], 'breakQty3' => $line['strippedBreak'],
                'packQty' => $line['packQty'], 'packQty2' => $line['packQty'],
                'qty' => $line['qty'], 'qty2' => $line['qty'],
                'id' => $line['batchId'],
            ]);
        } else {
            // Conditional UPDATE — extra safety net beyond the row lock above.
            $stmt = $pdo->prepare(
                'UPDATE batches SET quantity = quantity - :qty
                 WHERE id = :id AND (quantity - reserved) >= :qty2'
            );
            $stmt->execute(['qty' => $line['qty'], 'id' => $line['batchId'], 'qty2' => $line['qty']]);
        }
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException("Stock changed for batch {$line['batchNo']} — please retry.");
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    Json::error($e->getMessage() ?: 'Could not complete the sale.', 422);
}

// The sale has already committed. An audit failure must not turn a saved sale
// into an HTTP error that invites the cashier to submit the same bill twice.
try {
    require_once dirname(__DIR__, 2) . '/core/Audit.php';
    Audit::log('SALE_CREATE', "{$invoiceNo} · ₹{$grand}");
} catch (Throwable $auditError) {
    error_log('[sales] Sale ' . $invoiceNo . ' committed, but audit logging failed: ' . $auditError->getMessage());
}

Json::ok([
    'id'         => $saleId,
    'invoiceNo'  => $invoiceNo,
    'grandTotal' => $grand,
    'balanceDue' => $balanceDue,
]);

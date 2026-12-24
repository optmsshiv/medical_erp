<?php
/** State comparison for ordinary domestic wholesale sales only. */
final class WholesaleTax {
    public static function context(PDO $pdo, int $customerId): array {
        $map = ['Jammu and Kashmir'=>'01','Himachal Pradesh'=>'02','Punjab'=>'03','Chandigarh'=>'04','Uttarakhand'=>'05','Haryana'=>'06','Delhi'=>'07','Rajasthan'=>'08','Uttar Pradesh'=>'09','Bihar'=>'10','Sikkim'=>'11','Arunachal Pradesh'=>'12','Nagaland'=>'13','Manipur'=>'14','Mizoram'=>'15','Tripura'=>'16','Meghalaya'=>'17','Assam'=>'18','West Bengal'=>'19','Jharkhand'=>'20','Odisha'=>'21','Chhattisgarh'=>'22','Madhya Pradesh'=>'23','Gujarat'=>'24','Dadra and Nagar Haveli and Daman and Diu'=>'26','Maharashtra'=>'27','Karnataka'=>'29','Goa'=>'30','Lakshadweep'=>'31','Kerala'=>'32','Tamil Nadu'=>'33','Puducherry'=>'34','Andaman and Nicobar Islands'=>'35','Telangana'=>'36','Andhra Pradesh'=>'37','Ladakh'=>'38'];
        $st=$pdo->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('store_state','store_gstin')"); $settings=[]; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $settings[$r['setting_key']]=trim((string)$r['setting_value']);
        $store=(string)($settings['store_state']??''); $origin=$map[$store]??'';
        if (!$origin) throw new DomainException('Set a valid store state in Settings before wholesale billing.');
        $gstin=strtoupper($settings['store_gstin']??'');
        if ($gstin!=='' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/',$gstin) || substr($gstin,0,2)!==$origin)) throw new DomainException('Store GSTIN and store state do not match. Correct Settings before billing.');
        $st=$pdo->prepare('SELECT supply_state FROM customers WHERE id=? LIMIT 1'); $st->execute([$customerId]); $c=$st->fetch(PDO::FETCH_ASSOC);
        if (!$c) throw new DomainException('Select a valid customer.');
        $supply=trim((string)($c['supply_state']??''));
        if (!in_array($supply,array_values($map),true)) throw new DomainException('Set a valid place of supply on the customer before wholesale billing.');
        if ($origin===$supply && in_array($origin,['04','26','31','35','38'],true)) throw new DomainException('This local union territory may require UTGST, which this billing flow does not support. Do not use it for this sale.');
        return ['origin'=>$origin,'supply'=>$supply,'interstate'=>$origin!==$supply];
    }
}

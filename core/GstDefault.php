<?php
/** Explicit medicine rate wins including zero; fallback requires explicit activation. */
final class GstDefault {
    public static function number($raw): ?float {
        if ($raw === null || $raw === '' || !is_numeric($raw)) return null;
        $n=(float)$raw;
        return is_finite($n) && $n>=0 && $n<=100 ? $n : null;
    }
    public static function config(PDO $pdo, bool $lock=false): array {
        $sql="SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('tax_default_slab','tax_default_enabled') ORDER BY setting_key".($lock?' FOR UPDATE':'');
        $rows=$pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
        $raw=trim((string)($rows['tax_default_slab']??''));
        $rate=self::number(preg_replace('/%$/','',$raw));
        return ['enabled'=>(string)($rows['tax_default_enabled']??'')==='1', 'rate'=>$rate];
    }
    public static function resolve($raw, array $config): array {
        if ($raw !== null && $raw !== '') return ['rate'=>self::number($raw),'source'=>'medicine'];
        return !empty($config['enabled']) && $config['rate']!==null ? ['rate'=>$config['rate'],'source'=>'default'] : ['rate'=>null,'source'=>'unset'];
    }
}

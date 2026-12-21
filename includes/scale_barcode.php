<?php
/**
 * أصناف الميزان.
 * باركود الميزان = [الرقم الثابت][رقم الصنف][الكمية] (+ خانة تحقق اختيارية في الآخر).
 * رقم الصنف لازم يكون جوه مدى باركودات الميزان (من - إلى) المسجّل في الإعدادات.
 */

/**
 * @param array<string, mixed> $rowstg صف الإعدادات
 * @return array{enabled:bool,prefix:string,code_digits:int,qty_digits:int,qty_divisor:int,from:int,to:int}
 */
function kody_scale_config(array $rowstg): array
{
    $codeDigits = max(1, min(10, (int) ($rowstg['scale_code_digits'] ?? 4)));
    $from = max(0, (int) ($rowstg['scale_from'] ?? 1));
    $to = (int) ($rowstg['scale_to'] ?? 0);
    if ($to <= 0) {
        $to = (int) str_repeat('9', min($codeDigits, 9));
    }
    return [
        'enabled'     => !empty($rowstg['scale_enabled']),
        'prefix'      => preg_replace('/\D/', '', (string) ($rowstg['scale_prefix'] ?? '200')),
        'code_digits' => $codeDigits,
        'qty_digits'  => max(1, min(10, (int) ($rowstg['scale_qty_digits'] ?? 5))),
        'qty_divisor' => max(1, (int) ($rowstg['scale_qty_divisor'] ?? 1000)),
        'from'        => $from,
        'to'          => max($from, $to),
    ];
}

/**
 * يفكّ باركود الميزان. بيرجّع null لو الباركود مش باركود ميزان.
 *
 * @return array{plu:int,qty:float}|null
 */
function kody_scale_parse(array $cfg, string $barcode): ?array
{
    if (!$cfg['enabled'] || $cfg['prefix'] === '') {
        return null;
    }
    $barcode = trim($barcode);
    if (!preg_match('/^\d+$/', $barcode) || strpos($barcode, $cfg['prefix']) !== 0) {
        return null;
    }
    $prefixLen = strlen($cfg['prefix']);
    $dataLen = $prefixLen + $cfg['code_digits'] + $cfg['qty_digits'];
    // الطول المضبوط، أو + خانة تحقق واحدة
    if (strlen($barcode) !== $dataLen && strlen($barcode) !== $dataLen + 1) {
        return null;
    }
    $plu = (int) substr($barcode, $prefixLen, $cfg['code_digits']);
    if ($plu < $cfg['from'] || $plu > $cfg['to']) {
        return null;
    }
    $rawQty = (int) substr($barcode, $prefixLen + $cfg['code_digits'], $cfg['qty_digits']);
    return ['plu' => $plu, 'qty' => $rawQty / $cfg['qty_divisor']];
}

/** يدوّر على الصنف برقم الميزان (مع أو من غير أصفار في الأول) */
function kody_scale_find_item_barcode(array $cfg, int $plu): array
{
    return array_values(array_unique([
        (string) $plu,
        str_pad((string) $plu, $cfg['code_digits'], '0', STR_PAD_LEFT),
    ]));
}

/** أول رقم فاضي في مدى الميزان يتحط باركود لصنف ميزان جديد */
function kody_next_scale_barcode(mysqli $conn, array $cfg): ?string
{
    if (!$cfg['enabled']) {
        return null;
    }
    $used = [];
    $res = $conn->query(
        "SELECT CAST(barcode AS UNSIGNED) AS n FROM myitems WHERE isdeleted = 0 AND barcode REGEXP '^[0-9]+$'
         UNION SELECT CAST(iu.unit_barcode AS UNSIGNED) FROM item_units iu
           INNER JOIN myitems m ON m.id = iu.item_id
           WHERE m.isdeleted = 0 AND COALESCE(iu.isdeleted, 0) = 0 AND iu.unit_barcode REGEXP '^[0-9]+$'"
    );
    while ($res && ($row = $res->fetch_assoc())) {
        $n = (int) $row['n'];
        if ($n >= $cfg['from'] && $n <= $cfg['to']) {
            $used[$n] = true;
        }
    }
    for ($n = $cfg['from']; $n <= $cfg['to']; $n++) {
        if ($n > 0 && !isset($used[$n])) {
            return (string) $n;
        }
    }
    return null;
}

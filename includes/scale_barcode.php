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

/** أول رقم فاضي في مدى الميزان يتحط باركود لصنف ميزان جديد (باستخدام فهارس الباركود على دفعات صغيرة) */
function kody_next_scale_barcode(mysqli $conn, array $cfg): ?string
{
    if (!$cfg['enabled']) {
        return null;
    }

    $start = max(1, (int) $cfg['from']);
    $end = (int) $cfg['to'];
    if ($end < $start) {
        return null;
    }

    $hasExtra = function_exists('kody_barcodes_unit_ready') && kody_barcodes_unit_ready($conn);
    $chunkSize = 200;
    $maxIndexedSpan = 10000;

    $scanEnd = min($end, $start + $maxIndexedSpan - 1);
    for ($chunkStart = $start; $chunkStart <= $scanEnd; $chunkStart += $chunkSize) {
        $chunkEnd = min($scanEnd, $chunkStart + $chunkSize - 1);
        $candMap = [];
        for ($n = $chunkStart; $n <= $chunkEnd; $n++) {
            $raw = (string) $n;
            $padded = str_pad($raw, $cfg['code_digits'], '0', STR_PAD_LEFT);
            $candMap[$raw] = true;
            $candMap[$padded] = true;
        }
        $candidates = array_keys($candMap);
        $placeholders = implode(',', array_fill(0, count($candidates), '?'));
        $partTypes = str_repeat('s', count($candidates));

        $sql = "SELECT barcode AS bc FROM myitems
                WHERE COALESCE(isdeleted, 0) = 0 AND barcode IN ({$placeholders})
                UNION ALL
                SELECT iu.unit_barcode AS bc FROM item_units iu
                INNER JOIN myitems m ON m.id = iu.item_id
                WHERE COALESCE(m.isdeleted, 0) = 0 AND COALESCE(iu.isdeleted, 0) = 0 AND iu.unit_barcode IN ({$placeholders})";
        $bindTypes = $partTypes . $partTypes;
        $bindValues = array_merge($candidates, $candidates);

        if ($hasExtra) {
            $sql .= " UNION ALL
                      SELECT xb.barcode AS bc FROM barcodes xb
                      INNER JOIN myitems m ON m.id = xb.item_id
                      WHERE COALESCE(m.isdeleted, 0) = 0 AND COALESCE(xb.isdeleted, 0) = 0 AND xb.barcode IN ({$placeholders})";
            $bindTypes .= $partTypes;
            $bindValues = array_merge($bindValues, $candidates);
        }

        $used = [];
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($bindTypes, ...$bindValues);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $bc = trim((string) $row['bc']);
            if ($bc !== '' && ctype_digit($bc)) {
                $used[(int) $bc] = true;
            }
        }
        $stmt->close();

        for ($n = $chunkStart; $n <= $chunkEnd; $n++) {
            if (!isset($used[$n])) {
                return (string) $n;
            }
        }
    }

    if ($end <= $scanEnd) {
        return null;
    }

    // احتياطي فقط لو مدى الميزان أكبر من 10000 رقم وأول 10000 كلهم محجوزين
    $used = [];
    $res = $conn->query(
        "SELECT CAST(barcode AS UNSIGNED) AS n FROM myitems WHERE COALESCE(isdeleted, 0) = 0 AND barcode REGEXP '^[0-9]{1,18}$'
         UNION SELECT CAST(iu.unit_barcode AS UNSIGNED) FROM item_units iu
           INNER JOIN myitems m ON m.id = iu.item_id
           WHERE COALESCE(m.isdeleted, 0) = 0 AND COALESCE(iu.isdeleted, 0) = 0 AND iu.unit_barcode REGEXP '^[0-9]{1,18}$'"
    );
    while ($res && ($row = $res->fetch_assoc())) {
        $n = (int) $row['n'];
        if ($n > $scanEnd && $n <= $end) {
            $used[$n] = true;
        }
    }
    for ($n = $scanEnd + 1; $n <= $end; $n++) {
        if (!isset($used[$n])) {
            return (string) $n;
        }
    }

    return null;
}

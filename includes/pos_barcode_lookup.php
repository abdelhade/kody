<?php
/**
 * بحث باركود نقطة البيع:
 * 1) باركود الصنف
 * 2) الباركودات الزيادة التابعة للصنف
 * 3) باركود الوحدة
 * 4) كود الصنف
 */

require_once __DIR__ . '/item_unit_sync.php';

/**
 * اسم الوحدة الفعلي للصنف (حتى الوحدة الأساسية) لعرضه في عمود "الوحدة".
 * unit_name بيتفضّى للوحدة الأساسية عمداً، فنقراه من item_units بالصنف والمعامل.
 */
function kody_pos_unit_label(mysqli $conn, int $itemId, $uVal = 1, string $unitName = ''): string
{
    $unitName = trim($unitName);
    if ($unitName !== '' && $unitName !== 'وحدة فرعية') {
        return $unitName;
    }
    if ($itemId < 1) {
        return '';
    }
    $uVal = (float) $uVal;
    if ($uVal <= 0) {
        $uVal = 1.0;
    }
    $stmt = $conn->prepare(
        "SELECT COALESCE(u.uname, '') AS uname
         FROM item_units iu
         LEFT JOIN myunits u ON u.id = iu.unit_id
         WHERE iu.item_id = ? AND ABS(iu.u_val - ?) < 0.0001
           AND COALESCE(iu.isdeleted, 0) = 0
         ORDER BY iu.id
         LIMIT 1"
    );
    if (!$stmt) {
        return $unitName;
    }
    $stmt->bind_param('id', $itemId, $uVal);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $label = trim((string) ($row['uname'] ?? ''));

    return $label !== '' ? $label : $unitName;
}

/** @param array<string, mixed> $item @return array<string, mixed> */
function kody_pos_with_unit_label(mysqli $conn, array $item): array
{
    $item['unit_label'] = kody_pos_unit_label(
        $conn,
        (int) ($item['id'] ?? 0),
        $item['u_val'] ?? 1,
        (string) ($item['unit_name'] ?? '')
    );

    return $item;
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_barcode(mysqli $conn, string $barcode): ?array
{
    $item = kody_pos_lookup_barcode_raw($conn, $barcode);

    return $item === null ? null : kody_pos_with_unit_label($conn, $item);
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_barcode_raw(mysqli $conn, string $barcode): ?array
{
    $barcode = trim($barcode);
    if ($barcode === '') {
        return null;
    }

    // باركود ميزان: رقم الصنف + الكمية. لو الصنف مش موجود نكمّل كباركود عادي.
    require_once __DIR__ . '/scale_barcode.php';
    $scale = kody_scale_parse(kody_scale_config($GLOBALS['rowstg'] ?? []), $barcode);
    if ($scale !== null) {
        $cfg = kody_scale_config($GLOBALS['rowstg'] ?? []);
        foreach (kody_scale_find_item_barcode($cfg, $scale['plu']) as $pluBarcode) {
            $item = kody_pos_lookup_item_barcode($conn, $pluBarcode)
                ?? kody_pos_lookup_unit_barcode($conn, $pluBarcode);
            if ($item !== null) {
                $item['scale_qty'] = $scale['qty'];
                return $item;
            }
        }
    }

    $item = kody_pos_lookup_item_barcode($conn, $barcode);
    if ($item !== null) {
        return $item;
    }

    $extra = kody_pos_lookup_extra_barcode($conn, $barcode);
    if ($extra !== null) {
        return $extra;
    }

    $unit = kody_pos_lookup_unit_barcode($conn, $barcode);
    if ($unit !== null) {
        return $unit;
    }

    return kody_pos_lookup_item_code($conn, $barcode);
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_item_barcode(mysqli $conn, string $barcode): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, iname AS name, barcode, price1, price2, price3, market_price, cost_price, last_price,
                price1 AS price, 1 AS u_val, '' AS unit_name
         FROM myitems
         WHERE barcode = ? AND isdeleted = 0
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $barcode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? kody_pos_normalize_lookup_row($row, false) : null;
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_extra_barcode(mysqli $conn, string $barcode): ?array
{
    if (!kody_barcodes_unit_ready($conn)) {
        return null;
    }

    $stmt = $conn->prepare(
        "SELECT m.id, m.iname AS name,
                COALESCE(NULLIF(iu.unit_barcode, ''), m.barcode) AS barcode,
                COALESCE(iu.price1, m.price1) AS price1,
                COALESCE(iu.price2, m.price2) AS price2,
                COALESCE(iu.price3, m.price3) AS price3,
                m.market_price,
                COALESCE(NULLIF(iu.cost_price, 0), m.cost_price * COALESCE(NULLIF(iu.u_val, 0), 1)) AS cost_price,
                (m.last_price * COALESCE(NULLIF(iu.u_val, 0), 1)) AS last_price,
                COALESCE(iu.price1, m.price1) AS price,
                COALESCE(iu.u_val, 1) AS u_val,
                COALESCE(u.uname, '') AS unit_name,
                iu.unit_barcode AS matched_unit_barcode,
                m.barcode AS item_barcode
         FROM barcodes xb
         INNER JOIN myitems m ON m.id = xb.item_id AND m.isdeleted = 0
         LEFT JOIN item_units iu
            ON iu.id = xb.item_unit_id
           AND iu.item_id = xb.item_id
           AND COALESCE(iu.isdeleted, 0) = 0
         LEFT JOIN item_units base
            ON xb.item_unit_id = 0
           AND base.item_id = xb.item_id
           AND ABS(base.u_val - 1) < 0.0001
           AND COALESCE(base.isdeleted, 0) = 0
         LEFT JOIN myunits u ON u.id = COALESCE(iu.unit_id, base.unit_id)
         WHERE xb.barcode = ?
           AND COALESCE(xb.isdeleted, 0) = 0
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $barcode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    if (empty($row['matched_unit_barcode']) && (float) ($row['u_val'] ?? 1) == 1.0) {
        $base = kody_pos_lookup_base_unit($conn, (int) $row['id']);
        if ($base !== null) {
            $row['barcode'] = $base['barcode'] !== '' ? $base['barcode'] : $row['barcode'];
            $row['price1'] = $base['price1'];
            $row['price2'] = $base['price2'];
            $row['price3'] = $base['price3'];
            $row['price'] = $base['price1'];
            $row['u_val'] = $base['u_val'];
            $row['unit_name'] = $base['unit_name'];
        }
    }

    $isSubUnit = abs((float) ($row['u_val'] ?? 1) - 1) > 0.0001
        || (
            trim((string) ($row['barcode'] ?? '')) !== ''
            && trim((string) ($row['item_barcode'] ?? '')) !== ''
            && trim((string) $row['barcode']) !== trim((string) $row['item_barcode'])
        );
    if (!$isSubUnit) {
        $row['unit_name'] = '';
    } elseif (trim((string) ($row['unit_name'] ?? '')) === '') {
        $row['unit_name'] = 'وحدة فرعية';
    }

    unset($row['matched_unit_barcode'], $row['item_barcode']);

    return kody_pos_normalize_lookup_row($row, true);
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_unit_barcode(mysqli $conn, string $barcode): ?array
{
    $stmt = $conn->prepare(
        "SELECT iu.item_id AS id, m.iname AS name, iu.unit_barcode AS barcode,
                iu.price1, iu.price2, iu.price3, m.market_price,
                COALESCE(NULLIF(iu.cost_price, 0), m.cost_price * COALESCE(NULLIF(iu.u_val, 0), 1)) AS cost_price,
                (m.last_price * COALESCE(NULLIF(iu.u_val, 0), 1)) AS last_price,
                iu.price1 AS price,
                iu.u_val, COALESCE(u.uname, '') AS unit_name, m.barcode AS item_barcode
         FROM item_units iu
         INNER JOIN myitems m ON m.id = iu.item_id
         LEFT JOIN myunits u ON u.id = iu.unit_id
         WHERE iu.unit_barcode = ?
           AND COALESCE(iu.isdeleted, 0) = 0
           AND m.isdeleted = 0
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $barcode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $isSubUnit = abs((float) ($row['u_val'] ?? 1) - 1) > 0.0001
        || trim((string) ($row['barcode'] ?? '')) !== trim((string) ($row['item_barcode'] ?? ''));
    if (!$isSubUnit) {
        $row['unit_name'] = '';
    } elseif (trim((string) ($row['unit_name'] ?? '')) === '') {
        $row['unit_name'] = 'وحدة فرعية';
    }
    unset($row['item_barcode']);

    return kody_pos_normalize_lookup_row($row, true);
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_item_code(mysqli $conn, string $code): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, iname AS name, barcode, price1, price2, price3, market_price, cost_price, last_price,
                price1 AS price, 1 AS u_val, '' AS unit_name
         FROM myitems
         WHERE code = ? AND isdeleted = 0
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? kody_pos_normalize_lookup_row($row, false) : null;
}

/**
 * @return array<string, mixed>|null
 */
function kody_pos_lookup_base_unit(mysqli $conn, int $itemId): ?array
{
    if ($itemId < 1) {
        return null;
    }

    $stmt = $conn->prepare(
        "SELECT COALESCE(NULLIF(iu.unit_barcode, ''), '') AS barcode,
                iu.price1, iu.price2, iu.price3, iu.u_val,
                COALESCE(u.uname, '') AS unit_name
         FROM item_units iu
         LEFT JOIN myunits u ON u.id = iu.unit_id
         WHERE iu.item_id = ?
           AND ABS(iu.u_val - 1) < 0.0001
           AND COALESCE(iu.isdeleted, 0) = 0
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $itemId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function kody_pos_normalize_lookup_row(array $row, bool $fromUnit): array
{
    $price3 = (float) ($row['price3'] ?? 0);
    if (!$fromUnit && $price3 <= 0) {
        $price3 = (float) ($row['market_price'] ?? 0);
    }

    return [
        'id' => $row['id'],
        'name' => $row['name'],
        'barcode' => $row['barcode'],
        'price1' => $row['price1'],
        'price2' => $row['price2'] ?? 0,
        'price3' => $fromUnit ? ($row['price3'] ?? 0) : $price3,
        'market_price' => $row['market_price'] ?? 0,
        'cost_price' => (float) ($row['cost_price'] ?? 0),
        'last_price' => (float) ($row['last_price'] ?? 0),
        'price' => $row['price'] ?? ($row['price1'] ?? 0),
        'u_val' => $row['u_val'] ?? 1,
        'unit_name' => $row['unit_name'] ?? '',
    ];
}

/**
 * رصيد الصنف الحالي في مخزن معيّن (بالوحدة الأساسية).
 */
function kody_pos_store_qty(mysqli $conn, int $itemId, int $storeId): float
{
    if ($itemId < 1 || $storeId < 1) {
        return 0.0;
    }
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0) AS qty
         FROM fat_details
         WHERE item_id = ? AND det_store = ? AND isdeleted = 0"
    );
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('ii', $itemId, $storeId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (float) ($row['qty'] ?? 0);
}

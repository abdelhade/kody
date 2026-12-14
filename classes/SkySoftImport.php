<?php
/**
 * نقل المجموعات والأصناف والعملاء والموردين من Sky Soft إلى كودي.
 * الصف الموجود بنفس الاسم يتساب زي ما هو، والنقل يتسجل عشان الإعادة متكررش.
 */
final class SkySoftImport
{
    private mysqli $conn;
    private array $cfg;
    private int $userId;

    /** @var array<string,int> */
    private array $takenBarcodes = [];
    private int $nextBarcodeNum = 1;

    /** @var list<string> */
    private array $notes = [];

    public function __construct(mysqli $conn, array $cfg, int $userId)
    {
        $this->conn = $conn;
        $this->cfg = $cfg;
        $this->userId = $userId > 0 ? $userId : 1;
    }

    public static function mapReady(mysqli $conn): bool
    {
        $res = $conn->query("SHOW TABLES LIKE 'sky_soft_map'");
        return $res instanceof mysqli_result && $res->num_rows > 0;
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    public static function run(mysqli $conn, array $cfg, string $kind, int $userId): array
    {
        $import = new self($conn, $cfg, $userId);
        return $import->dispatch($kind);
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    private function dispatch(string $kind): array
    {
        if (!self::mapReady($this->conn)) {
            throw new RuntimeException('جدول ربط Sky Soft مش موجود. شغّل تحديث قاعدة البيانات من الإعدادات.');
        }
        if (trim((string) ($this->cfg['server_name'] ?? '')) === '' || trim((string) ($this->cfg['database_name'] ?? '')) === '') {
            throw new RuntimeException('احفظ الاتصال الأول من زر اتصال');
        }

        return match ($kind) {
            'groups' => $this->importGroups(),
            'items' => $this->importItems(),
            'customers' => $this->importParties('customer'),
            'suppliers' => $this->importParties('supplier'),
            default => throw new InvalidArgumentException('نوع النقل غير معروف'),
        };
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    private function importGroups(): array
    {
        $rows = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(group_id AS int) AS source_id,
                   group_name AS gname,
                   CAST(ISNULL(parent_id, 0) AS int) AS parent_id
            FROM mygroups
        ", ['source_id', 'gname', 'parent_id']);

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['source_id']] = $row;
        }

        $map = $this->loadMap('group');
        $existing = $this->groupIdsByName();
        $claimed = [];
        $added = 0;
        $skipped = 0;
        $failed = 0;
        $pending = $byId;

        while ($pending !== []) {
            $progress = false;
            foreach ($pending as $sourceId => $row) {
                $parentSource = (int) $row['parent_id'];
                if ($parentSource > 0 && isset($pending[$parentSource])) {
                    continue;
                }

                $name = $this->cut($row['gname'], 100);
                if ($name === '') {
                    $failed++;
                    $this->note('مجموعة من غير اسم رقم ' . $sourceId);
                    unset($pending[$sourceId]);
                    $progress = true;
                    continue;
                }

                $parentLocal = 0;
                if ($parentSource > 0 && isset($map[$parentSource])) {
                    $parentLocal = $map[$parentSource];
                }

                if (isset($map[$sourceId]) && $this->groupExists($map[$sourceId])) {
                    $localId = $map[$sourceId];
                    $owner = $claimed[$localId] ?? 0;
                    if ($owner === 0 || $owner === $sourceId) {
                        $this->repairTruncatedGroup($localId, $name, $parentLocal, $existing);
                        $claimed[$localId] = $sourceId;
                        $skipped++;
                        unset($pending[$sourceId]);
                        $progress = true;
                        continue;
                    }
                }

                $localId = $existing[$name] ?? 0;
                if ($localId > 0) {
                    $this->remember('group', $sourceId, $localId);
                    $map[$sourceId] = $localId;
                    $skipped++;
                    unset($pending[$sourceId]);
                    $progress = true;
                    continue;
                }

                $stmt = $this->conn->prepare('INSERT INTO item_group (gname, parent, user) VALUES (?, ?, ?)');
                $stmt->bind_param('sii', $name, $parentLocal, $this->userId);
                if (!$stmt->execute()) {
                    $stmt->close();
                    $failed++;
                    $this->note('تعذّر حفظ المجموعة ' . $name);
                    unset($pending[$sourceId]);
                    $progress = true;
                    continue;
                }
                $localId = (int) $this->conn->insert_id;
                $stmt->close();
                $existing[$name] = $localId;
                $map[$sourceId] = $localId;
                $claimed[$localId] = $sourceId;
                $this->remember('group', $sourceId, $localId);
                $added++;
                unset($pending[$sourceId]);
                $progress = true;
            }

            if (!$progress) {
                foreach ($pending as $sourceId => $row) {
                    $row['parent_id'] = '0';
                    $pending[$sourceId] = $row;
                    $this->note('المجموعة ' . $this->cut($row['gname'], 100) . ' اتحطت رئيسية لأن الأب مش موجود');
                }
            }
        }

        return $this->result('المجموعات', $added, $skipped, $failed);
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    private function importItems(): array
    {
        require_once dirname(__DIR__) . '/includes/item_unit_sync.php';

        $items = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(item_id AS int) AS item_id,
                   item_code AS item_code,
                   item_name AS item_name,
                   CAST(ISNULL(group_id, 0) AS int) AS group_id
            FROM myitems
        ", ['item_id', 'item_code', 'item_name', 'group_id']);

        $units = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(d.item_id AS int) AS item_id,
                   CAST(ISNULL(d.unit_name_id, 0) AS int) AS unit_name_id,
                   n.unit_name AS unit_name,
                   CAST(ISNULL(d.unit_convert, 1) AS decimal(18, 3)) AS unit_convert,
                   CAST(ISNULL(d.is_basic_unit, 0) AS int) AS is_basic,
                   u.unit_barcode AS barcode,
                   CAST(ISNULL(u.out_price_0, 0) AS decimal(18, 3)) AS price1,
                   CAST(ISNULL(u.out_price2_0, 0) AS decimal(18, 3)) AS price2,
                   CAST(ISNULL(u.mar_price, 0) AS decimal(18, 3)) AS market_price,
                   CAST(CASE WHEN ISNULL(c.av_price, 0) > 0 THEN c.av_price ELSE ISNULL(c.la_price, 0) END AS decimal(18, 3)) AS cost_price
            FROM myunits_data d
            LEFT JOIN myunits u ON u.unit_data_id = d.unit_data_id
            LEFT JOIN myunits_name n ON n.unit_name_id = d.unit_name_id
            LEFT JOIN Vvv_units_with_cost_price c ON c.unit_id = u.unit_id
        ", ['item_id', 'unit_name_id', 'unit_name', 'unit_convert', 'is_basic', 'barcode', 'price1', 'price2', 'market_price', 'cost_price']);

        $unitsByItem = [];
        foreach ($units as $unit) {
            $unitsByItem[(int) $unit['item_id']][] = $unit;
        }

        $sourceGroups = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(group_id AS int) AS source_id, group_name AS gname
            FROM mygroups
        ", ['source_id', 'gname']);
        $groupNames = [];
        foreach ($sourceGroups as $group) {
            $groupNames[(int) $group['source_id']] = $this->cut($group['gname'], 100);
        }

        $groupMap = $this->loadMap('group');
        $groupsByName = $this->groupIdsByName();
        $itemMap = $this->loadMap('item');
        $names = $this->itemNames();
        $this->loadBarcodes();
        $unitIds = $this->unitIdsByName();
        $nextCode = $this->nextItemCode();
        $ungroupedId = 0;
        $noGroup = 0;
        $barcodeChanged = 0;

        $added = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($items as $item) {
            $sourceId = (int) $item['item_id'];
            if (isset($itemMap[$sourceId]) && $this->itemExists($itemMap[$sourceId])) {
                $skipped++;
                continue;
            }

            $name = $this->cut($item['item_name'], 200);
            if ($name === '') {
                $failed++;
                $this->note('صنف من غير اسم رقم ' . $sourceId);
                continue;
            }

            if (isset($names['active'][$name])) {
                $localId = $names['active'][$name];
                $this->remember('item', $sourceId, $localId);
                $itemMap[$sourceId] = $localId;
                $skipped++;
                continue;
            }

            $codeText = $this->cut($item['item_code'], 200);
            if (isset($names['keys'][$this->nameKey($name)])) {
                $name = $this->uniqueItemName($name, $codeText !== '' ? $codeText : (string) $sourceId, $names['keys']);
            }

            $groupId = 0;
            $sourceGroup = (int) $item['group_id'];
            if ($sourceGroup > 0) {
                if (isset($groupMap[$sourceGroup])) {
                    $groupId = $groupMap[$sourceGroup];
                } elseif (isset($groupNames[$sourceGroup], $groupsByName[$groupNames[$sourceGroup]])) {
                    $groupId = $groupsByName[$groupNames[$sourceGroup]];
                }
            }
            if ($groupId < 1) {
                if ($ungroupedId < 1) {
                    $ungroupedId = $this->ensureGroup('بدون مجموعة', $groupsByName);
                }
                $groupId = $ungroupedId;
                $noGroup++;
            }

            $unitRows = $this->buildUnitRows($unitsByItem[$sourceId] ?? [], $unitIds, $barcodeChanged);
            if ($unitRows === []) {
                $failed++;
                $this->note('الصنف ' . $name . ' من غير وحدة صالحة');
                continue;
            }

            $base = $unitRows[0];
            foreach ($unitRows as $unitRow) {
                if ((string) $unitRow['u_val'] === '1.000') {
                    $base = $unitRow;
                    break;
                }
            }
            $barcode = trim((string) $base['barcode']);
            if ($barcode === '') {
                $barcode = $this->takeBarcode();
                $barcodeChanged++;
            }

            try {
                $unitRows = kody_prepare_unit_barcodes($this->conn, $barcode, $unitRows, 0);
            } catch (RuntimeException $e) {
                $failed++;
                $this->note('تعذّر تجهيز باركود الصنف ' . $name);
                continue;
            }

            $name2 = $codeText;
            $info = 'Sky Soft #' . $sourceId;
            $market = (float) $base['price3'];
            $cost = (float) $base['cost'];
            $price1 = (float) $base['price1'];
            $price2 = (float) $base['price2'];
            $itemCode = $nextCode;
            $assembly = 0;

            $this->conn->begin_transaction();
            try {
                $stmt = $this->conn->prepare(
                    'INSERT INTO myitems (iname, name2, code, barcode, info, market_price, cost_price, price1, price2, group1, group2, user, is_assembly)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
                );
                $stmt->bind_param(
                    'ssissddddiii',
                    $name,
                    $name2,
                    $itemCode,
                    $barcode,
                    $info,
                    $market,
                    $cost,
                    $price1,
                    $price2,
                    $groupId,
                    $this->userId,
                    $assembly
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException('save_failed');
                }
                $localId = (int) $this->conn->insert_id;
                $stmt->close();
                kody_sync_item_units($this->conn, $localId, $unitRows);
                $this->remember('item', $sourceId, $localId);
                $this->conn->commit();
            } catch (Throwable $e) {
                $this->conn->rollback();
                $failed++;
                $this->note('تعذّر حفظ الصنف ' . $name);
                continue;
            }

            $names['active'][$name] = $localId;
            $names['all'][$name] = $localId;
            $names['keys'][$this->nameKey($name)] = $localId;
            $itemMap[$sourceId] = $localId;
            $this->takenBarcodes[$barcode] = 1;
            foreach ($unitRows as $unitRow) {
                $unitBarcode = trim((string) $unitRow['barcode']);
                if ($unitBarcode !== '') {
                    $this->takenBarcodes[$unitBarcode] = 1;
                }
            }
            $nextCode++;
            $added++;
        }

        if ($noGroup > 0) {
            $this->note($noGroup . ' صنف اتحطوا في مجموعة بدون مجموعة');
        }
        if ($barcodeChanged > 0) {
            $this->note($barcodeChanged . ' باركود اتغيّر لأنه فاضي أو مستخدم قبل كده');
        }

        return $this->result('الأصناف', $added, $skipped, $failed);
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    private function importParties(string $kind): array
    {
        $isCustomer = $kind === 'customer';
        $parentCode = $isCustomer ? '122' : '211';
        $skyCode = $isCustomer ? '01/1/3' : '02/1/1';
        $skyName = $isCustomer ? 'العملاء' : 'الموردين';
        $label = $isCustomer ? 'العملاء' : 'الموردين';

        $parent = $this->accountByCode($parentCode);
        if ($parent === null) {
            throw new RuntimeException('حساب ' . $skyName . ' مش موجود في كودي');
        }

        $accounts = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(acc_id AS int) AS acc_id,
                   CAST(ISNULL(acc_parent_id, 0) AS int) AS parent_id,
                   acc_code AS acc_code,
                   acc_name AS acc_name,
                   CAST(ISNULL(is_basic_acc, 0) AS int) AS is_basic,
                   CAST(ISNULL(pay_by_cash_only, 0) AS int) AS cash_only,
                   CAST(ISNULL(stoped, 0) AS int) AS stoped,
                   tel1 AS tel1,
                   tel2 AS tel2,
                   street AS street
            FROM myacc_head
        ", ['acc_id', 'parent_id', 'acc_code', 'acc_name', 'is_basic', 'cash_only', 'stoped', 'tel1', 'tel2', 'street']);

        $rootId = 0;
        $byId = [];
        $children = [];
        foreach ($accounts as $account) {
            $id = (int) $account['acc_id'];
            $byId[$id] = $account;
            $children[(int) $account['parent_id']][] = $id;
            if ($account['acc_code'] === $skyCode || $account['acc_name'] === $skyName) {
                $rootId = $id;
            }
        }
        if ($rootId < 1) {
            throw new RuntimeException('مش لاقي حساب ' . $skyName . ' في Sky Soft');
        }

        $wanted = [];
        $stack = $children[$rootId] ?? [];
        while ($stack !== []) {
            $id = array_pop($stack);
            if (isset($wanted[$id]) || !isset($byId[$id])) {
                continue;
            }
            $wanted[$id] = true;
            foreach ($children[$id] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }

        $partyTable = $isCustomer ? 'myam' : 'mymow';
        $linked = SkySoftSqlServer::select($this->cfg, "
            SELECT CAST(acc_id AS int) AS acc_id
            FROM {$partyTable}
            WHERE ISNULL(acc_id, 0) > 0
        ", ['acc_id']);
        foreach ($linked as $link) {
            $wanted[(int) $link['acc_id']] = true;
        }

        $map = $this->loadMap($kind);
        $existing = $this->accountsByName();
        $codes = $this->accountCodes();
        $added = 0;
        $skipped = 0;
        $failed = 0;

        foreach (array_keys($wanted) as $sourceId) {
            if (!isset($byId[$sourceId])) {
                continue;
            }
            $account = $byId[$sourceId];
            if ((int) $account['is_basic'] === 1) {
                continue;
            }
            if ((int) $account['stoped'] === 1) {
                $skipped++;
                continue;
            }
            $name = $this->partyName($account['acc_name']);
            if ($name === '') {
                $failed++;
                $this->note('حساب من غير اسم رقم ' . $sourceId);
                continue;
            }

            if (isset($map[$sourceId]) && isset($existing['ids'][$map[$sourceId]])) {
                $localId = $map[$sourceId];
                $this->repairTruncatedParty($localId, $name, (int) $account['cash_only'] === 1 ? 1 : 0, $existing);
                if (isset($existing['names'][$name]) && $existing['names'][$name] !== $localId) {
                    $this->remember($kind, $sourceId, $existing['names'][$name]);
                    $map[$sourceId] = $existing['names'][$name];
                }
                $skipped++;
                continue;
            }

            if (isset($existing['names'][$name])) {
                $localId = $existing['names'][$name];
                $this->remember($kind, $sourceId, $localId);
                $map[$sourceId] = $localId;
                $skipped++;
                continue;
            }

            $code = $this->nextAccountCode($parent['code'], $codes);
            $phone = $this->cut($account['tel1'] !== '' ? $account['tel1'] : $account['tel2'], 200);
            $address = $this->cut($account['street'], 200);
            $cashOnly = (int) $account['cash_only'] === 1 ? 1 : 0;
            $isBasic = 0;
            $rentable = 0;
            $isFund = 0;
            $isStock = 0;
            $secret = 0;
            $priceList = 1;
            $parentId = $parent['id'];
            $accKind = (int) $parent['kind'];

            $stmt = $this->conn->prepare(
                'INSERT INTO acc_head (code, aname, is_basic, rentable, is_fund, parent_id, is_stock, secret, kind, phone, address, price_list, cash_only)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'ssiiiiiiissii',
                $code,
                $name,
                $isBasic,
                $rentable,
                $isFund,
                $parentId,
                $isStock,
                $secret,
                $accKind,
                $phone,
                $address,
                $priceList,
                $cashOnly
            );
            if (!$stmt->execute()) {
                $stmt->close();
                $failed++;
                $this->note('تعذّر حفظ ' . $name);
                continue;
            }
            $localId = (int) $this->conn->insert_id;
            $stmt->close();
            $existing['names'][$name] = $localId;
            $existing['ids'][$localId] = true;
            $codes[$code] = true;
            $this->remember($kind, $sourceId, $localId);
            $added++;
        }

        return $this->result($label, $added, $skipped, $failed);
    }

    /**
     * @param list<array<string,string>> $sourceUnits
     * @param array<string,int> $unitIds
     * @return list<array<string,mixed>>
     */
    private function buildUnitRows(array $sourceUnits, array &$unitIds, int &$barcodeChanged): array
    {
        if ($sourceUnits === []) {
            $sourceUnits[] = [
                'unit_name' => 'قطعة',
                'unit_convert' => '1',
                'is_basic' => '1',
                'barcode' => '',
                'price1' => '0',
                'price2' => '0',
                'market_price' => '0',
                'cost_price' => '0',
            ];
        }

        $baseIndex = 0;
        foreach ($sourceUnits as $i => $unit) {
            if ((int) $unit['is_basic'] === 1) {
                $baseIndex = $i;
                break;
            }
            if ((float) $unit['unit_convert'] === 1.0) {
                $baseIndex = $i;
            }
        }

        $rows = [];
        $seenUnit = [];
        $seenVal = [];
        foreach ($sourceUnits as $i => $unit) {
            $unitName = $this->cut($unit['unit_name'] !== '' ? $unit['unit_name'] : 'قطعة', 60);
            $unitId = $this->ensureUnit($unitName, $unitIds);
            $uVal = $i === $baseIndex ? 1.0 : (float) $unit['unit_convert'];
            if ($uVal <= 0) {
                $uVal = 1.0;
            }
            $valKey = number_format($uVal, 3, '.', '');
            if (isset($seenUnit[$unitId]) || isset($seenVal[$valKey])) {
                continue;
            }
            $seenUnit[$unitId] = true;
            $seenVal[$valKey] = true;

            $barcode = trim($unit['barcode']);
            if ($barcode !== '' && (isset($this->takenBarcodes[$barcode]) || strlen($barcode) > 20)) {
                $barcode = $this->takeBarcode();
                $barcodeChanged++;
            } elseif ($barcode !== '') {
                $this->takenBarcodes[$barcode] = 1;
            }

            $rows[] = [
                'iu_id' => 0,
                'unit_id' => $unitId,
                'u_val' => $valKey,
                'barcode' => $barcode,
                'cost' => (float) $unit['cost_price'],
                'price1' => (float) $unit['price1'],
                'price2' => (float) $unit['price2'],
                'price3' => (float) $unit['market_price'],
            ];
        }

        $hasBase = false;
        foreach ($rows as $row) {
            if ($row['u_val'] === '1.000') {
                $hasBase = true;
                break;
            }
        }
        if (!$hasBase && $rows !== []) {
            $rows[0]['u_val'] = '1.000';
        }

        return $rows;
    }

    /** @param array<string,int> $unitIds */
    private function ensureUnit(string $name, array &$unitIds): int
    {
        $key = $this->unitKey($name);
        if (isset($unitIds[$key])) {
            return $unitIds[$key];
        }
        $stmt = $this->conn->prepare('INSERT INTO myunits (uname) VALUES (?)');
        $stmt->bind_param('s', $name);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('تعذّر حفظ الوحدة ' . $name);
        }
        $id = (int) $this->conn->insert_id;
        $stmt->close();
        $unitIds[$key] = $id;
        return $id;
    }

    /** @param array<string,int> $groupsByName */
    private function ensureGroup(string $name, array &$groupsByName): int
    {
        if (isset($groupsByName[$name])) {
            return $groupsByName[$name];
        }
        $parent = 0;
        $stmt = $this->conn->prepare('INSERT INTO item_group (gname, parent, user) VALUES (?, ?, ?)');
        $stmt->bind_param('sii', $name, $parent, $this->userId);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('تعذّر حفظ مجموعة بدون مجموعة');
        }
        $id = (int) $this->conn->insert_id;
        $stmt->close();
        $groupsByName[$name] = $id;
        return $id;
    }

    /** @return array<int,int> */
    private function loadMap(string $entity): array
    {
        $map = [];
        $stmt = $this->conn->prepare('SELECT source_id, local_id FROM sky_soft_map WHERE entity = ?');
        $stmt->bind_param('s', $entity);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $map[(int) $row['source_id']] = (int) $row['local_id'];
        }
        $stmt->close();
        return $map;
    }

    private function remember(string $entity, int $sourceId, int $localId): void
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO sky_soft_map (entity, source_id, local_id, updated_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE local_id = VALUES(local_id), updated_at = VALUES(updated_at)'
        );
        $stmt->bind_param('sii', $entity, $sourceId, $localId);
        $stmt->execute();
        $stmt->close();
    }

    /** @param array{names:array<string,int>,ids:array<int,bool>} $existing */
    private function repairTruncatedParty(int $localId, string $name, int $cashOnly, array &$existing): void
    {
        $stmt = $this->conn->prepare('SELECT aname FROM acc_head WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $localId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $current = (string) ($row['aname'] ?? '');
        if ($current === $name || !str_ends_with($current, '?')) {
            return;
        }
        $prefix = substr($current, 0, -1);
        if ($current !== '?' && ($prefix === '' || !str_starts_with($name, $prefix))) {
            return;
        }
        if (isset($existing['names'][$name]) && $existing['names'][$name] !== $localId) {
            return;
        }

        $stmt = $this->conn->prepare('UPDATE acc_head SET aname = ?, cash_only = ? WHERE id = ?');
        $stmt->bind_param('sii', $name, $cashOnly, $localId);
        $stmt->execute();
        $stmt->close();
        unset($existing['names'][$current]);
        $existing['names'][$name] = $localId;
    }

    /** @param array<string,int> $existing */
    private function repairTruncatedGroup(int $localId, string $name, int $parentLocal, array &$existing): void
    {
        $stmt = $this->conn->prepare('SELECT gname FROM item_group WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $localId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $current = (string) ($row['gname'] ?? '');
        if ($current === $name || !str_ends_with($current, '?')) {
            return;
        }
        $prefix = substr($current, 0, -1);
        if ($current !== '?' && ($prefix === '' || !str_starts_with($name, $prefix))) {
            return;
        }
        if (isset($existing[$name]) && $existing[$name] !== $localId) {
            return;
        }

        $stmt = $this->conn->prepare('UPDATE item_group SET gname = ?, parent = ? WHERE id = ?');
        $stmt->bind_param('sii', $name, $parentLocal, $localId);
        $stmt->execute();
        $stmt->close();
        unset($existing[$current]);
        $existing[$name] = $localId;
    }

    /** @return array<string,int> */
    private function groupIdsByName(): array
    {
        $out = [];
        $res = $this->conn->query('SELECT id, gname FROM item_group WHERE isdeleted = 0');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $out[(string) $row['gname']] = (int) $row['id'];
            }
        }
        return $out;
    }

    private function groupExists(int $id): bool
    {
        $stmt = $this->conn->prepare('SELECT id FROM item_group WHERE id = ? AND isdeleted = 0 LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    private function itemExists(int $id): bool
    {
        $stmt = $this->conn->prepare('SELECT id FROM myitems WHERE id = ? AND isdeleted = 0 LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    /** @return array{active:array<string,int>,all:array<string,int>,keys:array<string,int>} */
    private function itemNames(): array
    {
        $active = [];
        $all = [];
        $keys = [];
        $res = $this->conn->query('SELECT id, iname, isdeleted FROM myitems');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $name = (string) $row['iname'];
                $all[$name] = (int) $row['id'];
                $keys[$this->nameKey($name)] = (int) $row['id'];
                if ((int) $row['isdeleted'] === 0) {
                    $active[$name] = (int) $row['id'];
                }
            }
        }
        return ['active' => $active, 'all' => $all, 'keys' => $keys];
    }

    private function nameKey(string $name): string
    {
        return mb_strtolower(trim($name), 'UTF-8');
    }

    private function uniqueItemName(string $name, string $suffix, array $used): string
    {
        $base = $this->cut($name . ' - ' . $suffix, 200);
        if (!isset($used[$this->nameKey($base)])) {
            return $base;
        }
        for ($i = 2; $i < 50; $i++) {
            $candidate = $this->cut($base . ' ' . $i, 200);
            if (!isset($used[$this->nameKey($candidate)])) {
                return $candidate;
            }
        }
        return $this->cut($base . ' ' . bin2hex(random_bytes(2)), 200);
    }

    private function nextItemCode(): int
    {
        $row = $this->conn->query('SELECT COALESCE(MAX(code), 0) AS max_code FROM myitems')->fetch_assoc();
        return ((int) ($row['max_code'] ?? 0)) + 1;
    }

    private function loadBarcodes(): void
    {
        $this->takenBarcodes = [];
        $max = 0;
        $res = $this->conn->query("SELECT barcode FROM myitems WHERE isdeleted = 0 AND barcode IS NOT NULL AND barcode <> ''");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $barcode = trim((string) $row['barcode']);
                $this->takenBarcodes[$barcode] = 1;
                if (ctype_digit($barcode)) {
                    $max = max($max, (int) $barcode);
                }
            }
        }
        $res = $this->conn->query(
            "SELECT iu.unit_barcode
             FROM item_units iu
             INNER JOIN myitems m ON m.id = iu.item_id
             WHERE m.isdeleted = 0 AND COALESCE(iu.isdeleted, 0) = 0 AND iu.unit_barcode <> ''"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $barcode = trim((string) $row['unit_barcode']);
                $this->takenBarcodes[$barcode] = 1;
                if (ctype_digit($barcode)) {
                    $max = max($max, (int) $barcode);
                }
            }
        }
        if (function_exists('kody_barcodes_unit_ready') && kody_barcodes_unit_ready($this->conn)) {
            $res = $this->conn->query(
                "SELECT xb.barcode
                 FROM barcodes xb
                 INNER JOIN myitems m ON m.id = xb.item_id
                 WHERE m.isdeleted = 0 AND COALESCE(xb.isdeleted, 0) = 0 AND xb.barcode <> ''"
            );
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $barcode = trim((string) $row['barcode']);
                    $this->takenBarcodes[$barcode] = 1;
                    if (ctype_digit($barcode)) {
                        $max = max($max, (int) $barcode);
                    }
                }
            }
        }
        $this->nextBarcodeNum = $max + 1;
    }

    private function takeBarcode(): string
    {
        do {
            $candidate = (string) $this->nextBarcodeNum;
            $this->nextBarcodeNum++;
        } while (isset($this->takenBarcodes[$candidate]));
        $this->takenBarcodes[$candidate] = 1;
        return $candidate;
    }

    /** @return array<string,int> */
    private function unitIdsByName(): array
    {
        $out = [];
        $res = $this->conn->query('SELECT id, uname FROM myunits WHERE COALESCE(isdeleted, 0) = 0');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $out[$this->unitKey((string) $row['uname'])] = (int) $row['id'];
            }
        }
        return $out;
    }

    private function unitKey(string $name): string
    {
        $name = trim(str_replace('ـ', '', $name));
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        if ($name === 'قطعة') {
            return 'قطعه';
        }
        return $name;
    }

    /** @return array{id:int,code:string,kind:string}|null */
    private function accountByCode(string $code): ?array
    {
        $stmt = $this->conn->prepare('SELECT id, code, kind FROM acc_head WHERE code = ? AND COALESCE(isdeleted, 0) = 0 LIMIT 1');
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'kind' => (string) ($row['kind'] ?? ''),
        ];
    }

    /** @return array{names:array<string,int>,ids:array<int,bool>} */
    private function accountsByName(): array
    {
        $names = [];
        $ids = [];
        $res = $this->conn->query('SELECT id, aname FROM acc_head WHERE COALESCE(isdeleted, 0) = 0');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $names[(string) $row['aname']] = (int) $row['id'];
                $ids[(int) $row['id']] = true;
            }
        }
        return ['names' => $names, 'ids' => $ids];
    }

    /** @return array<string,bool> */
    private function accountCodes(): array
    {
        $codes = [];
        $res = $this->conn->query('SELECT code FROM acc_head');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $codes[(string) $row['code']] = true;
            }
        }
        return $codes;
    }

    /** @param array<string,bool> $codes */
    private function nextAccountCode(string $parentCode, array $codes): string
    {
        $max = 0;
        $width = 3;
        foreach (array_keys($codes) as $code) {
            if ($code === $parentCode || !str_starts_with($code, $parentCode)) {
                continue;
            }
            $suffix = substr($code, strlen($parentCode));
            if ($suffix === '' || !ctype_digit($suffix)) {
                continue;
            }
            $max = max($max, (int) $suffix);
            $width = max($width, strlen($suffix));
        }
        do {
            $max++;
            $candidate = $parentCode . str_pad((string) $max, $width, '0', STR_PAD_LEFT);
        } while (isset($codes[$candidate]));
        return $candidate;
    }

    private function partyName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/^(عملاء|موردين)\s*[-–:]\s*/u', '', $name) ?? $name;
        return $this->cut(trim($name), 50);
    }

    private function cut(string $value, int $max): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (mb_strlen($value, 'UTF-8') <= $max) {
            return $value;
        }
        return mb_substr($value, 0, $max, 'UTF-8');
    }

    private function note(string $text): void
    {
        if (count($this->notes) < 12) {
            $this->notes[] = $text;
        }
    }

    /** @return array{ok:bool,message:string,added:int,skipped:int,failed:int,notes:list<string>} */
    private function result(string $label, int $added, int $skipped, int $failed): array
    {
        $ok = $failed === 0;
        $message = 'تم نقل ' . $label . ': اتضاف ' . $added . '، واتساب ' . $skipped . '، وفشل ' . $failed;
        return [
            'ok' => $ok,
            'message' => $message,
            'added' => $added,
            'skipped' => $skipped,
            'failed' => $failed,
            'notes' => $this->notes,
        ];
    }
}

<?php
/**
 * يصلّح أسماء المجموعات اللي اتنقلت مقطوعة قبل إصلاح قراءة العربي.
 * بيحدّث الصفوف المربوطة، ولو أكتر من مجموعة اتربطت بنفس الصف بيضيف الناقص.
 */
require dirname(__DIR__) . '/includes/connect.php';
require dirname(__DIR__) . '/classes/SkySoftSqlServer.php';

$cfg = SkySoftSqlServer::load($conn);
$rows = SkySoftSqlServer::select($cfg, 'SELECT CAST(group_id AS int) AS source_id, group_name AS gname, CAST(ISNULL(parent_id, 0) AS int) AS parent_id FROM mygroups', ['source_id', 'gname', 'parent_id']);

$byId = [];
foreach ($rows as $row) {
    $byId[(int) $row['source_id']] = $row;
}

$map = [];
$res = $conn->query("SELECT source_id, local_id FROM sky_soft_map WHERE entity = 'group'");
while ($row = $res->fetch_assoc()) {
    $map[(int) $row['source_id']] = (int) $row['local_id'];
}

$names = [];
$res = $conn->query('SELECT id, gname FROM item_group WHERE isdeleted = 0');
while ($row = $res->fetch_assoc()) {
    $names[(string) $row['gname']] = (int) $row['id'];
}

$updated = 0;
$added = 0;
$usedLocal = [];
$pending = $byId;
$userId = 1;

$saveMap = $conn->prepare(
    "INSERT INTO sky_soft_map (entity, source_id, local_id, updated_at)
     VALUES ('group', ?, ?, NOW())
     ON DUPLICATE KEY UPDATE local_id = VALUES(local_id), updated_at = VALUES(updated_at)"
);
$update = $conn->prepare('UPDATE item_group SET gname = ?, parent = ? WHERE id = ?');
$insert = $conn->prepare('INSERT INTO item_group (gname, parent, user) VALUES (?, ?, ?)');

while ($pending !== []) {
    $progress = false;
    foreach ($pending as $sourceId => $row) {
        $parentSource = (int) $row['parent_id'];
        if ($parentSource > 0 && isset($pending[$parentSource])) {
            continue;
        }
        $name = trim((string) $row['gname']);
        $parentLocal = 0;
        if ($parentSource > 0 && isset($map[$parentSource])) {
            $parentLocal = $map[$parentSource];
        }

        $localId = $map[$sourceId] ?? 0;
        if ($localId > 0 && !isset($usedLocal[$localId])) {
            $update->bind_param('sii', $name, $parentLocal, $localId);
            if (!$update->execute()) {
                fwrite(STDERR, "update failed {$sourceId}\n");
                exit(1);
            }
            $usedLocal[$localId] = true;
            $names[$name] = $localId;
            $updated++;
        } elseif (isset($names[$name])) {
            $localId = $names[$name];
            $saveMap->bind_param('ii', $sourceId, $localId);
            $saveMap->execute();
            $map[$sourceId] = $localId;
        } else {
            $insert->bind_param('sii', $name, $parentLocal, $userId);
            if (!$insert->execute()) {
                fwrite(STDERR, "insert failed {$sourceId}\n");
                exit(1);
            }
            $localId = (int) $conn->insert_id;
            $names[$name] = $localId;
            $saveMap->bind_param('ii', $sourceId, $localId);
            $saveMap->execute();
            $map[$sourceId] = $localId;
            $usedLocal[$localId] = true;
            $added++;
        }

        $map[$sourceId] = $localId;
        unset($pending[$sourceId]);
        $progress = true;
    }
    if (!$progress) {
        fwrite(STDERR, "group parent cycle\n");
        exit(1);
    }
}

$saveMap->close();
$update->close();
$insert->close();

echo "updated={$updated} added={$added}\n";

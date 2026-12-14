<?php
require dirname(__DIR__) . '/includes/connect.php';
require dirname(__DIR__) . '/classes/SkySoftSqlServer.php';
$cfg = SkySoftSqlServer::load($conn);
$items = SkySoftSqlServer::select($cfg, 'SELECT CAST(item_id AS int) AS item_id, item_code AS item_code, item_name AS item_name FROM myitems', ['item_id', 'item_code', 'item_name']);
$log = '';
foreach ($items as $item) {
    if (str_contains($item['item_name'], 'ولاعةسخان') || str_contains($item['item_name'], 'kkk')) {
        $log .= $item['item_id'] . ' code=' . $item['item_code'] . ' name=' . $item['item_name'] . ' hex=' . bin2hex($item['item_name']) . PHP_EOL;
        $id = (int) $item['item_id'];
        $stmt = $conn->prepare("SELECT local_id FROM sky_soft_map WHERE entity='item' AND source_id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $map = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $log .= 'mapped=' . ($map['local_id'] ?? 'no') . PHP_EOL;
    }
}
file_put_contents(sys_get_temp_dir() . '/kody_sky_query_errors.txt', $log === '' ? "none\n" : $log);
echo "done\n";

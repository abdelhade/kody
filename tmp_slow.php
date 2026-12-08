<?php
require __DIR__ . '/includes/load_env.php';
$c = new mysqli(env('DB_HOST', 'localhost'), env('DB_USER', 'root'), env('DB_PASS', ''), 'mysql');
$c->query('SET GLOBAL slow_query_log=0');

// الطلب اللي فيه INSERT INTO ot_head هو الحفظ
$thr = $c->query("SELECT thread_id FROM slow_log WHERE sql_text LIKE 'INSERT INTO ot_head%' OR sql_text LIKE 'INSERT INTO `ot_head`%' ORDER BY start_time DESC LIMIT 1")->fetch_row()[0] ?? null;
if (!$thr) {
    $r = $c->query('SELECT thread_id, COUNT(*) n, SUM(TIME_TO_SEC(query_time)) s FROM slow_log GROUP BY thread_id ORDER BY s DESC LIMIT 5');
    while ($row = $r->fetch_assoc()) {
        print_r($row);
    }
    exit("no ot_head insert\n");
}
$row = $c->query("SELECT COUNT(*) n, MIN(start_time) a, MAX(start_time) b, SUM(TIME_TO_SEC(query_time)) total, SUM(rows_examined) ex FROM slow_log WHERE thread_id=$thr")->fetch_assoc();
echo "thread=$thr queries={$row['n']} first={$row['a']} last={$row['b']} sql_total={$row['total']}s rows_examined={$row['ex']}\n\n";

echo "== أبطأ 25 استعلام\n";
$r = $c->query("SELECT TIME_TO_SEC(query_time)*1000 ms, rows_examined ex, LEFT(REPLACE(REPLACE(sql_text,'\n',' '),'  ',' '),230) q FROM slow_log WHERE thread_id=$thr ORDER BY query_time DESC LIMIT 25");
while ($x = $r->fetch_assoc()) {
    printf("%8.1f ms ex=%-7d %s\n", $x['ms'], $x['ex'], $x['q']);
}

echo "\n== مجمّعة حسب شكل الاستعلام\n";
$r = $c->query("SELECT LEFT(REGEXP_REPLACE(REPLACE(sql_text,'\n',' '), '[0-9]+', 'N'), 120) shape, COUNT(*) n, SUM(TIME_TO_SEC(query_time))*1000 ms FROM slow_log WHERE thread_id=$thr GROUP BY shape ORDER BY ms DESC LIMIT 20");
while ($x = $r->fetch_assoc()) {
    printf("%8.1f ms x%-4d %s\n", $x['ms'], $x['n'], $x['shape']);
}

echo "\n== الخط الزمني (فجوات > 50ms = وقت PHP بين الاستعلامات)\n";
$r = $c->query("SELECT start_time, TIME_TO_SEC(query_time)*1000 ms, LEFT(REPLACE(sql_text,'\n',' '),100) q FROM slow_log WHERE thread_id=$thr ORDER BY start_time");
$prevEnd = null;
while ($x = $r->fetch_assoc()) {
    $start = (float) DateTime::createFromFormat('Y-m-d H:i:s.u', $x['start_time'])->format('U.u');
    if ($prevEnd !== null && ($start - $prevEnd) > 0.05) {
        printf("  ---- فجوة %.0f ms قبل: %s\n", ($start - $prevEnd) * 1000, $x['q']);
    }
    $prevEnd = $start + $x['ms'] / 1000;
}

echo "\n== طلبات تانية في نفس الوقت\n";
$r = $c->query("SELECT thread_id, COUNT(*) n, SUM(TIME_TO_SEC(query_time))*1000 ms, MIN(start_time) a, MAX(start_time) b FROM slow_log WHERE start_time BETWEEN DATE_SUB('{$row['a']}', INTERVAL 3 SECOND) AND DATE_ADD('{$row['b']}', INTERVAL 5 SECOND) GROUP BY thread_id ORDER BY a");
while ($x = $r->fetch_assoc()) {
    printf("thread %s: %d queries %.0f ms %s → %s\n", $x['thread_id'], $x['n'], $x['ms'], $x['a'], $x['b']);
}

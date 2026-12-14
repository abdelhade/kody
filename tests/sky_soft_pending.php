<?php
require dirname(__DIR__) . '/includes/connect.php';
echo kody_preferred_dbname(), PHP_EOL;
echo $conn->query('SELECT DATABASE()')->fetch_row()[0], PHP_EOL;
echo 'groups=' . $conn->query('SELECT COUNT(*) FROM item_group')->fetch_row()[0], PHP_EOL;
echo 'map=' . $conn->query("SELECT COUNT(DISTINCT local_id) FROM sky_soft_map WHERE entity='group'")->fetch_row()[0], PHP_EOL;

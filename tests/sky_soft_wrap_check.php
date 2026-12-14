<?php
$columns = ['item_id', 'unit_name_id', 'unit_name', 'unit_convert', 'is_basic', 'barcode', 'price1', 'price2', 'market_price', 'cost_price'];
$sql = "SELECT CAST(d.item_id AS int) AS item_id, CAST(ISNULL(d.unit_name_id, 0) AS int) AS unit_name_id, n.unit_name AS unit_name, CAST(ISNULL(d.unit_convert, 1) AS decimal(18, 3)) AS unit_convert, CAST(ISNULL(d.is_basic_unit, 0) AS int) AS is_basic, u.unit_barcode AS barcode, CAST(ISNULL(u.out_price_0, 0) AS decimal(18, 3)) AS price1, CAST(ISNULL(u.out_price2_0, 0) AS decimal(18, 3)) AS price2, CAST(ISNULL(u.mar_price, 0) AS decimal(18, 3)) AS market_price, CAST(CASE WHEN ISNULL(c.av_price, 0) > 0 THEN c.av_price ELSE ISNULL(c.la_price, 0) END AS decimal(18, 3)) AS cost_price FROM myunits_data d LEFT JOIN myunits u ON u.unit_data_id = d.unit_data_id LEFT JOIN myunits_name n ON n.unit_name_id = d.unit_name_id LEFT JOIN Vvv_units_with_cost_price c ON c.unit_id = u.unit_id";
$parts = ["N'KODYROW'"];
foreach ($columns as $column) {
    $parts[] = "REPLACE(REPLACE(REPLACE(CONVERT(nvarchar(400), ISNULL(q.[" . $column . "], N'')), NCHAR(31), N' '), CHAR(13), N' '), CHAR(10), N' ')";
}
$wrapped = "SET NOCOUNT ON;\r\nSELECT TOP 3 " . implode(" + CHAR(31) + ", $parts) . "\r\nFROM (\r\n" . $sql . "\r\n) q;\r\n";
$file = sys_get_temp_dir() . '/kody_sky_wrap.sql';
file_put_contents($file, $wrapped);
echo $file, PHP_EOL;

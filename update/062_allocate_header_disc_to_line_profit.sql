-- توزيع خصم/إضافات رأس الفاتورة نسبيًا على ربح البنود (حسب det_value / fat_total)
-- ثم تحديث ot_head.profit من مجموع البنود.
-- آمن للتكرار: الربح يُحسب من السعر/التكلفة/خصم السطر + نصيب الرأس.

-- مبيعات / كاشير / عرض سعر / أمر بيع
UPDATE `fat_details` fd
INNER JOIN `ot_head` h
    ON h.`id` = COALESCE(NULLIF(fd.`pro_id`, 0), fd.`fatid`)
SET fd.`profit` = ROUND(
    (COALESCE(fd.`qty_out`, 0) * (COALESCE(fd.`price`, 0) - COALESCE(fd.`cost_price`, 0)))
    - COALESCE(fd.`discount`, 0)
    + CASE
        WHEN COALESCE(h.`fat_total`, 0) > 0 THEN
            (COALESCE(h.`fat_plus`, 0) - COALESCE(h.`fat_disc`, 0))
            * (COALESCE(fd.`det_value`, 0) / h.`fat_total`)
        ELSE 0
      END
, 2)
WHERE h.`pro_tybe` IN (3, 9, 13, 14)
  AND COALESCE(h.`isdeleted`, 0) = 0
  AND COALESCE(fd.`isdeleted`, 0) = 0;

-- مردود مبيعات
UPDATE `fat_details` fd
INNER JOIN `ot_head` h
    ON h.`id` = COALESCE(NULLIF(fd.`pro_id`, 0), fd.`fatid`)
SET fd.`profit` = ROUND(
    -((COALESCE(fd.`qty_in`, 0) * (COALESCE(fd.`price`, 0) - COALESCE(fd.`cost_price`, 0)))
      - COALESCE(fd.`discount`, 0))
    + CASE
        WHEN COALESCE(h.`fat_total`, 0) > 0 THEN
            (COALESCE(h.`fat_plus`, 0) - COALESCE(h.`fat_disc`, 0))
            * (COALESCE(fd.`det_value`, 0) / h.`fat_total`)
        ELSE 0
      END
, 2)
WHERE h.`pro_tybe` = 11
  AND COALESCE(h.`isdeleted`, 0) = 0
  AND COALESCE(fd.`isdeleted`, 0) = 0;

-- مردود كاشير ملابس القديم (نوع 10 + نص مردود مبيعات)
UPDATE `fat_details` fd
INNER JOIN `ot_head` h
    ON h.`id` = COALESCE(NULLIF(fd.`pro_id`, 0), fd.`fatid`)
SET fd.`profit` = ROUND(
    -((COALESCE(fd.`qty_in`, 0) * (COALESCE(fd.`price`, 0) - COALESCE(fd.`cost_price`, 0)))
      - COALESCE(fd.`discount`, 0))
    + CASE
        WHEN COALESCE(h.`fat_total`, 0) > 0 THEN
            (COALESCE(h.`fat_plus`, 0) - COALESCE(h.`fat_disc`, 0))
            * (COALESCE(fd.`det_value`, 0) / h.`fat_total`)
        ELSE 0
      END
, 2)
WHERE h.`pro_tybe` = 10
  AND (h.`info` LIKE '%مردود مبيعات%' OR h.`info` LIKE '%نوع الطلب: مردود%')
  AND COALESCE(h.`isdeleted`, 0) = 0
  AND COALESCE(fd.`isdeleted`, 0) = 0;

-- تجميع ربح الرأس من البنود بعد التوزيع
UPDATE `ot_head` h
INNER JOIN (
    SELECT COALESCE(NULLIF(`pro_id`, 0), `fatid`) AS `invoice_id`,
           ROUND(SUM(COALESCE(`profit`, 0)), 2) AS `tprofit`
    FROM `fat_details`
    WHERE COALESCE(`isdeleted`, 0) = 0
    GROUP BY COALESCE(NULLIF(`pro_id`, 0), `fatid`)
) d ON d.`invoice_id` = h.`id`
SET h.`profit` = d.`tprofit`,
    h.`crtime` = h.`crtime`
WHERE h.`pro_tybe` IN (3, 9, 11, 13, 14)
   OR (h.`pro_tybe` = 10 AND (h.`info` LIKE '%مردود مبيعات%' OR h.`info` LIKE '%نوع الطلب: مردود%'));

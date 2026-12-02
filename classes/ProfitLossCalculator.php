<?php

require_once __DIR__ . '/InvoiceProcessor.php';

class ProfitLossCalculator
{
    private static function decimalAdd(float $left, float $right): float
    {
        if (function_exists('bcadd')) {
            return (float) bcadd((string) $left, (string) $right, 4);
        }
        return $left + $right;
    }

    private static function decimalSubtract(float $left, float $right): float
    {
        if (function_exists('bcsub')) {
            return (float) bcsub((string) $left, (string) $right, 4);
        }
        return $left - $right;
    }

    private static function addDateFilter(string $column, ?string $startDate, ?string $endDateExclusive, &$types, array &$params): string
    {
        $filter = '';
        if ($startDate !== null) {
            $filter .= ' AND ' . $column . ' >= ?';
            $types[] = 's';
            $params[] = $startDate;
        }
        if ($endDateExclusive !== null) {
            $filter .= ' AND ' . $column . ' < ?';
            $types[] = 's';
            $params[] = $endDateExclusive;
        }
        return $filter;
    }

    public static function calculate($conn, ?string $startDate = null, ?string $endDateExclusive = null): array
    {
        $dateParams = [];
        $dateTypes = '';
        $dateParamsArray = [];
        $salesDateFilter = self::addDateFilter(
            'oh.pro_date',
            $startDate,
            $endDateExclusive,
            $dateParams,
            $dateParamsArray
        );

        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN oh.pro_tybe = 9 THEN oh.fat_net ELSE 0 END), 0) AS cashier_sales,
                COALESCE(SUM(CASE WHEN oh.pro_tybe = 3 AND oh.journal_tybe = 3 THEN oh.fat_net ELSE 0 END), 0) AS pos_sales,
                COALESCE(SUM(CASE WHEN oh.pro_tybe = 10 THEN oh.fat_net ELSE 0 END), 0) AS credit_sales,
                COALESCE(SUM(CASE WHEN oh.pro_tybe = 11 THEN oh.fat_net ELSE 0 END), 0) AS returns_total
            FROM ot_head oh
            WHERE oh.isdeleted = 0
            {$salesDateFilter}
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt && count($dateParamsArray) > 0) {
            $stmt->bind_param(implode('', $dateParams), ...$dateParamsArray);
        }
        $stmt->execute();
        $sales = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $cashierSales = (float) ($sales['cashier_sales'] ?? 0);
        $posSales = (float) ($sales['pos_sales'] ?? 0);
        $creditSales = (float) ($sales['credit_sales'] ?? 0);
        $returns = (float) ($sales['returns_total'] ?? 0);

        $grossSales = self::decimalAdd(
            $cashierSales,
            self::decimalAdd($posSales, $creditSales)
        );
        $netSales = self::decimalSubtract($grossSales, $returns);

        $salesType = InvoiceProcessor::INVOICE_TYPES['SALES'];
        $posType = InvoiceProcessor::INVOICE_TYPES['POS'];
        $salesReturnType = InvoiceProcessor::INVOICE_TYPES['SALES_RETURN'];
        $costType = InvoiceProcessor::ACCOUNTING_TYPES['COST_OF_SALES'];

        $journalParams = [$startDate, $endDateExclusive];
        $journalWhere = '';
        $journalTypes = '';
        $journalValues = [];
        if ($startDate !== null) {
            $journalWhere .= ' AND je.crtime >= ?';
            $journalTypes .= 's';
            $journalValues[] = $startDate;
        }
        if ($endDateExclusive !== null) {
            $journalWhere .= ' AND je.crtime < ?';
            $journalTypes .= 's';
            $journalValues[] = $endDateExclusive;
        }

        $revSql = "
            SELECT
                COALESCE(SUM(je.credit), 0) AS total_credit,
                COALESCE(SUM(je.debit), 0) AS total_debit
            FROM journal_entries je
            INNER JOIN acc_head ah ON je.account_id = ah.id
            LEFT JOIN journal_heads jh ON jh.id = je.journal_id AND jh.isdeleted = 0
            WHERE ah.code LIKE '32%'
              AND ah.is_basic = 0
              AND ah.isdeleted = 0
              AND je.isdeleted = 0
              {$journalWhere}
              AND COALESCE(jh.pro_tybe, 0) <> ?
              AND NOT EXISTS (
                  SELECT 1 FROM ot_head oh
                  WHERE oh.isdeleted = 0
                    AND oh.pro_tybe IN (?, ?, ?)
                    AND (
                        oh.id = jh.op_id
                        OR oh.id = je.op_id
                        OR oh.id = je.op2
                    )
              )
        ";
        $stmt = $conn->prepare($revSql);
        $types = $journalTypes . 'iiii';
        $values = array_merge($journalValues, [$costType, $salesType, $posType, $salesReturnType]);
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        $rev = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $otherRevenues = self::decimalSubtract(
            (float) ($rev['total_credit'] ?? 0),
            (float) ($rev['total_debit'] ?? 0)
        );
        if ($otherRevenues < 0) {
            $otherRevenues = 0.0;
        }

        $revenueTotal = self::decimalAdd($netSales, $otherRevenues);

        $purchaseTypesParams = [];
        $purchaseTypes = [];
        $purchaseTypesValues = [];
        $purchaseDateFilter = self::addDateFilter(
            'oh.pro_date',
            $startDate,
            $endDateExclusive,
            $purchaseTypes,
            $purchaseTypesValues
        );
        $stmt = $conn->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN oh.pro_tybe IN (1, 4) THEN oh.fat_net ELSE 0 END), 0) AS gross_purchases,
                COALESCE(SUM(CASE WHEN oh.pro_tybe = 2 THEN oh.fat_net ELSE 0 END), 0) AS purchase_returns
            FROM ot_head oh
            WHERE oh.isdeleted = 0
            {$purchaseDateFilter}
        ");
        if (count($purchaseTypesValues) > 0) {
            $stmt->bind_param(implode('', $purchaseTypes), ...$purchaseTypesValues);
        }
        $stmt->execute();
        $purchases = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $netPurchases = self::decimalSubtract(
            (float) ($purchases['gross_purchases'] ?? 0),
            (float) ($purchases['purchase_returns'] ?? 0)
        );

        // تاريخ قيد التكلفة من رأس القيد (jdate = تاريخ الفاتورة)، مش crtime وقت الإنشاء/إعادة البناء
        $cogsTypes = [];
        $cogsValues = [];
        $cogsDateFilter = self::addDateFilter(
            'jh.jdate',
            $startDate,
            $endDateExclusive,
            $cogsTypes,
            $cogsValues
        );
        $stmt = $conn->prepare("
            SELECT
                COALESCE(SUM(je.debit), 0) AS total_debit,
                COALESCE(SUM(je.credit), 0) AS total_credit
            FROM journal_entries je
            INNER JOIN acc_head ah ON je.account_id = ah.id
            INNER JOIN journal_heads jh ON jh.id = je.journal_id AND jh.isdeleted = 0
            WHERE ah.code LIKE '42%'
              AND ah.is_basic = 0
              AND ah.isdeleted = 0
              AND je.isdeleted = 0
              {$cogsDateFilter}
        ");
        if (count($cogsValues) > 0) {
            $stmt->bind_param(implode('', $cogsTypes), ...$cogsValues);
        }
        $stmt->execute();
        $cogs = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $netCostOfSales = self::decimalSubtract(
            (float) ($cogs['total_debit'] ?? 0),
            (float) ($cogs['total_credit'] ?? 0)
        );
        $costOfSales = $netCostOfSales;
        if ($costOfSales < 0) {
            $costOfSales = 0.0;
        }

        $expenseTypes = [];
        $expenseValues = [];
        $expenseDateFilter = self::addDateFilter(
            'je.crtime',
            $startDate,
            $endDateExclusive,
            $expenseTypes,
            $expenseValues
        );
        $stmt = $conn->prepare("
            SELECT
                COALESCE(SUM(je.debit), 0) AS total_debit,
                COALESCE(SUM(je.credit), 0) AS total_credit
            FROM journal_entries je
            INNER JOIN acc_head ah ON je.account_id = ah.id
            WHERE ah.code LIKE '44%'
              AND ah.is_basic = 0
              AND ah.isdeleted = 0
              AND je.isdeleted = 0
              {$expenseDateFilter}
        ");
        if (count($expenseValues) > 0) {
            $stmt->bind_param(implode('', $expenseTypes), ...$expenseValues);
        }
        $stmt->execute();
        $expenses = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $totalExpenses = self::decimalSubtract(
            (float) ($expenses['total_debit'] ?? 0),
            (float) ($expenses['total_credit'] ?? 0)
        );
        if ($totalExpenses < 0) {
            $totalExpenses = 0.0;
        }

        $effectiveCogs = $costOfSales > 0.001 ? $costOfSales : $netPurchases;
        $grossProfit = self::decimalSubtract($revenueTotal, $effectiveCogs);
        $netProfit = self::decimalSubtract($grossProfit, $totalExpenses);

        return [
            'cashier_sales' => $cashierSales,
            'pos_sales' => $posSales,
            'credit_sales' => $creditSales,
            'returns' => $returns,
            'gross_sales' => $grossSales,
            'net_sales' => $netSales,
            'other_revenues' => $otherRevenues,
            'revenue_total' => $revenueTotal,
            'net_purchases' => $netPurchases,
            'cost_of_sales' => $costOfSales,
            'net_cost_of_sales' => $netCostOfSales,
            'effective_cogs' => $effectiveCogs,
            'total_expenses' => $totalExpenses,
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
        ];
    }
}

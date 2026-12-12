<?php
defined('ABSPATH') || exit;

$source_rows = [
    'فواتير العقود' => $summary->sources['contracts'],
    'فواتير الخدمات الإضافية' => $summary->sources['extras'],
];
$student_rows = [];
foreach ($summary->students as $student) {
    $student_rows[] = (array) $student;
}
$common = [
    'total_invoiced' => 'صافي المفوتر', 'total_paid' => 'المدفوع',
    'remaining' => 'المتبقي', 'overdue' => 'المتأخر',
];
$tables = [
    ['مصادر الالتزامات المالية', 'المصدر', $source_rows, [
        'gross' => 'الإجمالي', 'discount' => 'الخصومات', 'adjustment' => 'صافي الإشعارات',
    ] + $common],
    ['التحليل المالي على مستوى الطلاب', 'الطالب', $student_rows, [
        'contracts' => 'صافي العقود', 'extras' => 'فواتير إضافية',
    ] + $common],
];
$previous = (float) $summary->previous_balance;
foreach ($tables as [$heading, $first, $rows, $columns]):
    $totals = [];
    foreach ($columns as $key => $label) {
        $totals[$key] = array_sum(array_column($rows, $key));
    }
    $totals['remaining'] += $previous;
    $totals['overdue'] += max(0, $previous);
    if (round($previous, 2) != 0) {
        $rows['رصيد السنوات السابقة'] = ['remaining' => $previous, 'overdue' => max(0, $previous)];
    }
    ?>
    <section class="os-hub-breakdown">
        <h4><?php echo esc_html($heading); ?> (د.أ)</h4>
        <div class="os-hub-table-wrap">
            <table class="widefat striped">
                <thead><tr>
                    <th><?php echo esc_html($first); ?></th>
                    <?php foreach ($columns as $label): ?><th><?php echo esc_html($label); ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows + ['الإجمالي' => $totals] as $name => $row): ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($row['student_name'] ?? $name); ?></th>
                        <?php foreach ($columns as $key => $label): ?>
                            <td dir="ltr" class="<?php echo esc_attr($key); ?>"><?php echo isset($row[$key]) ? number_format($row[$key], 2) : '—'; ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>
<?php
$checks = [
    'مجموع أرصدة الطلاب والخدمات العامة والرصيد السابق' => $totals['remaining'],
    'الرصيد المحفوظ في الملخص' => $summary->snapshot_balance,
];
foreach ($checks as $label => $value):
    $difference = round($summary->current_balance - $value, 2);
    if ($difference == 0) continue;
    ?>
    <p class="notice notice-warning inline" role="alert">
        فرق بين رصيد العائلة و<?php echo esc_html($label); ?> بمقدار
        <bdi><?php echo number_format(abs($difference), 2); ?></bdi> د.أ. يرجى مراجعة كشف الحساب.
    </p>
<?php endforeach; ?>

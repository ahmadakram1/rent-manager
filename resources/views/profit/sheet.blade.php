@php
    $fields = [
        \App\Support\PrintDocument::field('From', 'من', $from),
        \App\Support\PrintDocument::field('To', 'إلى', $to),
    ];

    foreach ($rows as $index => $row) {
        if ($index > 0) {
            $fields[] = \App\Support\PrintDocument::rule();
        }
        $fields[] = \App\Support\PrintDocument::field('Property', 'العقار', $row['name']);
        $fields[] = \App\Support\PrintDocument::field('Income', 'الدخل', $row['income']);
        $fields[] = \App\Support\PrintDocument::field('Expenses', 'المصروفات', $row['expenses']);
        foreach ($row['expense_lines'] as $line) {
            $fields[] = \App\Support\PrintDocument::field('Expense', 'مصروف', $line['date'].' — '.$line['title'].' — '.$line['amount']);
        }
        $fields[] = \App\Support\PrintDocument::field('Service contracts', 'عقود الخدمة المسددة', $row['services']);
        foreach ($row['service_lines'] as $line) {
            $fields[] = \App\Support\PrintDocument::field('Service', 'عقد خدمة', $line['title'].' — '.$line['amount']);
        }
        $fields[] = \App\Support\PrintDocument::field('Net', 'الصافي', $row['net']);
    }

    if ($rows === []) {
        $fields[] = \App\Support\PrintDocument::field('Activity', 'الحركة', 'لا حركة في هذه الفترة.');
    }

    if ($rows !== []) {
        $fields[] = \App\Support\PrintDocument::rule();
    }

    $fields[] = \App\Support\PrintDocument::field('Total income', 'مجموع الدخل', $totals['income']);
    $fields[] = \App\Support\PrintDocument::field('Total expenses', 'مجموع المصروفات', $totals['expenses']);
    $fields[] = \App\Support\PrintDocument::field('Total services', 'مجموع عقود الخدمة', $totals['services']);
    $fields[] = \App\Support\PrintDocument::field('Total net', 'الصافي', $totals['net']);
@endphp
@include('prints.bilingual', [
    'title_ar' => 'تقرير الربح',
    'title_en' => 'Profit report',
    'fields' => $fields,
])

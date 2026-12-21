@php
    $periodParam = $period ?? ($filters['period'] ?? request('period'));
    $propertyParam = $propertyId ?? ($filters['property_id'] ?? request('property_id'));
    $sharedQuery = array_filter(['period' => $periodParam, 'property_id' => $propertyParam], fn ($v) => $v !== null && $v !== '');
    $debtQuery = array_filter(['property_id' => $propertyParam], fn ($v) => $v !== null && $v !== '');
    $openInvoices = $actionCenter['counts']['open_invoices'] ?? 0;
    $debtBadge = ($actionCenter['counts']['overdue_debts'] ?? 0) + ($actionCenter['counts']['unsettled'] ?? 0);
@endphp
<x-ui.stepper-tabs :steps="[
    [
        'url' => route('manage.meter-readings.index', $sharedQuery),
        'pattern' => 'manage.meter-readings.*',
        'label' => 'Chốt số & AI',
        'badge' => 0
    ],
    [
        'url' => route('manage.invoices.index', $sharedQuery),
        'pattern' => 'manage.invoices.*',
        'label' => 'Sổ phiếu thu',
        'badge' => $openInvoices,
        'badgeTone' => 'bg-amber-100 text-amber-800'
    ],
    [
        'url' => route('manage.debts.index', $debtQuery),
        'pattern' => ['manage.debts.*', 'manage.contracts.settlement.*'],
        'label' => 'Công nợ & Tất toán',
        'badge' => $debtBadge,
        'badgeTone' => 'bg-rose-100 text-rose-700'
    ]
]" />

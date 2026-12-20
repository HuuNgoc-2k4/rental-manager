@include('partials.tabs', ['tabs' => [
    ['manage.meter-readings.index', ['manage.meter-readings.*', 'manage.invoices.*'], 'Thu tiền'],
    ['manage.debts.index', ['manage.debts.*', 'manage.contracts.settlement.*'], 'Công nợ']
]])

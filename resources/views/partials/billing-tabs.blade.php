@include('partials.tabs', ['tabs' => [
    ['manage.meter-readings.index', 'manage.meter-readings.*', '1. Chốt chỉ số'],
    ['manage.invoices.index', 'manage.invoices.*', '2. Phiếu thu'],
    ['manage.debts.index', ['manage.debts.*', 'manage.contracts.settlement.*'], '3. Công nợ']
]])

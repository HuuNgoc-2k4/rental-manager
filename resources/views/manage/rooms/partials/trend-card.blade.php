{{--
    Biểu đồ cột chồng chi phí các kỳ gần nhất của hợp đồng đang thuê (Chart.js, có tooltip chạm mượt trên mobile).

    @param array $trend  từ InvoiceService::getTrend, kỳ cũ nhất trước
--}}
@php
    $shortVnd = function (int $amount): string {
        if ($amount >= 1000000) {
            return rtrim(rtrim(number_format($amount / 1000000, 1, ',', ''), '0'), ',').'tr';
        }

        return $amount >= 1000 ? round($amount / 1000).'k' : (string) $amount;
    };
    $vnd = fn ($amount) => number_format((int) $amount, 0, ',', '.').' đ';
    $periods = collect($trend);
    $average = (int) round($periods->avg('total'));
    $last = $periods->last();
    $previous = $periods->count() > 1 ? $periods->slice(-2, 1)->first() : null;
    $delta = ($previous && $previous['total'] > 0) ? (int) round(($last['total'] - $previous['total']) / $previous['total'] * 100) : null;
    $chartId = 'trend-chart-'.uniqid();
@endphp
<div class="card p-4 sm:p-5">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="section-title">Chi phí theo kỳ</h2>
            @if($periods->isNotEmpty())
                <p class="text-xs text-slate-500 mt-0.5 break-words">
                    Kỳ {{ $last['label'] }}: <b class="text-slate-800 tabular-nums">{{ $vnd($last['total']) }}</b>
                    @if($delta !== null && $delta !== 0)
                        <span class="font-medium {{ $delta > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $delta > 0 ? 'tăng' : 'giảm' }} {{ abs($delta) }}%</span>
                    @endif
                </p>
            @endif
        </div>
        @if($periods->isNotEmpty())
            <div class="text-right shrink-0">
                <p class="text-[11px] text-slate-400">Trung bình</p>
                <p class="text-sm font-semibold text-slate-900 tabular-nums">{{ $shortVnd($average) }}/kỳ</p>
            </div>
        @endif
    </div>

    @if($periods->isEmpty())
        <p class="text-sm text-slate-400 text-center py-6">Chưa có phiếu thu.</p>
    @else
        <div class="h-48 mt-4 relative">
            <canvas id="{{ $chartId }}" aria-label="Biểu đồ chi phí theo kỳ"></canvas>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-3 pt-2.5 border-t border-slate-100 text-xs text-slate-500">
            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm bg-teal-600"></span>Tiền phòng</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm bg-amber-400"></span>Điện</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm bg-sky-400"></span>Nước</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm bg-slate-300"></span>Khác</span>
        </div>
    @endif
</div>

@if($periods->isNotEmpty())
@push('scripts')
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    const pts = @json($periods->values());
    const ctx = document.getElementById(@js($chartId));
    if (!ctx) return;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: pts.map(p => p.label),
            datasets: [
                { label: 'Tiền phòng', data: pts.map(p => p.rent), backgroundColor: '#0d9488', stack: 'cost', maxBarThickness: 34 },
                { label: 'Điện', data: pts.map(p => p.electric), backgroundColor: '#fbbf24', stack: 'cost', maxBarThickness: 34 },
                { label: 'Nước', data: pts.map(p => p.water), backgroundColor: '#38bdf8', stack: 'cost', maxBarThickness: 34 },
                { label: 'Khác', data: pts.map(p => p.other), backgroundColor: '#cbd5e1', stack: 'cost', borderRadius: { topLeft: 4, topRight: 4 }, maxBarThickness: 34 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (c) => c.dataset.label + ': ' + window.formatVnd(c.parsed.y),
                        footer: (items) => {
                            const p = pts[items[0].dataIndex];
                            return 'Tổng: ' + window.formatVnd(p.total) + (p.remaining > 0 ? ' (Còn nợ ' + window.formatVnd(p.remaining) + ')' : ' (Đã thu đủ)');
                        }
                    }
                }
            },
            scales: {
                x: { stacked: true, grid: { display: false } },
                y: {
                    stacked: true,
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: '#f1f5f9' },
                    ticks: { callback: (v) => window.shortVnd(v) }
                }
            }
        }
    });
})();
</script>
@endpush
@endif

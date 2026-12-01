{{-- ボード: 終わっていない案件を段階ごとに並べる（止まっている日数の長い順） --}}
<x-filament-panels::page>
    <style>
        .kod-board{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}
        @media (max-width: 900px){.kod-board{grid-template-columns:1fr}}
        .kod-col{background:#f3f8f7;border:1px solid #d8ebe8;border-radius:12px;padding:10px;min-height:120px}
        .kod-col h3{font-size:13.5px;font-weight:700;color:#0b3b38;margin:0 0 2px}
        .kod-col .w{font-size:11.5px;color:#5b7472;margin-bottom:8px}
        .kod-card{display:block;background:#fff;border:1px solid #dbe7e5;border-radius:10px;padding:9px 10px;margin-bottom:8px;text-decoration:none;color:#1f2937;box-shadow:0 1px 2px rgba(0,0,0,.04)}
        .kod-card:hover{border-color:#0a9a8f}
        .kod-card .t{font-size:13px;font-weight:700;line-height:1.45;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
        .kod-card .m{font-size:11.5px;color:#5b6b6a;margin-top:4px;line-height:1.5}
        .kod-card .idle{display:inline-block;font-size:11px;font-weight:700;border-radius:999px;padding:1px 8px;background:#eef2f1;color:#374151}
        .kod-card .idle.late{background:#fee2e2;color:#b91c1c}
        .kod-w-us{border-top:3px solid #dc2626}.kod-w-customer{border-top:3px solid #2563eb}.kod-w-supplier{border-top:3px solid #d97706}
    </style>
    <div class="kod-board">
        @foreach ($cols as $c)
            <div class="kod-col kod-w-{{ $c['w'] }}">
                <h3>{{ $c['label'] }}（{{ count($c['cases']) }}）</h3>
                <div class="w">{{ $c['waiting'] }}待ち</div>
                @forelse ($c['cases'] as $k)
                    <a class="kod-card" href="{{ $k['url'] }}">
                        <div class="t">{{ $k['title'] }}</div>
                        <div class="m">
                            <span class="idle {{ $k['idle'] >= 3 ? 'late' : '' }}">{{ $k['idle'] }}日</span>
                            @if ($k['amount']) {{ number_format($k['amount']) }}円 @endif
                            @if ($k['due']) ・期日 {{ $k['due'] }} @endif
                        </div>
                        @if ($k['next'])<div class="m">次: {{ $k['next'] }}</div>@endif
                    </a>
                @empty
                    <div class="m" style="font-size:12px;color:#8aa09e">なし</div>
                @endforelse
            </div>
        @endforeach
    </div>
</x-filament-panels::page>

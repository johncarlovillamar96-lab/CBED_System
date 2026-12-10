<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Private Farmer Records | Animal Summary</title>
    <style>
        :root { --navy: #002366; --ink: #14233f; --muted: #58657a; --border: #dce5f1; --surface: #f6f8fc; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: clamp(1rem, 4vw, 3rem); color: var(--ink); background: var(--surface); font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 64rem; margin: 0 auto; }
        h1 { margin: 0; color: var(--navy); font-size: clamp(1.4rem, 4vw, 2rem); line-height: 1.2; }
        p { margin: 0; }
        .back { display: inline-block; margin-bottom: 1rem; color: var(--navy); font-size: .9rem; font-weight: 650; text-decoration: none; }
        .back:hover { text-decoration: underline; }
        .print-controls { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: end; gap: 1rem; margin-bottom: 1.25rem; padding: 1rem; border: 1px solid var(--border); border-radius: .8rem; background: white; }
        fieldset { display: flex; flex-wrap: wrap; gap: .5rem; min-width: 0; margin: 0; padding: 0; border: 0; }
        legend { margin-bottom: .5rem; padding: 0; color: var(--navy); font-size: .9rem; font-weight: 700; }
        fieldset label { display: inline-flex; align-items: center; gap: .45rem; min-height: 2.5rem; padding: .35rem .65rem; border: 1px solid var(--border); border-radius: .5rem; font-size: .9rem; font-weight: 600; cursor: pointer; }
        fieldset label:has(input:checked) { border-color: #9bb4db; background: #edf4ff; color: var(--navy); }
        fieldset input { width: 1rem; height: 1rem; margin: 0; accent-color: var(--navy); }
        button { min-height: 2.5rem; padding: .5rem .9rem; border: 1px solid var(--navy); border-radius: .5rem; background: var(--navy); color: white; font: inherit; font-size: .9rem; font-weight: 650; cursor: pointer; }
        button:hover:not(:disabled) { background: #163c77; }
        button:disabled { opacity: .5; cursor: default; }
        :focus-visible { outline: 2px solid #2563eb; outline-offset: 3px; }
        .report { overflow: hidden; border: 1px solid var(--border); border-radius: .8rem; background: white; }
        .report-header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .4rem 1rem; padding: 1.15rem 1.25rem; }
        .record-count { color: var(--muted); font-size: .85rem; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { padding: .75rem 1.25rem; border-top: 1px solid var(--border); text-align: left; }
        thead { background: #eef3fa; color: var(--navy); }
        tbody th { font-weight: 600; }
        tbody tr:nth-child(even) { background: #f8fafd; }
        .number { width: 16%; text-align: center; font-variant-numeric: tabular-nums; }
        .empty { padding: 0 1.25rem 1.25rem; color: var(--muted); }
        [hidden] { display: none !important; }
        @media (max-width: 36rem) { th, td { padding: .55rem .65rem; } .report-header { padding: 1rem; } }
        @media print {
            body { padding: 0; color: black; background: white; }
            .screen-only { display: none !important; }
            .report { overflow: visible; border: 0; }
            .report-header { padding: 0 0 .75rem; }
            .table-scroll { overflow: visible; }
            table { font-size: 10pt; }
            th, td { padding: .4rem .6rem; border: 1px solid #9ca3af; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <main>
        <a class="back screen-only" href="{{ route('ui.private-farmers', request()->only(['q', 'herd_code', 'barangay', 'municipality', 'province', 'sort', 'direction'])) }}#private-farmer-records">&larr; Private Farmers</a>
        <div class="print-controls screen-only">
            <fieldset id="print-columns">
                <legend>Columns to print</legend>
                @foreach (['Breedable', 'Lactating', 'Pregnant'] as $category)
                    <label><input type="checkbox" value="{{ $category }}" checked> {{ $category }}</label>
                @endforeach
            </fieldset>
            <button id="print-table" type="button" onclick="window.print()">Print / Save PDF</button>
        </div>
        <section class="report" aria-labelledby="report-title">
        <header class="report-header">
            <h1 id="report-title">Private Farmer Records</h1>
            <p class="record-count">{{ number_format($farmers->count()) }} {{ Str::plural('farmer', $farmers->count()) }}</p>
        </header>
        @if ($farmers->isEmpty())
            <p class="empty">No private farmers match your filters.</p>
        @else
            <div class="table-scroll" role="region" aria-label="Private farmer summary table" tabindex="0">
            <table>
                <thead><tr>
                    <th scope="col">Farmer Name</th>
                    @foreach (['Breedable', 'Lactating', 'Pregnant'] as $category)
                        <th scope="col" class="number" data-column="{{ $category }}">{{ $category }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($farmers as $farmer)
                        <tr>
                            <th scope="row">{{ $farmer->name }}</th>
                            @foreach ($breedingTotals[$farmer->id] as $category => $count)
                                <td class="number" data-column="{{ $category }}">{{ number_format($count) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
        </section>
    </main>
    <script>
        const columns = document.getElementById('print-columns');
        function updateColumns() {
            const selected = new Set(Array.from(columns.querySelectorAll('input:checked'), input => input.value));
            document.querySelectorAll('[data-column]').forEach(cell => {
                cell.hidden = !selected.has(cell.dataset.column);
            });
            document.getElementById('print-table').disabled = selected.size === 0;
        }
        columns.addEventListener('change', updateColumns);
        window.addEventListener('pageshow', updateColumns);
        window.addEventListener('beforeprint', updateColumns);
        updateColumns();
    </script>
</body>
</html>

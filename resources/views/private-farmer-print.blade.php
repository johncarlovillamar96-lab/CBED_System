<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $farmer->name }} | Animal Summary</title>
    <style>
        body { margin: 0; padding: 1.5rem; color: #14233f; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 62rem; margin: 0 auto; }
        nav { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem; }
        button { padding: .5rem .8rem; border: 1px solid #002366; border-radius: .4rem; background: #002366; color: white; font: inherit; cursor: pointer; }
        h1 { margin: 0; color: #002366; }
        h2 { margin-bottom: .25rem; }
        p { margin-top: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .6rem .8rem; border: 1px solid #94a3b8; }
        th { text-align: left; }
        .number { text-align: right; white-space: nowrap; }
        .details { margin-top: 1.5rem; }
        .details h2 { break-after: avoid; }
        .table-wrap { overflow-x: auto; }
        @media print {
            body { padding: 0; color: black; font-size: 9pt; }
            nav { display: none; }
            .table-wrap { overflow: visible; }
            tr { break-inside: avoid; }
            td, th { padding: .3rem .4rem; overflow-wrap: anywhere; }
        }
    </style>
</head>
<body>
    <main>
        <nav aria-label="Report actions">
            <button type="button" onclick="window.print()">Print / Save PDF</button>
            <a href="{{ route('ui.private-farmers.profile', $farmer->id) }}">Farmer profile</a>
        </nav>
        <h1>Private Farmer Animal Summary</h1>
        <h2>{{ $farmer->name }}</h2>
        @if(filled($farmer->herd_code))
            <p>Herd code {{ $farmer->herd_code }}</p>
        @endif
        <table>
            <thead><tr><th scope="col">Category</th><th scope="col" class="number">Animals</th></tr></thead>
            <tbody>
                @foreach($totals as $label => $count)
                    <tr><th scope="row">{{ $label }}</th><td class="number">{{ number_format($count) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @foreach($groups as $label => $animals)
            <section class="details">
                <h2>{{ $label }} ({{ number_format(count($animals)) }})</h2>
                @if($animals)
                    <div class="table-wrap">
                        <table aria-label="{{ $label }} animals">
                            <thead><tr>
                                <th scope="col">Registry / Animal ID</th><th scope="col">Name</th><th scope="col">Tag No.</th>
                                <th scope="col">Bolus ID</th><th scope="col">Breed</th><th scope="col">Birth date</th>
                                <th scope="col">Classification</th><th scope="col" class="number">Days in milk</th>
                            </tr></thead>
                            <tbody>
                                @foreach($animals as $animal)
                                    <tr>
                                        <td>{{ $animal->registry_number ?: ($animal->animal_id ?: '—') }}</td>
                                        <td>{{ $animal->animal_name ?: '—' }}</td>
                                        <td>{{ $animal->tag_number ?: '—' }}</td>
                                        <td>{{ $animal->bolus_id ?: '—' }}</td>
                                        <td>{{ $animal->breed ?: '—' }}</td>
                                        <td>{{ \App\Support\PrivateFarmerWorkbook::displayDate($animal->birth_date) }}</td>
                                        <td>{{ $animal->classification }}</td>
                                        <td class="number">{{ $animal->days_in_milk ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>No animals in this category.</p>
                @endif
            </section>
        @endforeach
    </main>
</body>
</html>

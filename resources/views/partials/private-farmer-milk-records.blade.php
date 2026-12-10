<section id="private-milk-records" class="scroll-mt-4" aria-labelledby="private-milk-records-title">
    <div class="p-5">
        <h3 id="private-milk-records-title" class="mb-3 font-semibold text-[#002366]">Milk Production Records</h3>
        @include('partials.private-farmer-milk-totals')
    </div>
    <div class="pf-table-scroll" role="region" aria-label="Milk production records" tabindex="0">
        <table class="pf-table w-full text-left text-sm">
            <thead><tr>
                @foreach (['Collection Date', 'AM / PM', 'Cooperative / Farm', 'Animal ID', 'Milk Produced (kg)', 'Cows', 'Price / kg', 'Milk Traded (kg)', 'Value'] as $label)
                    <th class="pf-table-heading" scope="col">{{ $label }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($records as $record)
                    @php
                        $source = json_decode((string) $record->source_data, true) ?: [];
                        $value = $record->total_liters !== null && $record->price_per_kg !== null ? $record->total_liters * $record->price_per_kg : null;
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2">{{ \App\Support\PrivateFarmerWorkbook::displayDate($record->record_date) }}</td>
                        <td class="px-4 py-2">{{ $record->collection_period ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $record->cooperative_name ?? $source['cooperative_name'] ?? '—' }}</td>
                        <td class="px-4 py-2">{{ ($source['animal_id'] ?? '') ?: '—' }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $record->total_liters === null ? '—' : number_format($record->total_liters, 2) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $record->number_of_cows ?? '—' }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $record->price_per_kg === null ? '—' : '₱'.number_format($record->price_per_kg, 2) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $record->milk_traded === null ? '—' : number_format($record->milk_traded, 2) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $value === null ? '—' : '₱'.number_format($value, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-6 text-slate-600">No Milk Production records match this private farmer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.server-table-pagination', ['paginator' => $records])
</section>

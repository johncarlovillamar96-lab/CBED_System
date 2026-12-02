<?php

namespace App\Http\Controllers;

use App\Models\Farmer;
use App\Support\FarmerDuplicateReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FarmerRecordController extends Controller
{
    public function __construct(private FarmerDuplicateReview $duplicates) {}

    public function store(Request $request)
    {
        [$records, $notices] = $this->create([$request->validate($this->rules())], $this->confirmation($request));

        return response()->json(['id' => $records[0], 'count' => 1, 'duplicate_notices' => $notices], 201);
    }

    public function bulk(Request $request)
    {
        $rules = ['farmers' => 'required|array|min:1'];
        foreach ($this->rules() as $field => $rule) {
            $rules["farmers.*.{$field}"] = $rule;
        }
        $validated = $request->validate($rules);
        [$records, $notices] = $this->create($validated['farmers'], $this->confirmation($request));

        return response()->json(['count' => count($records), 'duplicate_notices' => $notices], 201);
    }

    public function update(Request $request, Farmer $farmer)
    {
        $data = $request->validate([
            ...$this->rules(),
            'first_name' => 'sometimes|nullable|string|max:255',
            'sex' => 'sometimes|nullable|in:Male,Female',
        ]);
        if (array_key_exists('first_name', $data) && $data['first_name'] === null) {
            $data['first_name'] = '';
        }
        $hasRegistrationDate = Schema::hasColumn('farmers', 'registration_date');
        $confirmation = $this->confirmation($request);
        $notices = DB::transaction(function () use ($farmer, $data, $hasRegistrationDate, $confirmation) {
            $record = Farmer::query()->lockForUpdate()->findOrFail($farmer->id);
            $candidate = array_replace($record->getAttributes(), $data);
            if ($candidate['cooperative_id']) {
                DB::table('cooperatives')->where('id', $candidate['cooperative_id'])->lockForUpdate()->first();
            } else {
                $this->lockUnassignedFarmers();
            }
            $review = $this->duplicates->check([$candidate], $confirmation, $record->id);
            $attributes = $this->registration($data, $hasRegistrationDate, $record->getRawOriginal('created_at'));

            if (array_key_exists('cooperative_id', $attributes)
                && (int) $record->cooperative_id !== (int) $attributes['cooperative_id']) {
                $attributes['cooperative_sequence'] = $attributes['cooperative_id']
                    ? $this->nextSequence((int) $attributes['cooperative_id'])
                    : null;
            }

            $record->forceFill($attributes)->save();

            return $review['notices'];
        }, 3);

        return response()->json(['id' => $farmer->id, 'duplicate_notices' => $notices]);
    }

    public function destroy(Farmer $farmer)
    {
        $farmer->delete();

        return response()->noContent();
    }

    private function create(array $records, ?string $confirmation): array
    {
        $hasRegistrationDate = Schema::hasColumn('farmers', 'registration_date');

        return DB::transaction(function () use ($records, $hasRegistrationDate, $confirmation) {
            $cooperatives = collect($records)->pluck('cooperative_id')->filter()->map(fn ($id) => (int) $id)->unique()->sort();
            $sequences = [];
            foreach ($cooperatives as $id) {
                $sequences[$id] = $this->nextSequence($id);
            }
            if (collect($records)->contains(fn ($record) => empty($record['cooperative_id']))) {
                $this->lockUnassignedFarmers();
            }

            $review = $this->duplicates->check($records, $confirmation);
            $ids = [];
            foreach ($records as $record) {
                $attributes = $this->registration($record, $hasRegistrationDate);
                $cooperativeId = $attributes['cooperative_id'] ?? null;
                if ($cooperativeId) {
                    $sequence = $sequences[$cooperativeId];
                    while (Farmer::query()->where('farmer_code', "{$cooperativeId}-{$sequence}")->exists()) {
                        $sequence++;
                    }
                    $attributes['cooperative_sequence'] = $sequence;
                    $attributes['farmer_code'] = "{$cooperativeId}-{$sequence}";
                    $sequences[$cooperativeId] = $sequence + 1;
                }
                $farmer = new Farmer;
                $farmer->forceFill($attributes)->save();
                $ids[] = $farmer->id;
            }

            return [$ids, $review['notices']];
        }, 3);
    }

    private function confirmation(Request $request): ?string
    {
        return $request->validate(['duplicate_confirmation' => 'nullable|string|size:64'])['duplicate_confirmation'] ?? null;
    }

    private function nextSequence(int $cooperativeId): int
    {
        DB::table('cooperatives')->where('id', $cooperativeId)->lockForUpdate()->first();

        return 1 + (int) Farmer::query()->where('cooperative_id', $cooperativeId)
            ->whereNotNull('cooperative_sequence')->orderByDesc('cooperative_sequence')
            ->lockForUpdate()->value('cooperative_sequence');
    }

    private function lockUnassignedFarmers(): void
    {
        Farmer::query()->whereNull('cooperative_id')->lockForUpdate()->pluck('id');
    }

    private function registration(array $data, bool $hasRegistrationDate, ?string $createdAt = null): array
    {
        $date = $data['registration_date'];
        if (! $hasRegistrationDate) {
            unset($data['registration_date']);
            if ($date !== substr((string) $createdAt, 0, 10)) {
                $data['created_at'] = $date.($createdAt ? substr($createdAt, 10) : ' 00:00:00');
            }
        }

        return $data;
    }

    private function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'sex' => 'required|in:Male,Female',
            'birthday' => 'nullable|date_format:Y-m-d',
            'cell_number' => 'nullable|string|max:40',
            'cooperative_id' => 'nullable|integer|exists:cooperatives,id',
            'registration_date' => 'required|date_format:Y-m-d',
            ...array_fill_keys([
                'middle_name', 'civil_status', 'occupation', 'position', 'spouse_name', 'spouse_occupation',
                'barangay', 'municipality', 'province', 'district', 'region',
            ], 'nullable|string|max:255'),
        ];
    }
}

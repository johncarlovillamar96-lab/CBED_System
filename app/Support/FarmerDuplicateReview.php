<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FarmerDuplicateReview
{
    public function check(array $records, ?string $confirmation = null, ?int $excludeId = null): array
    {
        $cooperatives = DB::table('cooperatives')->pluck('cooperative_name', 'id');
        $names = [];
        foreach (DB::table('farmers')->when($excludeId !== null, fn ($query) => $query->where('id', '<>', $excludeId))
            ->orderBy('id')->get([
                'id', 'farmer_code', 'first_name', 'middle_name', 'last_name',
                'province', 'municipality', 'barangay', 'cooperative_id', 'birthday',
            ]) as $farmer) {
            $key = $this->nameKey((array) $farmer);
            if ($key !== '') {
                $names[$key][] = (array) $farmer;
            }
        }

        $review = [];
        $matchedIds = [];
        foreach (array_values($records) as $index => $record) {
            $incoming = $this->details($record, $cooperatives, $index + 1);
            $key = $this->nameKey($record);
            if ($key === '') {
                continue;
            }
            foreach ($names[$key] ?? [] as $existing) {
                $match = $this->details($existing, $cooperatives);
                $sameProvince = $this->sameLocation($incoming['province'], $match['province']);
                $sameCooperative = $incoming['cooperative_id'] === $match['cooperative_id'];
                $sameBirthday = $incoming['birthday'] && $match['birthday']
                    ? $incoming['birthday'] === $match['birthday']
                    : null;
                $review[] = [
                    'incoming' => $incoming,
                    'match' => $match,
                    'requires_confirmation' => $sameProvince === true && $sameCooperative,
                    'same_province' => $sameProvince,
                    'same_cooperative' => $sameCooperative,
                    'same_birthday' => $sameBirthday,
                    'same_municipality' => $this->sameLocation($incoming['municipality'], $match['municipality']),
                    'same_barangay' => $this->sameLocation($incoming['barangay'], $match['barangay']),
                ];
                if ($match['id'] !== null) {
                    $matchedIds[$match['id']] = $match['id'];
                }
            }
            $record['_review_row'] = $incoming['row'];
            $names[$key][] = $record;
        }

        if ($matchedIds) {
            $counts = DB::table('carabaos')->whereIn('farmer_id', array_values($matchedIds))
                ->whereRaw("TRIM(registry_number) <> ''")
                ->selectRaw('farmer_id, COUNT(*) as total')->groupBy('farmer_id')->pluck('total', 'farmer_id');
            foreach ($review as &$entry) {
                $entry['match']['registered_animals'] = (int) ($counts[$entry['match']['id']] ?? 0);
            }
            unset($entry);
        }

        $required = array_values(array_filter($review, fn ($entry) => $entry['requires_confirmation']));
        if ($required) {
            $token = hash_hmac('sha256', json_encode([$excludeId, $records, $required], JSON_THROW_ON_ERROR), (string) config('app.key'));
            if ($confirmation === null || ! hash_equals($token, $confirmation)) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Review the matching farmers before saving.',
                    'duplicate_review' => $review,
                    'duplicate_confirmation' => $token,
                ], 409));
            }
        }

        return [
            'notices' => array_values(array_filter($review, fn ($entry) => ! $entry['requires_confirmation'])),
            'flagged_rows' => array_values(array_unique(array_column(array_column($required, 'incoming'), 'row'))),
        ];
    }

    private function nameKey(array $farmer): string
    {
        $first = $this->normalize($farmer['first_name'] ?? null);
        $middle = $this->normalize($farmer['middle_name'] ?? null);
        $last = $this->normalize($farmer['last_name'] ?? null);
        if ($first === '' && $middle === '' && str_contains($last, ',')) {
            [$last, $first] = array_map('trim', explode(',', $last, 2));
        }

        return $this->normalize(implode(' ', array_filter([$first, $middle, $last], fn ($part) => $part !== '')));
    }

    private function normalize(?string $value): string
    {
        $value = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value ?? '')));

        return preg_replace('/\s*,\s*/u', ', ', $value);
    }

    private function sameLocation(?string $first, ?string $second): ?bool
    {
        $first = $this->normalize($first);
        $second = $this->normalize($second);

        return $first !== '' && $second !== '' ? $first === $second : null;
    }

    private function details(array $farmer, Collection $cooperatives, ?int $row = null): array
    {
        $cooperativeId = isset($farmer['cooperative_id']) ? (int) $farmer['cooperative_id'] : null;
        $givenNames = trim(implode(' ', array_filter([$farmer['first_name'] ?? '', $farmer['middle_name'] ?? ''])));
        $name = implode(', ', array_filter([trim($farmer['last_name'] ?? ''), $givenNames]));

        return [
            'id' => isset($farmer['id']) ? (int) $farmer['id'] : null,
            'farmer_code' => $farmer['farmer_code'] ?? null,
            'row' => $farmer['_review_row'] ?? $row,
            'name' => $name,
            'province' => $farmer['province'] ?? null,
            'municipality' => $farmer['municipality'] ?? null,
            'barangay' => $farmer['barangay'] ?? null,
            'cooperative_id' => $cooperativeId,
            'cooperative' => $cooperatives->get($cooperativeId),
            'birthday' => ($farmer['birthday'] ?? null) ?: null,
            'registered_animals' => 0,
        ];
    }
}

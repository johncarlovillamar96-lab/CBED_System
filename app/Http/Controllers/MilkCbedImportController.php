<?php

namespace App\Http\Controllers;

use App\Support\MilkCbedWorkbook;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MilkCbedImportController extends Controller
{
    public function show(Request $request)
    {
        return redirect()->route('ui.milk', array_filter(['cbed_import' => 1, 'cbed_preview' => $request->query('preview')]));
    }

    public function modalData(Request $request): array
    {
        $token = $request->user()?->isAdmin() ? $request->query('cbed_preview') : null;
        $preview = $token === null ? null : Cache::get($this->previewKey($request, $token));
        $rows = null;
        $counts = [];
        $readyBySource = collect();
        if ($preview !== null) {
            $entries = collect($preview['entries']);
            $counts = $entries->countBy('status');
            $readyBySource = $entries->where('status', 'Ready')->groupBy('source');
            $page = min(LengthAwarePaginator::resolveCurrentPage('cbed_page'), max(1, (int) ceil($entries->count() / 25)));
            $ordered = $entries->sortBy(fn ($entry) => match ($entry['status']) { 'Review' => 0, 'Duplicate' => 1, default => 2 });
            $rows = (new LengthAwarePaginator($ordered->forPage($page, 25)->values(), $entries->count(), 25, $page, [
                'path' => route('ui.milk'), 'query' => $request->except('cbed_page'), 'pageName' => 'cbed_page',
            ]))->fragment('milk-import-rows');
        }

        return compact('token', 'preview', 'rows', 'counts', 'readyBySource');
    }

    public function preview(Request $request, MilkCbedWorkbook $workbook)
    {
        $request->validateWithBag('milkCbed', ['file' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:51200']]);
        $file = $request->file('file');
        try {
            $preview = $workbook->preview($file->getRealPath()) + ['name' => $file->getClientOriginalName()];
        } catch (ValidationException $exception) {
            throw $exception->errorBag('milkCbed');
        }
        $token = (string) Str::uuid();
        Cache::put($this->previewKey($request, $token), $preview, now()->addMinutes(30));

        return redirect()->route('ui.milk', ['cbed_preview' => $token]);
    }

    public function store(Request $request, MilkCbedWorkbook $workbook)
    {
        $validated = $request->validateWithBag('milkCbed', ['preview' => ['required', 'uuid']]);
        $key = $this->previewKey($request, $validated['preview']);
        $lock = Cache::lock('milk-cbed-import:commit', 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['file' => 'Another milk workbook is importing. Try again in a moment.'])->errorBag('milkCbed');
        }
        try {
            $preview = Cache::get($key);
            if ($preview === null) {
                return redirect()->route('ui.milk')->withErrors(['file' => 'The preview expired. Upload the workbook again.'], 'milkCbed');
            }
            $result = $workbook->import($preview['entries'], $preview['name'], $preview['sheet']);
            Cache::forget($key);
        } catch (ValidationException $exception) {
            throw $exception->errorBag('milkCbed');
        } finally {
            $lock->release();
        }

        return redirect()->route('ui.milk')->with('success', number_format($result['imported']).' records imported. '.number_format($result['queued']).' rows added to the review queue.');
    }

    public function reviews(MilkCbedWorkbook $workbook, ?int $review = null)
    {
        $query = DB::table('milk_cbed_import_reviews')->where('status', 'pending');
        if ($review === null) {
            $pending = $query->orderBy('id')->paginate(15);

            return view('milk-cbed-reviews', compact('pending') + ['module' => 'milk']);
        }

        $row = $query->find($review);
        abort_if($row === null, 404);
        $entry = json_decode($row->entry, true, 512, JSON_THROW_ON_ERROR);
        $existing = $workbook->matchingRecord($row->record_key);
        $related = $row->record_key === null ? collect() : DB::table('milk_cbed_import_reviews')
            ->where('record_key', $row->record_key)->where('id', '!=', $review)->orderBy('source_row')->get();

        return view('milk-cbed-reviews', compact('row', 'entry', 'existing', 'related') + ['module' => 'milk']);
    }

    public function resolve(Request $request, MilkCbedWorkbook $workbook, int $review)
    {
        $action = $request->validate(['action' => ['required', 'in:import,duplicate']])['action'];
        $correction = $action === 'duplicate' ? null : $request->validate([
            'company' => ['nullable', 'string', 'max:255'], 'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'in:Milk Producer,Milk Collector'], 'animal' => ['nullable', 'string', 'max:255'],
            'period' => ['nullable', 'string', 'max:255'], 'date' => ['required', 'date_format:Y-m-d'],
            'volume' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'heads' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
        ]);
        $lock = Cache::lock('milk-cbed-import:commit', 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['review' => 'Another milk workbook is importing. Try again in a moment.']);
        }
        try {
            $imported = $workbook->resolveReview($review, $correction, (int) $request->user()->getAuthIdentifier());
        } finally {
            $lock->release();
        }

        return redirect()->route('milk.cbed-import.reviews')->with('success', $imported ? 'Corrected milk record imported.' : 'Review row marked as a duplicate.');
    }

    private function previewKey(Request $request, mixed $token): string
    {
        abort_unless(is_string($token) && Str::isUuid($token), 404);

        return 'milk-cbed-import:'.$request->user()->getAuthIdentifier().':'.$token;
    }
}

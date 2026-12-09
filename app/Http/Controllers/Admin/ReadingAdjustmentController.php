<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Reading;
use App\Models\Bill;
use App\Models\BillBreakdown;
use App\Models\ReadingAdjustment;
use App\Models\ConcessionerAccount;
use App\Models\Rates;

class ReadingAdjustmentController extends Controller
{
    public function index(Request $request)
{
        $request->validate([
            'reading_history_search' => ['nullable', 'string', 'max:255'],
            'reading_history_deleted_date' => ['nullable', 'date_format:Y-m-d'],
            'reading_adjustment_search' => ['nullable', 'string', 'max:255'],
            'reading_adjustment_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

    $query = Reading::query()
        ->leftJoin('concessioner_accounts as ca', 'readings.account_no', '=', 'ca.account_no')
        ->leftJoin('users', 'ca.user_id', '=', 'users.id')
        ->select(
            'readings.*',
            'users.name as concessioner_name'
        );

    if ($request->search) {
        $query->where(function ($q) use ($request) {
            $q->where('readings.account_no', 'like', '%' . $request->search . '%')
              ->orWhere('users.name', 'like', '%' . $request->search . '%');
        });
    }

    if ($request->month) {
        $month = $request->month;
    } else {
        $latest = Reading::max('created_at');

        $month = $latest ? date('Y-m', strtotime($latest)) : now()->format('Y-m');
    }

    $query->whereYear('readings.created_at', date('Y', strtotime($month)))
          ->whereMonth('readings.created_at', date('m', strtotime($month)));

    $readings = $query->orderByDesc('readings.created_at')
        ->paginate(20)
        ->withQueryString();

    $missingAccounts = collect();

    if ($request->filled('search')) {
        $search = trim($request->search);

        $missingAccounts = ConcessionerAccount::with('user')
            ->whereDoesntHave('readings')
            ->where(function ($q) use ($search) {
                $q->where('account_no', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            })
            ->where(function ($q) {
                $q->whereNull('application_status')
                    ->orWhere('application_status', 'approved');
            })
            ->orderBy('sequence_no')
            ->limit(20)
            ->get();
    }

    $readingAdjustmentQuery = ReadingAdjustment::leftJoin('readings', 'reading_adjustments.reading_id', '=', 'readings.id')
    ->leftJoin('concessioner_accounts as ca', 'readings.account_no', '=', 'ca.account_no')
    ->leftJoin('users', 'ca.user_id', '=', 'users.id')
    ->select(
        'reading_adjustments.*',
        'readings.account_no',
        'users.name as concessioner_name'
    );

    if ($request->filled('reading_adjustment_search')) {
        $search = trim($request->input('reading_adjustment_search'));
        $readingAdjustmentQuery->where(function ($query) use ($search) {
            $query->where('readings.account_no', 'like', '%' . $search . '%')
                ->orWhere('users.name', 'like', '%' . $search . '%');
        });
    }

    if ($request->filled('reading_adjustment_date')) {
        $readingAdjustmentQuery->whereDate('reading_adjustments.created_at', $request->input('reading_adjustment_date'));
    }

    $allAdjustments = $readingAdjustmentQuery
    ->orderByDesc('reading_adjustments.created_at')
    ->paginate(10, ['*'], 'reading_adjustment_page')
    ->withQueryString();

    $deletionHistoryQuery = DB::table('reading_deletion_histories');

    if ($request->filled('reading_history_search')) {
        $search = trim($request->input('reading_history_search'));
        $deletionHistoryQuery->where(function ($query) use ($search) {
            $query->where('account_no', 'like', '%' . $search . '%')
                ->orWhere('name', 'like', '%' . $search . '%');
        });
    }

    if ($request->filled('reading_history_deleted_date')) {
        $deletionHistoryQuery->whereDate('created_at', $request->input('reading_history_deleted_date'));
    }

    $deletionHistories = $deletionHistoryQuery
        ->orderByDesc('created_at')
        ->paginate(10, ['*'], 'reading_history_page')
        ->withQueryString();

    return view('admins.reading-adjustments.index', compact('readings', 'month', 'allAdjustments', 'missingAccounts', 'deletionHistories'));
}

    public function edit($id)
    {
        $reading = Reading::findOrFail($id);

        return view('admins.reading-adjustments.edit', compact('reading'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'present_reading' => 'required|numeric|min:0',
            'new_previous_reading' => 'nullable|numeric|min:0',
            'reading_datetime' => 'required|date',
            'reason' => 'required|string'
        ]);

        DB::beginTransaction();

        try {
            $reading = Reading::findOrFail($id);

            $oldPresent = $reading->present_reading;
            $oldPrevious = $reading->previous_reading;
            $oldConsumption = $reading->consumption;

            $newPresent = $request->present_reading;
            $newPrevious = $request->new_previous_reading !== null && $request->new_previous_reading !== ''
                ? $request->new_previous_reading
                : $oldPrevious;

            // Validation: present reading should not be less than previous reading
            if ($newPresent < $newPrevious) {
                return back()->withErrors('Present reading cannot be less than previous reading.');
            }

            $newConsumption = $newPresent - $newPrevious;

            $account = ConcessionerAccount::where('account_no', $reading->account_no)->first();

            $rate = Rates::where('property_types_id', $account->rate_code)
                ->orderBy('cu_m')
                ->get();

            $amount = 0;
            foreach ($rate as $r) {
                if ($newConsumption <= $r->cu_m) {
                    $amount = $r->amount;
                    break;
                }
            }

            $readingDateTime = Carbon::parse($request->reading_datetime);

            ReadingAdjustment::create([
                'reading_id' => $reading->id,
                'old_present_reading' => $oldPresent,
                'new_present_reading' => $newPresent,
                'old_consumption' => $oldConsumption,
                'new_consumption' => $newConsumption,
                'reason' => $request->reason,
                'adjusted_by' => auth()->id(),
            ]);

            $reading->update([
                'previous_reading' => $newPrevious,
                'present_reading' => $newPresent,
                'consumption' => $newConsumption,
                'created_at' => $readingDateTime,
                'updated_at' => $readingDateTime,
            ]);

            DB::commit();

            return redirect()->route('admins.reading-adjustments.index')
                ->with('success', 'Reading adjusted successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors($e->getMessage());
        }
    }

    public function destroy(Request $request, $id)
    {
        $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $id) {
            $reading = Reading::findOrFail($id);
            $bill = $reading->bill()->first();

            DB::table('reading_deletion_histories')->insert([
                'reading_id' => $reading->id,
                'account_no' => $reading->account_no,
                'name' => optional($reading->concessionaire?->user)->name,
                'reading_date' => $reading->created_at,
                'previous_reading' => $reading->previous_reading,
                'present_reading' => $reading->present_reading,
                'reason' => $request->reason,
                'deleted_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            ReadingAdjustment::where('reading_id', $reading->id)->delete();

            if ($bill) {
                DB::table('bill_breakdown')->where('bill_id', $bill->id)->delete();
                DB::table('bill_discount')->where('bill_id', $bill->id)->delete();
                DB::table('bill_adjustments')->where('bill_id', $bill->id)->delete();
                $bill->delete();
            }

            $reading->delete();
        });

        return back()->with('success', 'Reading and its bill were deleted successfully.');
    }

    public function deleteSelectedDeletionHistory(Request $request)
    {
        $payload = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['required', 'integer', 'distinct', 'exists:reading_deletion_histories,id'],
        ]);

        DB::table('reading_deletion_histories')->whereIn('id', $payload['selected_ids'])->delete();

        return redirect()
            ->route('admins.reading-adjustments.index', array_merge(
                $request->only(['search', 'month', 'reading_history_search', 'reading_history_deleted_date']),
                ['reading_history_open' => 1]
            ))
            ->with('success', count($payload['selected_ids']) . ' reading deletion history record(s) permanently deleted.');
    }

    public function deleteSelectedAdjustments(Request $request)
    {
        $payload = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['required', 'integer', 'distinct', 'exists:reading_adjustments,id'],
        ]);

        DB::table('reading_adjustments')->whereIn('id', $payload['selected_ids'])->delete();

        return redirect()
            ->route('admins.reading-adjustments.index', array_merge(
                $request->only(['search', 'month', 'reading_adjustment_search', 'reading_adjustment_date']),
                ['reading_adjustments_open' => 1]
            ))
            ->with('success', count($payload['selected_ids']) . ' reading adjustment history record(s) deleted.');
    }

    public function createInitial(Request $request)
    {
        $payload = $request->validate([
            'account_no' => ['required', 'string', 'exists:concessioner_accounts,account_no'],
            'reading_date' => ['required', 'date'],
        ]);

        DB::beginTransaction();

        try {
            $account = ConcessionerAccount::with('user')
                ->where('account_no', $payload['account_no'])
                ->lockForUpdate()
                ->firstOrFail();

            if (Reading::where('account_no', $account->account_no)->exists()) {
                return back()
                    ->withInput()
                    ->withErrors('This concessionaire already has a reading record.');
            }

            $readingDate = Carbon::parse($payload['reading_date'])->startOfDay();
            $storedDate = $readingDate->format('Y-m-d H:i:s');
            $referenceNo = $this->generateInitialReferenceNo();
            $readerName = auth()->user()->name ?? 'Admin';

            $reading = Reading::create([
                'zone' => $account->zone ?? substr($account->account_no, 0, 3),
                'account_no' => $account->account_no,
                'reference_no' => $referenceNo,
                'previous_reading' => 0,
                'present_reading' => 0,
                'consumption' => 0,
                'reader_name' => $readerName,
                'created_at' => $storedDate,
                'updated_at' => $storedDate,
            ]);

            $bill = Bill::create([
                'reading_id' => $reading->id,
                'reference_no' => $referenceNo,
                'bill_period_from' => $storedDate,
                'bill_period_to' => $storedDate,
                'previous_unpaid' => 0,
                'total' => 0,
                'discount' => 0,
                'penalty' => 0,
                'amount' => 0,
                'amount_after_due' => 0,
                'amount_paid' => 0,
                'change' => 0,
                'isPaid' => true,
                'isInstallment' => false,
                'isPartial' => false,
                'hasPenalty' => false,
                'hasDisconnection' => false,
                'hasDisconnected' => false,
                'date_paid' => $storedDate,
                'due_date' => $storedDate,
                'penalty_date' => $storedDate,
                'disconnection_date' => $storedDate,
                'payor_name' => $account->user->name ?? null,
            ]);

            $bill->created_at = $storedDate;
            $bill->updated_at = $storedDate;
            $bill->saveQuietly();

            $breakdown = BillBreakdown::create([
                'bill_id' => $bill->id,
                'name' => 'Initial Reading',
                'description' => 'Initial zero paid bill',
                'amount' => 0,
            ]);

            $breakdown->created_at = $storedDate;
            $breakdown->updated_at = $storedDate;
            $breakdown->saveQuietly();

            DB::commit();

            return redirect()
                ->route('admins.reading-adjustments.index', [
                    'search' => $account->account_no,
                    'month' => $readingDate->format('Y-m'),
                ])
                ->with('success', 'Initial reading and zero paid bill created successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->withErrors($e->getMessage());
        }
    }

    private function generateInitialReferenceNo(): string
    {
        $prefix = env('REF_PREFIX', 'NST-STA');
        $adminId = auth()->id() ?? 0;

        do {
            $referenceNo = "{$prefix}-ADJ-{$adminId}-" . now()->format('YmdHis') . random_int(100, 999);
            $exists = Bill::where('reference_no', $referenceNo)->exists()
                || Reading::where('reference_no', $referenceNo)->exists();
        } while ($exists);

        return $referenceNo;
    }
}

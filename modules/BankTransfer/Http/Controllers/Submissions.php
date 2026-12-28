<?php

namespace Modules\BankTransfer\Http\Controllers;

use App\Abstracts\Http\Controller;
use Illuminate\Http\Request;
use Modules\BankTransfer\Models\Submission;
use Modules\BankTransfer\Services\SubmissionService;

class Submissions extends Controller
{
    public function __construct()
    {
        parent::__construct();

        // receipt() is not one of the CRUD names mapped by assignPermissionsToController().
        $this->middleware('permission:read-bank-transfer-submissions')->only('receipt');
    }

    public function index(Request $request)
    {
        $status = $request->query('status', Submission::PENDING);

        $submissions = Submission::with('document')
            ->when(in_array($status, [Submission::PENDING, Submission::APPROVED, Submission::REJECTED], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(50);

        return view('bank-transfer::submissions.index', compact('submissions', 'status'));
    }

    public function show(string $submission)
    {
        $submission = Submission::with(['document', 'events.user', 'reviewer'])->where('uuid', $submission)->firstOrFail();

        return view('bank-transfer::submissions.show', compact('submission'));
    }

    public function markApproved(string $submission, Request $request)
    {
        $request->validate(['note' => 'nullable|string|max:500']);

        $record = Submission::where('uuid', $submission)->firstOrFail();

        $result = app(SubmissionService::class)->approve($record, $request->input('note'));

        flash($result->message())->{$result->level()}();

        return redirect()->route('bank-transfer.submissions.show', $record->uuid);
    }

    public function markRefused(string $submission, Request $request)
    {
        $request->validate(['note' => 'required|string|min:3|max:500']);

        $record = Submission::where('uuid', $submission)->firstOrFail();

        $result = app(SubmissionService::class)->reject($record, $request->input('note'));

        flash($result->message())->{$result->level()}();

        return redirect()->route('bank-transfer.submissions.show', $record->uuid);
    }

    public function receipt(string $submission)
    {
        return Payment::streamReceipt(Submission::where('uuid', $submission)->firstOrFail());
    }
}

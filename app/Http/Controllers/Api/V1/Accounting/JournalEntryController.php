<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Accounting\IndexJournalEntriesRequest;
use App\Http\Requests\Api\V1\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Api\V1\Accounting\StoreJournalEntryRequest;
use App\Http\Requests\Api\V1\Accounting\UpdateJournalEntryRequest;
use App\Http\Resources\V1\Accounting\JournalEntryResource;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountingExporter;
use App\Services\Accounting\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journal vouchers (docs/ARCHITECTURE.md §7.6): manual drafts are created,
 * edited and deleted here, then posted (journal_entries.approve). Posted
 * manual vouchers are corrected by reversal; system vouchers are read-only.
 */
class JournalEntryController extends ApiController
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly AccountingExporter $exporter,
    ) {}

    /** GET /journal-entries?search=&filter[...]=&sort=&per_page= */
    public function index(IndexJournalEntriesRequest $request): JsonResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        return $this->paginated(JournalEntryResource::collection($this->journals->paginate($request->search(), $this->perPage())));
    }

    /** POST /journal-entries — saves a draft; with post=true validates and posts it at once. */
    public function store(StoreJournalEntryRequest $request): JsonResponse
    {
        $this->authorize('create', JournalEntry::class);

        if ($request->postsImmediately()) {
            $this->authorize('approve', JournalEntry::class);

            $entry = $this->journals->createAndPost($request->entryData(), $request->user());

            return $this->created(new JournalEntryResource($entry), "Journal voucher {$entry->voucher_no} posted.");
        }

        $entry = $this->journals->createDraft($request->entryData(), $request->user());

        return $this->created(new JournalEntryResource($entry), "Draft voucher {$entry->voucher_no} saved.");
    }

    /** GET /journal-entries/{entry} */
    public function show(JournalEntry $entry): JsonResponse
    {
        $this->authorize('view', $entry);

        return $this->success(new JournalEntryResource($this->journals->loadForDisplay($entry)));
    }

    /** PUT /journal-entries/{entry} — manual drafts only (409 otherwise). */
    public function update(UpdateJournalEntryRequest $request, JournalEntry $entry): JsonResponse
    {
        $this->authorize('update', $entry);

        $entry = $this->journals->updateDraft($entry, $request->entryData(), $request->user());

        return $this->success(new JournalEntryResource($entry), "Draft voucher {$entry->voucher_no} updated.");
    }

    /** DELETE /journal-entries/{entry} — manual drafts only (409 otherwise). */
    public function destroy(JournalEntry $entry): JsonResponse
    {
        $this->authorize('delete', $entry);

        $this->journals->deleteDraft($entry);

        return $this->message("Draft voucher {$entry->voucher_no} deleted.");
    }

    /** POST /journal-entries/{entry}/post */
    public function post(Request $request, JournalEntry $entry): JsonResponse
    {
        $this->authorize('approve', $entry);

        $entry = $this->journals->post($entry, $request->user());

        return $this->success(new JournalEntryResource($entry), "Journal voucher {$entry->voucher_no} posted.");
    }

    /** POST /journal-entries/{entry}/reverse {reason, date?} — returns the new reversal voucher. */
    public function reverse(ReverseJournalEntryRequest $request, JournalEntry $entry): JsonResponse
    {
        $this->authorize('approve', $entry);

        $reversal = $this->journals->reverse($entry, $request->reason(), $request->reversalDate(), $request->user());

        return $this->created(
            new JournalEntryResource($reversal),
            "Journal voucher {$entry->voucher_no} reversed by {$reversal->voucher_no}.",
        );
    }

    /** GET /journal-entries/{entry}/pdf (inline; ?download=1 for an attachment) */
    public function pdf(Request $request, JournalEntry $entry): Response
    {
        $this->authorize('print', $entry);

        return $this->exporter->voucher($entry, $request->boolean('download'));
    }
}

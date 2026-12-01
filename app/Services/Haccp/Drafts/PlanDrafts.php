<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Models\Admin;
use App\Models\AssistantConversation;
use App\Models\PlanDraft;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates and saves draft plans: from the chat, and from an uploaded seed workbook (one draft per product, each
 * compared with the library at once so its gaps are suggested).
 */
final class PlanDrafts
{
    /** Uploaded workbooks are kept privately, next to the drafts made from them. */
    public const string DISK = 'local';

    public function __construct(
        private WorkbookDraftReader $reader,
        private DraftGapFinder $gaps,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Admin $admin, ?AssistantConversation $conversation, string $source = PlanDraft::SOURCE_CHAT, ?string $file = null, ?string $path = null): PlanDraft
    {
        $data = (new PlanDraftBuilder($data))->data();

        return DB::transaction(function () use ($data, $admin, $conversation, $source, $file, $path): PlanDraft {
            PlanDraft::query()->lockForUpdate()->count();

            return PlanDraft::create([
                'code' => PlanDraft::nextCode(),
                'admin_id' => $admin?->id,
                'assistant_conversation_id' => $conversation?->id,
                'status' => PlanDraft::STATUS_DRAFT,
                'source' => $source,
                'source_file' => $file,
                'upload_path' => $path,
                'data' => $data,
            ]);
        });
    }

    /**
     * Saves a draft's new data (checked by PlanDraftBuilder). Only open drafts change.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(PlanDraft $draft, array $data): void
    {
        if (! $draft->isOpen()) {
            throw new DraftException(__('assistant.drafts.not_open'));
        }

        $draft->update(['data' => (new PlanDraftBuilder($data))->data()]);
    }

    /**
     * Applies changes to an open draft through its builder and saves it.
     *
     * @param  callable(PlanDraftBuilder): mixed  $changes
     */
    public function edit(PlanDraft $draft, callable $changes): mixed
    {
        if (! $draft->isOpen()) {
            throw new DraftException("{$draft->code} is no longer a draft (status: {$draft->status}).");
        }

        $builder = new PlanDraftBuilder($draft->data);
        $result = $changes($builder);
        $this->save($draft, $builder->data());

        return $result;
    }

    /**
     * Compares an open draft with the library and adds the suggestions (DraftGapFinder).
     *
     * @return array{added: list<string>, compared: list<string>}
     */
    public function findGaps(PlanDraft $draft, ?string $baseProduct = null): array
    {
        $found = $this->gaps->find($draft->data, $baseProduct);
        $this->save($draft, $found['data']);

        return ['added' => $found['added'], 'compared' => $found['compared']];
    }

    /**
     * Stores an uploaded workbook and makes a draft of every product in it.
     *
     * @return array{recognized: bool, sheets: list<string>, drafts: list<PlanDraft>, problems: list<string>}
     */
    public function fromWorkbook(UploadedFile $file, Admin $admin, ?AssistantConversation $conversation): array
    {
        $path = $file->store('assistant-uploads/'.$admin->id, self::DISK);

        try {
            $read = $this->reader->read(Storage::disk(self::DISK)->path($path));
        } catch (Throwable $exception) {
            Log::warning('Assistant workbook could not be read', [
                'file' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'error' => get_class($exception).': '.$exception->getMessage(),
            ]);
            Storage::disk(self::DISK)->delete($path);

            return ['recognized' => false, 'sheets' => [], 'drafts' => [], 'problems' => [__('assistant.upload.unreadable')]];
        }

        if (! $read['recognized'] || $read['drafts'] === []) {
            Storage::disk(self::DISK)->delete($path);

            return [...$read, 'drafts' => []];
        }

        $drafts = [];

        foreach ($read['drafts'] as $data) {
            $draft = $this->create($data, $admin, $conversation, PlanDraft::SOURCE_EXCEL, $file->getClientOriginalName(), $path);
            $this->findGaps($draft);
            $drafts[] = $draft->refresh();
        }

        return [...$read, 'drafts' => $drafts];
    }
}

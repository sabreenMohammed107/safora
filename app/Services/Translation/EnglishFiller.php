<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\GeneralHazard;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\SectorCategory;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use App\Services\Forms\FormTranslator;
use App\Services\Haccp\LibraryTranslator;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Gives data typed in Arabic only an English version, so the English interface shows English (the Arabic is never
 * changed and English someone typed is never replaced):
 * - names (HasEnglishText models): `{field}_en`;
 * - library texts (spatie translatable): the `en` translation.
 * The glossaries answer first; the rest goes to Claude (EnglishTranslator). A model saved during a web request is
 * filled after the response is sent (later()); `php artisan safora:english:fill` fills what is still missing.
 */
class EnglishFiller
{
    /**
     * HasEnglishText models: field => kind (EnglishTranslator's kinds).
     *
     * @var array<class-string<Model>, array<string, string>>
     */
    public const array NAMES = [
        Client::class => ['company' => 'company', 'contact_name' => 'person'],
        ClientBranch::class => ['name' => 'branch', 'city' => 'city', 'address' => 'address', 'manager' => 'person'],
        ClientUser::class => ['name' => 'person'],
        Employee::class => ['name' => 'person', 'job_title' => 'title'],
        Admin::class => ['name' => 'person', 'title' => 'title'],
        Agent::class => ['name' => 'person', 'city' => 'city'],
        AdminRole::class => ['name' => 'role', 'description' => 'role'],
        ClientRole::class => ['name' => 'role', 'description' => 'role'],
    ];

    /**
     * Translatable library models and the attributes to fill.
     *
     * @var array<class-string<Model>, list<string>>
     */
    public const array LIBRARY = [
        Sector::class => ['name'],
        SectorCategory::class => ['name'],
        StorageType::class => ['name'],
        Product::class => ['name', 'activity', 'recall_example'],
        ProductStage::class => ['name'],
        GeneralHazard::class => ['name'],
        StageHazard::class => ['control_measure', 'justification'],
        StageCriticalLimit::class => [
            'option_label', 'parameter', 'limit_text', 'ref_product_scope', 'reference_note', 'eib_reference',
            'monitoring', 'responsible', 'correction', 'verification', 'status',
        ],
    ];

    /** @var array<int, Model> models saved in this request, waiting for the response to be sent */
    private array $pending = [];

    private bool $flushing = false;

    /** @var array<string, string>|null */
    private ?array $glossary = null;

    public function __construct(private readonly EnglishTranslator $translator) {}

    /**
     * Every model class the filler covers.
     *
     * @return list<class-string<Model>>
     */
    public static function models(): array
    {
        return [...array_keys(self::NAMES), ...array_keys(self::LIBRARY)];
    }

    /**
     * Fills the model's missing English once the response has been sent (web requests only).
     */
    public function later(Model $model): void
    {
        if ($this->flushing || ! EnglishTranslator::enabled() || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return;
        }

        if ($this->missing($model) === []) {
            return;
        }

        if ($this->pending === []) {
            app()->terminating(fn () => $this->flush());
        }

        $this->pending[spl_object_id($model)] = $model;
    }

    /**
     * The texts of a model that have no English yet.
     *
     * @return list<array{field: string, kind: string, text: string}>
     */
    public function missing(Model $model): array
    {
        $missing = [];

        if (isset(self::NAMES[$model::class])) {
            // A default role's name comes from the translation files.
            if ($model instanceof ClientRole && $model->key !== null) {
                return [];
            }

            foreach (self::NAMES[$model::class] as $field => $kind) {
                $text = trim((string) ($model->getAttributes()[$field] ?? ''));

                if (self::needsEnglish($text) && blank($model->getAttributes()[$field.'_en'] ?? null)) {
                    $missing[] = ['field' => $field, 'kind' => $kind, 'text' => $text];
                }
            }
        }

        foreach (self::LIBRARY[$model::class] ?? [] as $field) {
            $text = trim((string) $model->getTranslation($field, 'ar', false));

            if (self::needsEnglish($text) && blank($model->getTranslation($field, 'en', false))) {
                $missing[] = ['field' => $field, 'kind' => 'text', 'text' => $text];
            }
        }

        return $missing;
    }

    /**
     * Fills the missing English of the given models: glossary first, then Claude in batches. A batch that fails is
     * reported and left for the next run.
     *
     * @param  iterable<Model>  $models
     * @return int the number of texts filled
     */
    public function fill(iterable $models): int
    {
        $glossary = $this->glossary();
        $filled = 0;
        $queue = [];
        $dirty = [];

        foreach ($models as $model) {
            foreach ($this->missing($model) as $item) {
                $english = isset(self::LIBRARY[$model::class]) ? ($glossary[$item['text']] ?? null) : null;

                if ($english !== null) {
                    $this->put($model, $item['field'], $english);
                    $dirty[spl_object_id($model)] = $model;
                    $filled++;

                    continue;
                }

                $queue[] = [$model, $item];
            }
        }

        if (! EnglishTranslator::enabled()) {
            $queue = [];
        }

        foreach (array_chunk($queue, max(1, (int) config('assistant.english_fill.batch', 40))) as $batch) {
            try {
                $english = $this->translator->translate(array_map(fn (array $entry): array => ['kind' => $entry[1]['kind'], 'text' => $entry[1]['text']], $batch));
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            foreach ($batch as $index => [$model, $item]) {
                if ($english[$index] !== '') {
                    $this->put($model, $item['field'], $english[$index]);
                    $dirty[spl_object_id($model)] = $model;
                    $filled++;
                }
            }
        }

        foreach ($dirty as $model) {
            $model->saveQuietly();
        }

        return $filled;
    }

    /**
     * Fills the models saved in this request (runs after the response).
     */
    public function flush(): void
    {
        $models = $this->pending;
        $this->pending = [];
        $this->flushing = true;

        try {
            $this->fill(array_values($models));
        } finally {
            $this->flushing = false;
        }
    }

    /**
     * Arabic text worth an English version (text already in Latin letters shows as it is).
     */
    public static function needsEnglish(string $text): bool
    {
        return $text !== '' && preg_match('/\p{Arabic}/u', $text) === 1;
    }

    private function put(Model $model, string $field, string $english): void
    {
        if (isset(self::NAMES[$model::class])) {
            $model->setAttribute($field.'_en', mb_substr($english, 0, 255));

            return;
        }

        $model->setTranslation($field, 'en', $english);
    }

    /**
     * @return array<string, string>
     */
    private function glossary(): array
    {
        return $this->glossary ??= FormTranslator::load(base_path(LibraryTranslator::REFERENCE_GLOSSARY))
            + FormTranslator::load(base_path(LibraryTranslator::DEFAULT_GLOSSARY))
            + FormTranslator::load(base_path(FormTranslator::DEFAULT_GLOSSARY));
    }
}

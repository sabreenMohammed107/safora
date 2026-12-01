<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\Admin;
use App\Models\AssistantConversation;
use App\Services\Assistant\Tools\Tool;
use App\Services\Haccp\Drafts\DraftException;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The tools the assistant may call, and running one by name. */
class ToolRegistry
{
    /** @var list<class-string<Tool>> */
    public const array TOOLS = [
        Tools\FindSimilarProducts::class,
        Tools\GetProductPlan::class,
        Tools\SearchGeneralHazards::class,
        Tools\ListSectorsAndStorage::class,
        Tools\CreateDraft::class,
        Tools\EditDraft::class,
        Tools\GetDraft::class,
        Tools\FindDraftGaps::class,
        Tools\OfferChoices::class,
    ];

    /**
     * @return array<string, Tool> by name
     */
    public function tools(): array
    {
        $tools = [];

        foreach (self::TOOLS as $class) {
            try {
                $tool = app($class);
                $tools[$tool->name()] = $tool;
            } catch (Throwable $exception) {
                // A broken tool is left out; the chat keeps working with the others.
                Log::error('Assistant tool could not be loaded', ['tool' => $class, 'error' => $exception->getMessage()]);
            }
        }

        return $tools;
    }

    /**
     * API tool definitions; the last one marks the end of the cached prompt prefix (prompt caching).
     *
     * @param  array<string, Tool>  $tools
     * @return list<array<string, mixed>>
     */
    public function definitions(array $tools): array
    {
        $definitions = array_values(array_map(fn (Tool $tool): array => $tool->definition(), $tools));

        if ($definitions !== []) {
            $definitions[array_key_last($definitions)]['cache_control'] = ['type' => 'ephemeral'];
        }

        return $definitions;
    }

    /**
     * Runs a tool. Unknown tools and failures come back as an error result Claude can explain, never as an
     * exception; a DraftException's message (a broken rule) goes back to Claude as it is.
     *
     * @param  array<string, Tool>  $tools
     * @return array{0: array<string, mixed>, 1: bool, 2: ?array<string, mixed>, 3: bool} the result for Claude, whether
     *                                                                                    it is an error, what the widget
     *                                                                                    shows, whether the turn ends
     */
    public function run(array $tools, string $name, mixed $input, Admin $admin, ?AssistantConversation $conversation = null): array
    {
        $tool = $tools[$name] ?? null;

        if ($tool === null) {
            return [['error' => "Unknown tool: {$name}"], true, null, false];
        }

        try {
            $tool->conversation = $conversation;
            $result = $tool->handle(is_array($input) ? $input : [], $admin);
            $ui = $result['_ui'] ?? null;
            unset($result['_ui']);
            $isError = isset($result['error']);

            return [$result, $isError, $ui, ! $isError && $tool->stopsTurn()];
        } catch (DraftException $exception) {
            return [['error' => $exception->getMessage()], true, null, false];
        } catch (Throwable $exception) {
            Log::warning('Assistant tool failed', ['tool' => $name, 'error' => $exception->getMessage()]);

            return [['error' => 'The data could not be loaded right now. Tell the admin and try again later.'], true, null, false];
        }
    }
}

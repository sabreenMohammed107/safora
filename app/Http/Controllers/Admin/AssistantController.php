<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AssistantConversation;
use App\Models\PlanDraft;
use App\Services\Assistant\AgentLoop;
use App\Services\Haccp\Drafts\PlanDrafts;
use App\Services\Haccp\Drafts\WorkbookDraftReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The admin chat assistant (components/admin-assistant, adminAssistant() in resources/js/app.js). The chat is
 * found by a token kept in the session, never one sent by the browser. Routes need haccp.manage; with the
 * assistant switched off (config assistant.enabled) they answer 404.
 */
class AssistantController extends Controller
{
    private const string SESSION_KEY = 'admin_assistant.conversation';

    public function message(Request $request, AgentLoop $agent): JsonResponse
    {
        abort_unless(config('assistant.enabled'), 404);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) config('assistant.max_message_length')],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $conversation = $this->conversation($request, $admin);

        if ($conversation->user_messages >= (int) config('assistant.max_user_messages')) {
            return response()->json(['reply' => __('assistant.limit'), 'limit' => true, 'chat' => self::chatId($request)]);
        }

        // One answer can take several calls to Claude (tool rounds, retries): more than PHP's usual 30 seconds.
        self::allowLongRequest(max(180, (int) config('assistant.timeout') * 2));

        try {
            $reply = $agent->reply($conversation, trim($data['message']), $admin);
        } catch (Throwable $exception) {
            Log::error('Assistant reply failed', ['conversation' => $conversation->id, 'error' => $exception->getMessage()]);

            return response()->json(['reply' => __('assistant.error'), 'error' => true, 'chat' => self::chatId($request)], 503);
        }

        return response()->json(['reply' => $reply['text'], 'ui' => $reply['ui'], 'chat' => self::chatId($request)]);
    }

    /**
     * An uploaded seed workbook: one draft per product, compared with the library at once. The widget then sends
     * the chat a message naming the drafts, so the assistant explains them.
     */
    public function upload(Request $request, PlanDrafts $drafts): JsonResponse
    {
        abort_unless(config('assistant.enabled'), 404);

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('assistant.max_upload_kb')],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $conversation = $this->conversation($request, $admin);
        self::allowLongRequest(180);

        $result = $drafts->fromWorkbook($request->file('file'), $admin, $conversation);

        if (! $result['recognized']) {
            return response()->json([
                'reply' => __('assistant.upload.unknown', [
                    'sheets' => implode(__('common.list_separator'), $result['sheets']) ?: '—',
                    'required' => implode(__('common.list_separator'), WorkbookDraftReader::REQUIRED_SHEETS),
                ]).($result['problems'] !== [] ? ' '.implode(' ', $result['problems']) : ''),
                'error' => true,
                'chat' => self::chatId($request),
            ], 422);
        }

        if ($result['drafts'] === []) {
            return response()->json(['reply' => implode(' ', $result['problems']), 'error' => true, 'chat' => self::chatId($request)], 422);
        }

        $codes = array_map(fn (PlanDraft $draft): string => $draft->code, $result['drafts']);
        $name = $request->file('file')->getClientOriginalName();

        return response()->json([
            'ui' => array_map(fn (PlanDraft $draft): array => [
                'type' => 'draft',
                'code' => $draft->code,
                'name' => $draft->productName(),
                'url' => route('admin.reference.plan-drafts.show', $draft),
                'status' => $draft->status,
                'counts' => $draft->summary(),
            ], $result['drafts']),
            'followup' => __('assistant.upload.followup', ['file' => $name, 'codes' => implode(__('common.list_separator'), $codes)]),
            'chat' => self::chatId($request),
        ], 201);
    }

    /** Starts a new chat (the widget's "new chat" button). */
    public function reset(Request $request): JsonResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['ok' => true]);
    }

    /**
     * Names the current chat for the widget, which keeps the messages on screen in localStorage and shows them only
     * while this is the same chat of the same admin. Not the token: knowing it gives nothing. '' when there is none.
     */
    public static function chatId(Request $request): string
    {
        $token = $request->session()->get(self::SESSION_KEY);

        return $token ? substr(hash_hmac('sha256', $token.'|'.$request->user('admin')?->id, (string) config('app.key')), 0, 20) : '';
    }

    /**
     * Raises PHP's time limit for this request to $seconds, only when a lower limit is set: an unlimited process (the
     * console, the test runner) keeps no limit, because set_time_limit() would bind the whole process.
     */
    private static function allowLongRequest(int $seconds): void
    {
        $current = (int) ini_get('max_execution_time');

        if ($current > 0 && $current < $seconds) {
            @set_time_limit($seconds);
        }
    }

    private function conversation(Request $request, Admin $admin): AssistantConversation
    {
        $token = $request->session()->get(self::SESSION_KEY);
        $conversation = $token ? AssistantConversation::query()->where('token', $token)->where('admin_id', $admin->id)->first() : null;

        if ($conversation === null) {
            $conversation = AssistantConversation::start($admin, app()->getLocale(), $request->ip());
            $request->session()->put(self::SESSION_KEY, $conversation->token);
        }

        return $conversation;
    }
}

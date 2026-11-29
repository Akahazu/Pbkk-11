<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatAiRequest;
use App\Models\AiLog;
use App\Models\ChatMessage;
use App\Services\LlmService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatAiStreamController extends Controller
{
    public function __invoke(ChatAiRequest $request, LlmService $llm)
    {
        @ignore_user_abort(true);
        @set_time_limit(120);
        @ini_set('max_execution_time', '120');

        $user = $request->user();
        $prompt = $request->string('prompt')->toString();

        $session = $request->filled('session_id')
            ? $user->chatSessions()->findOrFail($request->integer('session_id'))
            : $user->chatSessions()->create(['title' => Str::limit($prompt, 50)]);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'user',
            'content' => $prompt,
        ]);

        $history = $session->messages()->orderBy('id')->get(['role', 'content'])
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->all();

        $systemPrompt = config('services.senopati.system_prompt');
        if (! empty($systemPrompt)) {
            array_unshift($history, ['role' => 'system', 'content' => $systemPrompt]);
        }

        $full = '';
        $sessionId = $session->id;
        $userId = $user->id;
        $promptRef = $prompt;
        $assistantMessageId = null;

        return response()->stream(function () use ($llm, $history, $sessionId, $userId, $promptRef, &$full, &$assistantMessageId) {
            echo "event: start\n";
            echo 'data: '.json_encode(['session_id' => $sessionId])."\n\n";
            @ob_flush();
            flush();

            $persistAssistant = function (string $content) use ($sessionId, &$assistantMessageId): void {
                if (trim($content) === '') {
                    return;
                }

                if ($assistantMessageId) {
                    ChatMessage::whereKey($assistantMessageId)->update([
                        'content' => $content,
                    ]);
                } else {
                    $msg = ChatMessage::create([
                        'chat_session_id' => $sessionId,
                        'role' => 'assistant',
                        'content' => $content,
                    ]);
                    $assistantMessageId = $msg->id;
                }
            };

            $chunkCounter = 0;

            try {
                foreach ($llm->chatStream($history) as $chunk) {
                    if (connection_aborted()) {
                        break;
                    }

                    $full .= $chunk;
                    $chunkCounter++;

                    if ($chunkCounter % 15 === 0) {
                        try {
                            $persistAssistant($full);
                        } catch (\Throwable $checkpointErr) {
                            Log::warning('Stream checkpoint save failed', [
                                'session_id' => $sessionId,
                                'error' => $checkpointErr->getMessage(),
                            ]);
                        }
                    }

                    echo "event: chunk\n";
                    echo 'data: '.json_encode(['delta' => $chunk])."\n\n";
                    @ob_flush();
                    flush();
                }
            } catch (\Throwable $e) {
                Log::error('Stream failure', ['session_id' => $sessionId, 'error' => $e->getMessage()]);
                if (! connection_aborted()) {
                    echo "event: error\n";
                    echo 'data: '.json_encode(['message' => 'AI stream interrupted or timed out'])."\n\n";
                    @ob_flush();
                    flush();
                }
            } finally {
                try {
                    $persistAssistant($full);

                    if (trim($full) !== '') {
                        try {
                            AiLog::create([
                                'user_id' => $userId,
                                'chat_session_id' => $sessionId,
                                'prompt' => $promptRef,
                                'ai_answer' => $full,
                                'model' => config('services.senopati.model'),
                                'prompt_tokens' => null,
                                'completion_tokens' => null,
                                'total_tokens' => null,
                            ]);
                        } catch (\Throwable $logErr) {
                            Log::warning('AiLog insert failed', ['error' => $logErr->getMessage()]);
                        }
                    }
                } catch (\Throwable $saveErr) {
                    Log::error('Failed saving assistant message', [
                        'session_id' => $sessionId,
                        'error' => $saveErr->getMessage(),
                    ]);
                }

                if (! connection_aborted()) {
                    echo "event: done\n";
                    echo 'data: '.json_encode(['session_id' => $sessionId])."\n\n";
                    @ob_flush();
                    flush();
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }
}

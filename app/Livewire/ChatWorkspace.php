<?php

namespace App\Livewire;

use App\Models\AiLog;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\LlmService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;

class ChatWorkspace extends Component
{
    public ?int $sessionId = null;

    public string $prompt = '';

    public string $errorMessage = '';

    public array $extractedCodeBlocks = [];

    public int $selectedCodeIndex = 0;

    public string $visualizerTab = 'code'; // 'code' | 'preview'

    public ?int $inspectedMessageId = null;

    public bool $showRightPanel = true;

    public bool $showInspectButton = true;

    public bool $isDemoCodeActive = false;

    public array $drafts = [];

    public function mount(?int $sessionId = null): void
    {
        if ($sessionId) {
            $this->loadSession($sessionId);

            return;
        }

        $latest = ChatSession::where('user_id', Auth::id())
            ->latest('id')
            ->first();

        if ($latest) {
            $this->sessionId = $latest->id;
            $this->prompt = $this->drafts[$latest->id] ?? '';
        }
    }

    #[On('session-selected')]
    public function loadSession(int $sessionId): void
    {
        $session = ChatSession::where('user_id', Auth::id())->findOrFail($sessionId);

        $this->sessionId = $session->id;
        $this->prompt = $this->drafts[$session->id] ?? '';
        $this->errorMessage = '';
        $this->inspectedMessageId = null;
        $this->selectedCodeIndex = 0;
        $this->visualizerTab = 'code';
        $this->extractedCodeBlocks = [];
        $this->isDemoCodeActive = false;

        $this->dispatch('reset-scanner');
    }

    #[On('new-session-requested')]
    public function startNewSession(): void
    {
        $session = ChatSession::create([
            'user_id' => Auth::id(),
            'title' => 'New SOC Investigation',
        ]);

        $this->sessionId = $session->id;
        $this->prompt = $this->drafts[$session->id] ?? '';
        $this->errorMessage = '';
        $this->inspectedMessageId = null;
        $this->selectedCodeIndex = 0;
        $this->visualizerTab = 'code';
        $this->extractedCodeBlocks = [];
        $this->isDemoCodeActive = false;

        $this->dispatch('session-created', sessionId: $session->id);
    }

    #[On('stream-finished')]
    public function refreshAfterStream(?int $sessionId = null): void
    {
        if ($sessionId) {
            $this->sessionId = $sessionId;
            $this->drafts[$sessionId] = '';
        }

        $this->prompt = '';
        $this->inspectedMessageId = null;
        $this->selectedCodeIndex = 0;
        $this->visualizerTab = 'code';
        $this->isDemoCodeActive = false;
        $this->dispatch('sessions-updated');
    }

    public function toggleRightPanel(): void
    {
        $this->showRightPanel = ! $this->showRightPanel;

        if ($this->showRightPanel && ! $this->isDemoCodeActive && $this->sessionId) {
            $messages = ChatMessage::where('chat_session_id', $this->sessionId)->orderBy('id')->get();
            $target = $this->inspectedMessageId
                ? $messages->firstWhere('id', $this->inspectedMessageId)
                : $messages->where('role', 'assistant')->last();

            if ($target) {
                $this->parseCodeBlocksFromText($target->content);
            }
        }
    }

    public function toggleInspectButton(): void
    {
        $this->showInspectButton = ! $this->showInspectButton;
    }

    public function toggleVisualizerTab(): void
    {
        $this->visualizerTab = $this->visualizerTab === 'code' ? 'preview' : 'code';
    }

    public function loadDemoCode(string $preset): void
    {
        $this->showRightPanel = true;
        $this->inspectedMessageId = null;
        $this->isDemoCodeActive = true;

        if ($preset === 'html_landing') {
            $htmlCode = <<<'HTML'
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>SOC Sentinel — Landing Page</title>
  <style>
    body {
      margin: 0;
      font-family: system-ui, -apple-system, sans-serif;
      background: #0f172a;
      color: #f8fafc;
      line-height: 1.6;
    }
    header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 18px 32px;
      border-bottom: 1px solid #1e293b;
    }
    .brand { font-weight: 700; font-size: 1.1rem; color: #38bdf8; }
    .btn {
      background: #4f46e5;
      color: #fff;
      padding: 10px 18px;
      border-radius: 8px;
      text-decoration: none;
      font-size: 0.9rem;
      font-weight: 600;
    }
    .hero {
      max-width: 720px;
      margin: 70px auto;
      padding: 0 24px;
      text-align: center;
    }
    h1 { font-size: 2.2rem; margin-bottom: 12px; }
    p { color: #cbd5e1; margin-bottom: 24px; }
    .cards {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 16px;
      max-width: 820px;
      margin: 0 auto 60px;
      padding: 0 24px;
    }
    .card {
      background: #1e293b;
      border: 1px solid #334155;
      border-radius: 10px;
      padding: 18px;
    }
    .card h3 { margin: 0 0 6px; font-size: 1rem; color: #93c5fd; }
    .card p { margin: 0; font-size: 0.88rem; }
  </style>
</head>
<body>
  <header>
    <div class="brand">SOC Sentinel</div>
    <a href="#fitur" class="btn">Mulai Pantau</a>
  </header>

  <section class="hero">
    <h1>Deteksi Ancaman Lebih Cepat &amp; Terstruktur</h1>
    <p>Workspace pemantauan log, analisis insiden, dan respons keamanan real-time untuk tim SOC.</p>
    <a href="#fitur" class="btn">Lihat Fitur Utama</a>
  </section>

  <section id="fitur" class="cards">
    <div class="card">
      <h3>Real-Time Log Scan</h3>
      <p>Pantau progres pemindaian file log secara langsung dan bertahap.</p>
    </div>
    <div class="card">
      <h3>AI Incident Assistant</h3>
      <p>Dapatkan ringkasan anomali dan rekomendasi mitigasi dengan cepat.</p>
    </div>
    <div class="card">
      <h3>Code Visualizer</h3>
      <p>Tinjau skrip dan pratinjau halaman HTML langsung di samping chat.</p>
    </div>
  </section>
</body>
</html>
HTML;

            $this->extractedCodeBlocks = [
                [
                    'index' => 0,
                    'language' => 'html',
                    'code' => $htmlCode,
                ],
            ];
            $this->selectedCodeIndex = 0;
            $this->visualizerTab = 'preview';

            $this->appendSimulatedDemoExchange(
                userPrompt: 'Buatkan landing page HTML simpel untuk SOC Sentinel.',
                assistantReply: "Berikut landing page HTML simpel untuk SOC Sentinel:\n\n```html\n{$htmlCode}\n```"
            );

            return;
        }

        if ($preset === 'python_hanoi') {
            $pythonCode = <<<'PYTHON'
def hanoi_tower(n: int, source: str, auxiliary: str, target: str) -> None:
    """Menampilkan langkah pemindahan cakram pada permainan Tower of Hanoi."""
    if n <= 0:
        return

    if n == 1:
        print(f"Pindahkan cakram 1 dari {source} ke {target}")
        return

    hanoi_tower(n - 1, source, target, auxiliary)
    print(f"Pindahkan cakram {n} dari {source} ke {target}")
    hanoi_tower(n - 1, auxiliary, source, target)


if __name__ == "__main__":
    jumlah_cakram = 3
    total_langkah = (2**jumlah_cakram) - 1
    print(f"Tower of Hanoi ({jumlah_cakram} cakram) — Total langkah: {total_langkah}\n")
    hanoi_tower(jumlah_cakram, "A", "B", "C")
PYTHON;

            $this->extractedCodeBlocks = [
                [
                    'index' => 0,
                    'language' => 'python',
                    'code' => $pythonCode,
                ],
            ];
            $this->selectedCodeIndex = 0;
            $this->visualizerTab = 'code';

            $this->appendSimulatedDemoExchange(
                userPrompt: 'Buatkan kode Python rekursif untuk Tower of Hanoi.',
                assistantReply: "Berikut kode Python Tower of Hanoi secara rekursif:\n\n```python\n{$pythonCode}\n```"
            );
        }
    }

    private function appendSimulatedDemoExchange(string $userPrompt, string $assistantReply): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $session = $this->sessionId
            ? ChatSession::where('user_id', $user->id)->findOrFail($this->sessionId)
            : ChatSession::create([
                'user_id' => $user->id,
                'title' => Str::limit($userPrompt, 50),
            ]);

        $this->sessionId = $session->id;

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'user',
            'content' => $userPrompt,
        ]);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'content' => $assistantReply,
        ]);

        $this->dispatch('sessions-updated');
    }

    public function sendPrompt(): void
    {
        $text = trim($this->prompt);
        $this->errorMessage = '';

        if ($text === '') {
            $this->addError('prompt', 'Prompt is required.');

            return;
        }

        if (mb_strlen($text) > 1000) {
            $this->addError('prompt', 'Prompt must not exceed 1000 characters.');

            return;
        }

        $user = Auth::user();
        if (! $user) {
            return;
        }

        $session = $this->sessionId
            ? ChatSession::where('user_id', $user->id)->findOrFail($this->sessionId)
            : ChatSession::create([
                'user_id' => $user->id,
                'title' => Str::limit($text, 50),
            ]);

        $this->sessionId = $session->id;

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'user',
            'content' => $text,
        ]);

        $this->prompt = '';
        $this->drafts[$session->id] = '';

        try {
            $history = $session->messages()->orderBy('id')->get(['role', 'content'])
                ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->all();

            $systemPrompt = config('services.senopati.system_prompt');
            if (! empty($systemPrompt)) {
                array_unshift($history, ['role' => 'system', 'content' => $systemPrompt]);
            }

            $result = app(LlmService::class)->chat($history);

            if (is_array($result)) {
                $answer = (string) ($result['content'] ?? '');
                $model = $result['model'] ?? config('services.senopati.model');
                $promptTokens = $result['usage']['prompt_tokens'] ?? null;
                $completionTokens = $result['usage']['completion_tokens'] ?? null;
                $totalTokens = $result['usage']['total_tokens'] ?? null;
            } else {
                $answer = (string) $result;
                $model = config('services.senopati.model');
                $promptTokens = null;
                $completionTokens = null;
                $totalTokens = null;
            }

            ChatMessage::create([
                'chat_session_id' => $session->id,
                'role' => 'assistant',
                'content' => $answer,
            ]);

            if (class_exists(AiLog::class)) {
                AiLog::create([
                    'user_id' => $user->id,
                    'chat_session_id' => $session->id,
                    'prompt' => $text,
                    'ai_answer' => $answer,
                    'model' => $model,
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'total_tokens' => $totalTokens,
                ]);
            }

            $this->dispatch('sessions-updated');
        } catch (\Throwable $e) {
            $this->errorMessage = 'AI service unavailable: '.$e->getMessage();
        }
    }

    public function selectCodeBlock(int $index): void
    {
        $this->selectedCodeIndex = $index;
        $this->visualizerTab = 'code';
    }

    public function inspectMessageCode(int $messageId): void
    {
        if (! $this->sessionId) {
            return;
        }

        $message = ChatMessage::where('chat_session_id', $this->sessionId)
            ->findOrFail($messageId);

        $this->isDemoCodeActive = false;
        $this->showRightPanel = true;
        $this->inspectedMessageId = $message->id;
        $this->selectedCodeIndex = 0;
        $this->visualizerTab = 'code';
        $this->parseCodeBlocksFromText($message->content);
    }

    public function syncCodeBlocks($messages): void
    {
        if ($this->isDemoCodeActive) {
            return;
        }

        if ($this->inspectedMessageId) {
            $targetMessage = $messages->firstWhere('id', $this->inspectedMessageId);
            if ($targetMessage) {
                $this->parseCodeBlocksFromText($targetMessage->content);
            }
        }
    }

    public function parseCodeBlocksFromText(string $markdown): void
    {
        $pattern = '/```([a-zA-Z0-9_-]*)[ \t]*\R([\s\S]*?)(```|$)/';
        preg_match_all($pattern, $markdown, $matches, PREG_SET_ORDER);

        $this->extractedCodeBlocks = collect($matches)
            ->filter(fn (array $match) => trim($match[2]) !== '')
            ->map(function (array $match, int $idx) {
                return [
                    'index' => $idx,
                    'language' => strtolower(trim($match[1])) ?: 'plaintext',
                    'code' => trim($match[2]),
                ];
            })
            ->values()
            ->all();

        if ($this->selectedCodeIndex >= count($this->extractedCodeBlocks)) {
            $this->selectedCodeIndex = 0;
        }
    }

    public function renderMarkdown(string $content): string
    {
        $escaped = preg_replace_callback(
            '/<(\/?)([a-zA-Z0-9-]+)([^>]*)>/',
            function (array $m) {
                $allowed = ['code', 'pre', 'br', 'strong', 'em', 'b', 'i', 'u', 'ul', 'ol', 'li', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'hr'];
                if (in_array(strtolower($m[2]), $allowed, true)) {
                    return $m[0];
                }

                return htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            },
            $content
        ) ?? $content;

        if (class_exists(Str::class) && method_exists(Str::class, 'markdown')) {
            return Str::markdown($escaped);
        }

        return nl2br(e($escaped));
    }

    public function render(): View
    {
        $messages = $this->sessionId
            ? ChatMessage::where('chat_session_id', $this->sessionId)->orderBy('id')->get()
            : collect();

        $this->syncCodeBlocks($messages);

        return view('livewire.chat-workspace', [
            'messages' => $messages,
        ]);
    }
}

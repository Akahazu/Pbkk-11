<div
    class="flex flex-col lg:flex-row h-full min-h-0 min-w-0 overflow-hidden bg-background divide-y lg:divide-y-0 lg:divide-x divide-border"
    wire:key="lw-chat-workspace"
    x-data="chatWorkspace"
    x-init="
        window.parseMarkdownCodeBlocks = window.parseMarkdownCodeBlocks || function (raw) {
            if (!raw || !raw.includes('```')) return [];
            const regex = /```([a-zA-Z0-9_-]*)[ \t]*\r?\n([\s\S]*?)(?:```|$)/g;
            const list = [];
            let match;
            let idx = 0;
            while ((match = regex.exec(raw)) !== null) {
                const code = (match[2] || '').trim();
                if (code.length > 0) {
                    list.push({
                        index: idx++,
                        language: (match[1] || 'plaintext').trim().toLowerCase() || 'plaintext',
                        code
                    });
                }
            }
            return list;
        };

        window.stripCodeBlocksForChat = window.stripCodeBlocksForChat || function (text) {
            if (!text) return '';
            return text.replace(/```([a-zA-Z0-9_-]*)[ \t]*\r?\n[\s\S]*?(?:```|$)/g, (_, lang) => {
                const label = ((lang || 'code').trim() || 'code').toUpperCase();
                return `\n> *Kode (${label}) dipindahkan ke Right Panel.*\n`;
            });
        };

        window.renderSafeStreamingMarkdown = window.renderSafeStreamingMarkdown || function (text, hideCodeBlocks = false) {
            if (!text) return '';
            const sourceText = hideCodeBlocks && window.stripCodeBlocksForChat
                ? window.stripCodeBlocksForChat(text)
                : text;
            const allowedTags = /^(code|pre|br|strong|em|b|i|u|ul|ol|li|p|h[1-6]|blockquote|hr)$/i;
            const sanitized = sourceText.replace(/<(\/?)([a-zA-Z0-9-]+)([^>]*)>/g, (full, slash, tagName) => {
                if (allowedTags.test(tagName)) {
                    return full;
                }
                return full
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
            });
            return window.marked ? window.marked.parse(sanitized) : sanitized;
        };

        window.__socSessionDrafts = window.__socSessionDrafts || (() => {
            try {
                return JSON.parse(sessionStorage.getItem('soc_session_drafts') || '{}');
            } catch (e) {
                return {};
            }
        })();

        const persistDrafts = () => {
            try {
                sessionStorage.setItem('soc_session_drafts', JSON.stringify(window.__socSessionDrafts));
            } catch (e) {}
        };

        let currentTrackedSession = sessionId || 'default';
        draft = window.__socSessionDrafts[currentTrackedSession] || '';
        pendingPrompt = '';

        $watch('draft', (val) => {
            const key = sessionId || 'default';
            window.__socSessionDrafts[key] = val || '';
            persistDrafts();
        });

        $watch('sessionId', (newId) => {
            const prevKey = currentTrackedSession;
            window.__socSessionDrafts[prevKey] = draft || '';
            persistDrafts();

            currentTrackedSession = newId || 'default';
            pendingPrompt = '';
            draft = window.__socSessionDrafts[currentTrackedSession] || '';
            scrollToBottom(true);
        });

        scrollToBottom(true);
    "
    x-on:fill-prompt-from-scan.window="draft = $event.detail.prompt; $nextTick(() => document.getElementById('chat-prompt-input')?.focus())"
    x-on:sessions-updated.window="$nextTick(() => scrollToBottom(false))"
>
    <style>
        .soc-prose-text,
        .soc-prose-text p,
        .soc-prose-text li,
        .soc-prose-text strong,
        .soc-prose-text b,
        .soc-prose-text h1,
        .soc-prose-text h2,
        .soc-prose-text h3,
        .soc-prose-text h4,
        .soc-prose-text blockquote {
            color: #0f172a !important;
        }

        .soc-prose-text :not(pre) > code {
            background-color: #e2e8f0 !important;
            color: #0f172a !important;
            padding: 0.1rem 0.35rem;
            border-radius: 0.25rem;
            font-size: 0.85em;
        }

        .soc-prose-text pre,
        .soc-code-surface pre {
            background-color: #0f172a !important;
            color: #f8fafc !important;
            border-radius: 0.375rem;
            padding: 0.75rem;
            overflow-x: auto;
        }

        .soc-prose-text pre code,
        .soc-code-surface pre code,
        .soc-code-surface code[class*="language-"],
        .soc-code-surface pre[class*="language-"] {
            background-color: transparent !important;
            color: #f8fafc !important;
            text-shadow: none !important;
        }

        .soc-code-surface .token.comment,
        .soc-code-surface .token.prolog,
        .soc-code-surface .token.doctype,
        .soc-code-surface .token.cdata {
            color: #94a3b8 !important;
        }

        .soc-code-surface .token.string,
        .soc-code-surface .token.attr-value,
        .soc-code-surface .token.char {
            color: #86efac !important;
        }

        .soc-code-surface .token.keyword,
        .soc-code-surface .token.operator,
        .soc-code-surface .token.atrule,
        .soc-code-surface .token.boolean,
        .soc-code-surface .token.number {
            color: #93c5fd !important;
        }

        .soc-code-surface .token.function,
        .soc-code-surface .token.class-name {
            color: #fde047 !important;
        }
    </style>

    @php
        $stripCodeInChat = function (string $content): string {
            $fence = str_repeat('`', 3);
            $normalized = str_replace(["\r\n", "\r"], "\n", $content);$parts = explode($fence,$normalized);

            if (count($parts) < 2) {
                return $content;
            }

            $out =$parts[0];
            for ($i = 1; $i < count($parts); $i += 2) {$segment = $parts[$i];
                $newlinePos = strpos($segment, "\n");
                $lang = 'code';

                if ($newlinePos !== false) {$firstLine = strtolower(trim(substr($segment, 0,$newlinePos)));
                    $lang = preg_replace('/[^a-z0-9_-]/', '',$firstLine) ?: 'code';
                }

                $out .= "\n> *Kode (".strtoupper($lang).") dipindahkan ke Right Panel.*\n";

                if (isset($parts[$i + 1])) {$out .= $parts[$i + 1];
                }
            }

            return $out;
        };
    @endphp

    <!-- KOLOM KIRI: Chat Stream & Input -->
    <div class="{{ $showRightPanel ? 'w-full lg:w-7/12' : 'w-full' }} min-w-0 min-h-0 flex flex-col h-full overflow-hidden bg-background">
        <!-- Header bar -->
        <div class="px-4 py-3 border-b border-border bg-background flex items-center justify-between gap-2 shrink-0 min-w-0">
            <div class="text-sm font-semibold text-foreground truncate min-w-0">
                <template x-if="sessionId">
                    <span x-text="'Session #' + sessionId"></span>
                </template>
                <template x-if="!sessionId">
                    <span>Start a New SOC Session</span>
                </template>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <div
                    x-show="isThinking || isStreaming"
                    x-cloak
                    class="text-xs text-accent-foreground font-medium flex items-center gap-1.5 shrink-0"
                >
                    <svg class="animate-spin h-3.5 w-3.5 text-accent-foreground shrink-0" xmlns="[http://www.w3.org/2000/svg](http://www.w3.org/2000/svg)" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="whitespace-nowrap" x-text="isThinking ? 'AI is thinking...' : 'Streaming response...'"></span>
                    <button
                        type="button"
                        @click="stopStream()"
                        class="ml-1 px-2 py-0.5 rounded border border-red-300 bg-red-50 text-[11px] text-red-700 hover:bg-red-100 font-semibold shrink-0 whitespace-nowrap"
                    >
                        Stop
                    </button>
                </div>

                <button
                    type="button"
                    wire:click="toggleInspectButton"
                    class="rounded border border-border bg-background px-2 py-1 text-[11px] font-medium text-muted-foreground hover:text-foreground hover:bg-muted transition shrink-0 whitespace-nowrap"
                >
                    {{ $showInspectButton ? 'Hide Inspect' : 'Show Inspect' }}
                </button>

                <button
                    type="button"
                    wire:click="toggleRightPanel"
                    class="rounded border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-foreground hover:bg-muted transition shrink-0 whitespace-nowrap"
                >
                    {{ $showRightPanel ? 'Hide Right Panel' : 'Show Right Panel' }}
                </button>
            </div>
        </div>

        <!-- Messages Container -->
        <div x-ref="messagesContainer" class="flex-1 min-h-0 min-w-0 overflow-y-auto overflow-x-hidden p-4 space-y-3">
            @forelse ($messages as $message)
                <div
                    wire:key="msg-{{ $message->id }}"
                    class="flex min-w-0 {{ $message->role === 'user' ? 'justify-end' : 'justify-start' }}"
                >
                    <div class="max-w-[88%] min-w-0 rounded-lg px-4 py-2.5 text-sm overflow-hidden {{ $message->role === 'user' ? 'bg-accent text-accent-foreground' : 'bg-white text-slate-900 border border-border' }}">
                        <div class="flex items-center justify-between gap-3 mb-1 min-w-0">
                            <span class="inline-block shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded {{ $message->role === 'user' ? 'bg-accent text-accent-foreground' : 'bg-slate-100 text-slate-700' }} font-semibold">
                                {{ $message->role }}
                            </span>
                            @if ($showInspectButton && $message->role === 'assistant' && str_contains($message->content, '```'))
                                <button
                                    type="button"
                                    wire:click="inspectMessageCode({{ $message->id }})"
                                    class="text-[11px] font-medium text-indigo-600 hover:underline shrink-0 whitespace-nowrap"
                                >
                                    Inspect Code &rarr;
                                </button>
                            @endif
                        </div>

                        @if ($message->role === 'user')
                            <div class="break-words whitespace-pre-wrap">{{ $message->content }}</div>
                        @else
                            @php
                                $chatRenderedContent = $showRightPanel
                                    ? $stripCodeInChat($message->content)
                                    : $message->content;
                            @endphp
                            <div class="soc-prose-text prose prose-sm max-w-none min-w-0 break-words [&>pre]:max-w-full [&>pre]:overflow-x-auto [&>code]:break-all">
                                {!! $this->renderMarkdown($chatRenderedContent) !!}
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <template x-if="!isThinking && !isStreaming">
                    <div class="h-full flex items-center justify-center text-sm text-muted-foreground text-center px-4">
                        Send a prompt or upload a log file on the right panel to begin an analysis session.
                    </div>
                </template>
            @endforelse

            <!-- Optimistic user bubble -->
            <template x-if="(isThinking || isStreaming) && pendingPrompt">
                <div class="flex justify-end min-w-0">
                    <div class="max-w-[88%] min-w-0 rounded-lg px-4 py-2.5 text-sm bg-accent text-accent-foreground overflow-hidden">
                        <div class="inline-block shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-accent text-accent-foreground mb-1 font-semibold">
                            user
                        </div>
                        <div class="break-words whitespace-pre-wrap" x-text="pendingPrompt"></div>
                    </div>
                </div>
            </template>

            <!-- Streaming assistant bubble and thinking animation -->
            <template x-if="isThinking || isStreaming">
                <div class="flex justify-start min-w-0">
                    <div class="max-w-[88%] min-w-0 rounded-lg px-4 py-2.5 text-sm bg-white text-slate-900 border border-border shadow-sm overflow-hidden">
                        <div class="inline-block shrink-0 text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 mb-1 font-semibold">
                            assistant
                        </div>

                        <template x-if="isThinking">
                            <div class="flex items-center gap-1.5 py-1">
                                <div class="w-2 h-2 bg-accent-foreground rounded-full animate-bounce [animation-delay:-0.3s]"></div>
                                <div class="w-2 h-2 bg-accent-foreground rounded-full animate-bounce [animation-delay:-0.15s]"></div>
                                <div class="w-2 h-2 bg-accent-foreground rounded-full animate-bounce"></div>
                            </div>
                        </template>

                        <template x-if="isStreaming">
                            <div class="min-w-0">
                                <div
                                    class="soc-prose-text prose prose-sm max-w-none min-w-0 break-words [&>pre]:max-w-full [&>pre]:overflow-x-auto [&>code]:break-all"
                                    x-html="window.renderSafeStreamingMarkdown ? window.renderSafeStreamingMarkdown(streamingContent, {{ $showRightPanel ? 'true' : 'false' }}) : (window.marked ? window.marked.parse(streamingContent) : streamingContent)"
                                ></div>
                                <span class="bg-slate-900 animate-pulse inline-block w-[2px] h-4 mt-1 align-middle">&zwnj;</span>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        @if ($errorMessage)
            <div class="mx-4 mb-2 px-3 py-2 text-xs text-red-700 bg-red-50 border border-red-200 rounded shrink-0 truncate">
                {{ $errorMessage }}
            </div>
        @endif

        <template x-if="errorMessage">
            <div class="mx-4 mb-2 px-3 py-2 text-xs text-red-700 bg-red-50 border border-red-200 rounded shrink-0 truncate" x-text="errorMessage"></div>
        </template>

        <!-- Chat Form -->
        <form
            x-on:submit.prevent="
                if ((draft || '').trim()) {
                    pendingPrompt = draft.trim();
                    const key = sessionId || 'default';
                    window.__socSessionDrafts[key] = '';
                    try { sessionStorage.setItem('soc_session_drafts', JSON.stringify(window.__socSessionDrafts)); } catch (e) {}
                }
                sendStreamPrompt();
            "
            class="p-4 border-t border-border bg-background flex items-center gap-2 shrink-0 min-w-0"
        >
            <input
                id="chat-prompt-input"
                type="text"
                x-model="draft"
                placeholder="Ask SOC Analyst AI (max 1000 chars)..."
                maxlength="1000"
                class="flex-1 min-w-0 rounded-md border-border bg-input text-slate-900 shadow-sm focus:border-ring focus:ring-ring text-sm"
                :disabled="isStreaming || isThinking"
            />
            <button
                type="submit"
                :disabled="isStreaming || isThinking || !(draft || '').trim()"
                class="px-4 py-2 rounded-md bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-1.5 shrink-0 whitespace-nowrap"
            >
                <span x-show="!isStreaming && !isThinking" class="whitespace-nowrap">Send</span>
                <span x-show="isStreaming || isThinking" x-cloak class="flex items-center gap-1.5 whitespace-nowrap">
                    <svg class="animate-spin h-3.5 w-3.5 text-white shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span>Thinking...</span>
                </span>
            </button>
        </form>

        @error('prompt')
            <div class="px-4 pb-3 text-xs text-red-600 shrink-0">{{ $message }}</div>
        @enderror
    </div>

    <!-- KOLOM KANAN: Split-Panel Code Visualizer (Challenge 2) & Polling Scanner (Challenge 3) -->
    @if ($showRightPanel)
        <div class="w-full lg:w-5/12 min-w-0 min-h-0 flex flex-col h-full p-3 gap-3 bg-muted/20 overflow-y-auto overflow-x-hidden">
            <!-- Challenge 2: Split-Panel Code Visualizer -->
            <div
                x-data="{
                    copied: false,
                    get currentBlocks() {
                        if (isStreaming && window.parseMarkdownCodeBlocks) {
                            const live = window.parseMarkdownCodeBlocks(streamingContent);
                            if (live.length > 0) return live;
                        }
                        return $wire.extractedCodeBlocks || [];
                    },
                    get activeBlock() {
                        const blocks = this.currentBlocks;
                        if (!blocks.length) return null;
                        const idx = Number($wire.selectedCodeIndex || 0);
                        return blocks[idx] || blocks[0];
                    }
                }"
                x-effect="
                    const _ = JSON.stringify(currentBlocks) + ($wire.visualizerTab || '');
                    if (window.Prism && $refs.codeTarget) {
                        $nextTick(() => Prism.highlightElement($refs.codeTarget));
                    }
                "
                class="flex-1 min-h-[260px] min-w-0 flex flex-col rounded-lg border border-border bg-card text-foreground overflow-hidden shadow-sm"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/50 px-3 py-2 shrink-0 min-w-0">
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <span class="text-xs font-bold uppercase tracking-wider text-foreground mr-1 shrink-0">Code Visualizer</span>
                        <template x-for="block in currentBlocks" :key="block.index">
                            <button
                                type="button"
                                wire:click="selectCodeBlock(block.index)"
                                :class="Number($wire.selectedCodeIndex || 0) === block.index ? 'bg-indigo-600 text-white' : 'bg-background border border-border text-slate-800 hover:bg-muted'"
                                class="rounded px-2 py-0.5 text-[11px] font-mono uppercase transition shrink-0"
                                x-text="(block.language || 'code') + ' #' + (block.index + 1)"
                            ></button>
                        </template>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            wire:click="loadDemoCode('html_landing')"
                            class="rounded border border-border bg-background px-2 py-1 text-[11px] font-medium text-slate-800 hover:bg-muted whitespace-nowrap"
                        >
                            Demo HTML
                        </button>
                        <button
                            type="button"
                            wire:click="loadDemoCode('python_hanoi')"
                            class="rounded border border-border bg-background px-2 py-1 text-[11px] font-medium text-slate-800 hover:bg-muted whitespace-nowrap"
                        >
                            Demo Python
                        </button>

                        <template x-if="activeBlock">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <template x-if="activeBlock.language === 'html'">
                                    <button
                                        type="button"
                                        wire:click="toggleVisualizerTab"
                                        class="rounded border border-indigo-500/40 bg-indigo-500/10 px-2 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-500/20 whitespace-nowrap"
                                        x-text="$wire.visualizerTab === 'code' ? 'Live HTML Preview' : 'Source Code'"
                                    ></button>
                                </template>

                                <button
                                    type="button"
                                    x-on:click="navigator.clipboard.writeText($refs.codeTarget ? $refs.codeTarget.innerText : (activeBlock.code || '')); copied = true; setTimeout(() => copied = false, 1500)"
                                    class="rounded border border-border bg-background px-2.5 py-1 text-[11px] font-medium text-slate-800 hover:bg-muted whitespace-nowrap"
                                >
                                    <span x-show="!copied">Copy</span>
                                    <span x-show="copied" x-cloak class="text-emerald-700 font-semibold">Copied!</span>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div style="background-color: #0f172a; color: #f8fafc;" class="soc-code-surface flex-1 min-h-0 min-w-0 overflow-auto p-3">
                    <template x-if="activeBlock">
                        <div class="h-full min-w-0">
                            <template x-if="activeBlock.language === 'html' && $wire.visualizerTab === 'preview'">
                                <iframe
                                    sandbox=""
                                    :srcdoc="activeBlock.code"
                                    class="w-full h-full min-h-[220px] rounded border border-border bg-white text-slate-900"
                                ></iframe>
                            </template>
                            <template x-if="!(activeBlock.language === 'html' && $wire.visualizerTab === 'preview')">
                                <pre style="background-color: #0f172a; color: #f8fafc;" class="!m-0 max-w-full overflow-x-auto text-xs leading-relaxed rounded-md p-2"><code x-ref="codeTarget" style="color: #f8fafc;" :class="'language-' + activeBlock.language" x-text="activeBlock.code"></code></pre>
                            </template>
                        </div>
                    </template>

                    <template x-if="!activeBlock">
                        <div class="h-full flex flex-col items-center justify-center text-center text-xs text-slate-300 px-4 gap-1">
                            <span class="font-medium text-white">Belum ada blok kode terdeteksi</span>
                            <span>Klik tombol <strong class="text-white">Demo HTML</strong> atau <strong class="text-white">Demo Python</strong>, atau minta AI membuat skrip (<code style="background-color: #1e293b; color: #f8fafc;" class="px-1 rounded">```html</code>, <code style="background-color: #1e293b; color: #f8fafc;" class="px-1 rounded">```python</code>) untuk menampilkannya di panel ini.</span>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Challenge 3: Real-Time Server Polling Logs -->
            <livewire:security-log-scanner wire:key="soc-log-scanner" />
        </div>
    @endif
</div>
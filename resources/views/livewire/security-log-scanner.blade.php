<div
    @if ($isPolling) wire:poll.1500ms @endif
    x-data="{
        selectedFileName: '',
        selectedContent: '',
        isReading: false,
        isSubmitting: false,
        localError: '',
        clearSelection() {
            this.selectedFileName = '';
            this.selectedContent = '';
            this.localError = '';
            this.isReading = false;
            this.isSubmitting = false;
            if (this.$refs.fileInput) this.$refs.fileInput.value = '';
        },
        handleFileChange(event) {
            this.localError = '';
            const file = event.target.files && event.target.files[0];
            if (!file) {
                this.selectedFileName = '';
                this.selectedContent = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                this.localError = 'Ukuran file maksimal 2 MB.';
                event.target.value = '';
                return;
            }
            this.isReading = true;
            this.selectedFileName = file.name;
            const reader = new FileReader();
            reader.onload = (e) => {
                this.selectedContent = String(e.target?.result ?? '');
                this.isReading = false;
            };
            reader.onerror = () => {
                this.localError = 'Gagal membaca isi file.';
                this.isReading = false;
            };
            reader.readAsText(file);
        },
        async submitScan() {
            if (!this.selectedContent && !this.selectedFileName) return;
            this.isSubmitting = true;
            this.localError = '';
            try {
                await $wire.scanUploadedLog(this.selectedFileName, this.selectedContent);
                this.selectedFileName = '';
                this.selectedContent = '';
                if ($refs.fileInput) $refs.fileInput.value = '';
            } finally {
                this.isSubmitting = false;
            }
        }
    }"
    x-on:scanner-reset.window="clearSelection()"
    class="rounded-lg border border-border bg-card p-3.5 text-foreground shadow-sm shrink-0"
>
    <div class="flex items-center justify-between gap-2 mb-2">
        <div>
            <h3 class="text-xs font-bold uppercase tracking-wider text-foreground">SOC Async Log Scanner</h3>
            <p class="text-[11px] text-muted-foreground">Upload file (.log, .txt, .csv, .json) atau jalankan demo cepat</p>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            @if ($isPolling)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                    <span class="h-1.5 w-1.5 animate-ping rounded-full bg-amber-500"></span>
                    Polling...
                </span>
            @endif
            <button
                type="button"
                wire:click="resetScanner"
                x-on:click="clearSelection()"
                class="rounded border border-border bg-background px-2 py-1 text-[11px] font-medium text-foreground hover:bg-muted transition whitespace-nowrap"
            >
                Reset
            </button>
        </div>
    </div>

    <!-- Tombol Demo Cepat (2 Skenario) -->
    <div class="flex flex-wrap items-center gap-1.5 mb-2.5">
        <button
            type="button"
            wire:click="runQuickDemo('bruteforce')"
            wire:loading.attr="disabled"
            wire:target="runQuickDemo,scanUploadedLog,resetScanner"
            class="rounded border border-border bg-background px-2.5 py-1 text-[11px] font-medium text-foreground hover:bg-muted disabled:opacity-50 transition"
        >
            Demo 1: SSH Brute-Force
        </button>
        <button
            type="button"
            wire:click="runQuickDemo('injection')"
            wire:loading.attr="disabled"
            wire:target="runQuickDemo,scanUploadedLog,resetScanner"
            class="rounded border border-border bg-background px-2.5 py-1 text-[11px] font-medium text-foreground hover:bg-muted disabled:opacity-50 transition"
        >
            Demo 2: Web SQLi/XSS
        </button>
    </div>

    <form x-on:submit.prevent="submitScan()" class="flex items-center justify-between gap-2 mb-2">
        <div class="flex items-center gap-2 min-w-0 flex-1">
            <label
                for="soc-log-file-input"
                class="cursor-pointer shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-border bg-background hover:bg-muted text-xs font-medium text-foreground transition"
            >
                <svg class="w-3.5 h-3.5 text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                <span>Pilih File</span>
            </label>

            <input
                x-ref="fileInput"
                id="soc-log-file-input"
                type="file"
                accept=".log,.txt,.csv,.json"
                x-on:change="handleFileChange($event)"
                class="hidden"
            />

            <div class="text-xs truncate">
                <span x-show="isReading" class="text-amber-600 font-medium">Membaca file...</span>
                <span x-show="!isReading && selectedFileName" class="text-emerald-600 dark:text-emerald-400 font-medium" x-text="selectedFileName"></span>
                <span x-show="!isReading && !selectedFileName" class="text-muted-foreground">Belum ada file dipilih</span>
            </div>
        </div>

        <button
            type="submit"
            :disabled="isReading || isSubmitting || !selectedFileName"
            class="shrink-0 px-4 py-2 rounded-md bg-indigo-600 text-white text-xs font-medium hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5"
        >
            <span x-show="!isSubmitting">Scan</span>
            <span x-show="isSubmitting">Scanning...</span>
        </button>
    </form>

    <p x-show="localError" x-text="localError" class="mb-2 text-xs text-red-600"></p>
    @if ($uploadError)
        <p class="mb-2 text-xs text-red-600">{{ $uploadError }}</p>
    @endif

    @if ($activeScan)
        <div class="space-y-2 border-t border-border pt-2.5 mt-2">
            <div class="flex items-center justify-between text-[11px]">
                <span class="font-medium truncate max-w-[75%]">{{ $activeScan->filename }} — <span class="text-muted-foreground">{{ $activeScan->current_stage }}</span></span>
                <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ $activeScan->progress }}%</span>
            </div>

            <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                <div
                    class="h-full transition-all duration-500 {{ $activeScan->status === 'failed' ? 'bg-red-500' : 'bg-indigo-600' }}"
                    style="width: {{ $activeScan->progress }}%"
                ></div>
            </div>

            <div class="max-h-24 overflow-y-auto rounded-md bg-background border border-border p-2 font-mono text-[11px] text-muted-foreground space-y-0.5">
                @foreach ($activeScan->scan_logs ?? [] as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </div>

            @if ($activeScan->status === 'completed' && $activeScan->summary)
                <div class="flex items-center justify-between gap-2 rounded-md bg-muted/60 border border-border p-2 text-[11px]">
                    <span class="line-clamp-2">{{ $activeScan->summary }}</span>
                    <button
                        type="button"
                        wire:click="sendSummaryToChat({{ $activeScan->id }})"
                        class="shrink-0 rounded bg-indigo-600 px-2.5 py-1 font-semibold text-white hover:bg-indigo-700"
                    >
                        Kirim ke Chat
                    </button>
                </div>
            @endif
        </div>
    @endif
</div>
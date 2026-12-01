<?php

namespace App\Livewire;

use App\Jobs\ProcessSecurityLogScan;
use App\Models\SecurityScan;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;

class SecurityLogScanner extends Component
{
    public ?int $activeScanId = null;

    public string $uploadError = '';

    public bool $isReset = false;

    #[On('reset-scanner')]
    public function resetScanner(): void
    {
        $this->activeScanId = null;
        $this->uploadError = '';
        $this->isReset = true;
        $this->dispatch('scanner-reset');
    }

    public function runQuickDemo(string $preset = 'bruteforce'): void
    {
        $this->isReset = false;

        if ($preset === 'injection') {
            $filename = 'web_sqli_xss_demo.log';
            $content = implode("\n", [
                '2026-11-30 01:10:02 10.20.30.45 GET /search?q=1%20UNION%20SELECT%20username,password%20FROM%20users 500',
                '2026-11-30 01:10:05 10.20.30.45 POST /comment <script>alert(document.cookie)</script> 403',
                '2026-11-30 01:10:09 10.20.30.45 GET /download?file=../../../../etc/passwd 403',
                '2026-11-30 01:10:12 10.20.30.45 GET /api/login 429',
                '2026-11-30 01:10:15 192.168.1.10 GET /healthz 200',
            ]);
        } else {
            $filename = 'ssh_bruteforce_demo.log';
            $content = implode("\n", [
                'Nov 30 01:05:01 soc-gateway sshd[1021]: Failed password for invalid user admin from 203.0.113.44 port 51234 ssh2',
                'Nov 30 01:05:03 soc-gateway sshd[1022]: Failed password for invalid user root from 203.0.113.44 port 51238 ssh2',
                'Nov 30 01:05:05 soc-gateway sshd[1023]: pam_unix(sshd:auth): authentication failure; logname= uid=0 euid=0 tty=ssh ruser= rhost=203.0.113.44',
                'Nov 30 01:05:08 203.0.113.44 POST /wp-login.php 401',
                'Nov 30 01:05:11 203.0.113.44 GET /admin 403',
            ]);
        }

        $this->scanUploadedLog($filename, $content);
    }

    public function scanUploadedLog(string $filename, string $content): void
    {
        $this->uploadError = '';
        $this->isReset = false;

        $cleanName = basename(trim($filename)) ?: 'uploaded.log';
        $ext = strtolower(pathinfo($cleanName, PATHINFO_EXTENSION));
        $allowedExt = ['log', 'txt', 'csv', 'json'];

        if (! in_array($ext, $allowedExt, true)) {
            $this->uploadError = 'Format file harus .log, .txt, .csv, atau .json.';

            return;
        }

        if (strlen($content) > 2 * 1024 * 1024) {
            $this->uploadError = 'Ukuran file maksimal 2 MB.';

            return;
        }

        $safeSlug = Str::slug(pathinfo($cleanName, PATHINFO_FILENAME)) ?: 'scan-log';
        $storagePath = 'soc-scans/'.now()->format('Ymd_His').'_'.$safeSlug.'.'.$ext;

        Storage::disk('local')->put($storagePath, $content);

        $scan = SecurityScan::create([
            'user_id' => Auth::id(),
            'filename' => $cleanName,
            'storage_path' => $storagePath,
            'status' => 'queued',
            'progress' => 5,
            'current_stage' => 'Menjadwalkan background job...',
            'scan_logs' => ['['.now()->format('H:i:s')."] File {$cleanName} diterima server."],
        ]);

        $this->activeScanId = $scan->id;

        ProcessSecurityLogScan::dispatch($scan->id);
    }

    public function sendSummaryToChat(int $scanId): void
    {
        $scan = SecurityScan::where('user_id', Auth::id())->findOrFail($scanId);

        if ($scan->summary) {
            $prompt = "Analisis temuan pemindaian log berikut dan berikan rekomendasi mitigasi SOC:\n\n".$scan->summary;
            $this->dispatch('fill-prompt-from-scan', prompt: $prompt);
        }
    }

    public function render(): View
    {
        if ($this->isReset) {
            $activeScan = null;
        } else {
            $activeScan = $this->activeScanId
                ? SecurityScan::where('user_id', Auth::id())->find($this->activeScanId)
                : SecurityScan::where('user_id', Auth::id())->latest('id')->first();
        }

        $isPolling = $activeScan && in_array($activeScan->status, ['queued', 'scanning'], true);

        return view('livewire.security-log-scanner', [
            'activeScan' => $activeScan,
            'isPolling' => $isPolling,
        ]);
    }
}

<?php

namespace App\Jobs;

use App\Models\SecurityScan;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessSecurityLogScan implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $scanId) {}

    public function handle(): void
    {
        $scan = SecurityScan::find($this->scanId);
        if (! $scan) {
            return;
        }

        $appendLog = function (int $progress, string $stage, string $message, string $status = 'scanning') use ($scan): void {
            $logs = $scan->scan_logs ?? [];
            $logs[] = '['.now()->format('H:i:s').'] '.$message;

            $scan->update([
                'status' => $status,
                'progress' => $progress,
                'current_stage' => $stage,
                'scan_logs' => $logs,
            ]);
        };

        try {
            $appendLog(15, 'Inisialisasi SOC Scanner', "Memulai analisis file: {$scan->filename}");
            sleep(1);

            $content = Storage::disk('local')->get($scan->storage_path) ?? '';
            $lines = array_values(array_filter(
                preg_split('/\r\n|\r|\n/', trim($content)) ?: [],
                fn ($line) => trim((string) $line) !== ''
            ));
            $totalLines = count($lines);

            $appendLog(45, 'Parsing Baris Log', "Membaca {$totalLines} baris log dari penyimpanan...");
            sleep(1);

            $failedAuth = 0;
            $suspiciousHttp = 0;
            $injectionPatterns = 0;

            foreach ($lines as $line) {
                $lineStr = (string) $line;
                if (stripos($lineStr, 'Failed password') !== false || stripos($lineStr, 'authentication failure') !== false) {
                    $failedAuth++;
                }
                if (preg_match('/\s(401|403|429|500)\s/', $lineStr)) {
                    $suspiciousHttp++;
                }
                if (preg_match('/(union\s+select|or\s+1=1|<script>|\/etc\/passwd)/i', $lineStr)) {
                    $injectionPatterns++;
                }
            }

            $appendLog(80, 'Korelasi Threat Signature', "Terdeteksi: {$failedAuth} auth failure, {$suspiciousHttp} status HTTP anomali, {$injectionPatterns} pola eksploitasi.");
            sleep(1);

            $summary = "Hasil Scan `{$scan->filename}` ({$totalLines} baris): {$failedAuth} indikasi brute-force/failed login, {$suspiciousHttp} status HTTP anomali (401/403/429/500), dan {$injectionPatterns} pola injeksi (SQLi/XSS/LFI).";

            $scan->update(['summary' => $summary]);
            $appendLog(100, 'Pemindaian Selesai', 'Audit selesai. Siap dikirim ke SOC Analyst AI.', 'completed');
        } catch (\Throwable $e) {
            $appendLog($scan->progress, 'Gagal Memindai', 'Error: '.$e->getMessage(), 'failed');
        }
    }
}

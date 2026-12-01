<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SenopatiService
{
    public function chat(array $messages): string
    {
        $response = Http::withToken(config('services.senopati.api_key'))
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout((int) (config('services.senopati.timeout') ?: 120))
            ->post(rtrim((string) config('services.senopati.base_url'), '/').'/chat/completions', [
                'model' => config('services.senopati.model'),
                'messages' => $messages,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('LLM request failed: HTTP '.$response->status().' - '.$response->body());
        }

        return (string) data_get($response->json(), 'choices.0.message.content', '');
    }

    /**
     * @return Generator<int, string>
     */
    public function chatStream(array $messages): Generator
    {
        $response = Http::withToken(config('services.senopati.api_key'))
            ->accept('text/event-stream')
            ->withOptions([
                'stream' => true,
                'read_timeout' => 120,
            ])
            ->connectTimeout(10)
            ->timeout((int) (config('services.senopati.timeout') ?: 120))
            ->post(rtrim((string) config('services.senopati.base_url'), '/').'/chat/completions', [
                'model' => config('services.senopati.model'),
                'messages' => $messages,
                'max_tokens' => 4096,
                'stream' => true,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('LLM stream failed: HTTP '.$response->status().' - '.$response->body());
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        while (! $body->eof()) {
            $data = $body->read(1024);
            if ($data === '') {
                continue;
            }

            $buffer .= $data;
            $lines = preg_split("/\r\n|\n|\r/", $buffer);
            $buffer = array_pop($lines) ?? '';

            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || ! str_starts_with($line, 'data:')) {
                    continue;
                }

                $payload = trim(substr($line, 5));
                if ($payload === '' || $payload === '[DONE]') {
                    continue;
                }

                $decoded = json_decode($payload, true);
                if (! is_array($decoded)) {
                    continue;
                }

                $delta = data_get($decoded, 'choices.0.delta.content');
                if (is_string($delta) && $delta !== '') {
                    yield $delta;
                }
            }
        }
    }
}

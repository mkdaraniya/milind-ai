<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class OllamaService
{
    protected Client $client;
    protected string $base;
    protected ?string $model;
    protected bool $debug;

    public function __construct()
    {
        $this->base = config('services.ollama.endpoint', env('OLLAMA_ENDPOINT', 'http://127.0.0.1:11434'));
        $this->model = config('services.ollama.model', env('OLLAMA_MODEL', 'mistral'));
        $this->debug = config('services.ollama.debug', env('OLLAMA_DEBUG', true));

        $this->client = new Client([
            'base_uri' => rtrim($this->base, '/') . '/',
            'timeout' => 600,
        ]);

        Log::info('OllamaService __construct', [
            'base' => $this->base,
            'model' => $this->model,
            'debug' => $this->debug,
            'started_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * Chat (messages array) — returns decoded JSON OR ['ndjson' => [...objects...]] for streaming responses.
     */
    public function chat(array $messages, array $opts = []): array
    {
        $payload = array_merge([
            'model' => $this->model,
            'messages' => $messages,
            // If you want to avoid streaming from Ollama, set 'stream' => false in $opts when calling
        ], $opts);

        $startedAt = now()->toDateTimeString();
        $start = microtime(true);

        if ($this->debug) {
            Log::info('OllamaService.chat - request', [
                'started_at' => $startedAt,
                'model' => $this->model,
                'payload' => $this->shortenPayload($payload),
            ]);
        }

        try {
            $resp = $this->client->post('api/chat', [
                'json' => $payload,
            ]);

            $status = $resp->getStatusCode();
            $bodyStr = (string) $resp->getBody();

            $durationMs = round((microtime(true) - $start) * 1000, 2);

            Log::info('OllamaService.chat - raw response', [
                'status' => $status,
                'duration_ms' => $durationMs,
                'started_at' => $startedAt,
                'body_preview' => $this->preview($bodyStr, 2000),
            ]);

            // Try normal JSON decode first
            $body = json_decode($bodyStr, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($body)) {
                return $body;
            }

            // If json_decode failed, try NDJSON parsing (newline-delimited JSON)
            $nd = $this->parseNdjson($bodyStr);
            if (!empty($nd)) {
                Log::info('OllamaService.chat - parsed ndjson chunks', [
                    'chunks' => count($nd),
                    'started_at' => $startedAt,
                ]);
                return ['ndjson' => $nd];
            }

            // Last fallback: return raw string as text in 'raw' key
            return ['raw' => $bodyStr];
        } catch (RequestException $e) {
            $durationMs = round((microtime(true) - $start) * 1000, 2);
            $resp = $e->getResponse();
            $status = $resp ? $resp->getStatusCode() : null;
            $bodyStr = $resp ? (string) $resp->getBody() : null;

            Log::error('OllamaService.chat - RequestException', [
                'message' => $e->getMessage(),
                'status' => $status,
                'duration_ms' => $durationMs,
                'started_at' => $startedAt,
                'response_preview' => $this->preview($bodyStr, 2000),
            ]);

            return ['error' => $e->getMessage(), 'response_preview' => $this->preview($bodyStr, 2000)];
        } catch (\Throwable $e) {
            $durationMs = round((microtime(true) - $start) * 1000, 2);
            Log::error('OllamaService.chat - Exception', [
                'message' => $e->getMessage(),
                'duration_ms' => $durationMs,
                'started_at' => $startedAt,
            ]);
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Try to extract assistant text content from common shapes, including ndjson streaming outputs.
     */
    public function extractText(array $resp): string
    {
        // If already extracted text before fallback
        if (isset($resp['text'])) {
            return trim($resp['text']);
        }

        // Standard Ollama JSON structure
        if (isset($resp['message']['content'])) {
            $content = trim($resp['message']['content']);
            // Remove trailing semicolons for safe DB execution
            $content = rtrim($content, "; \t\n\r\0\x0B");
            return $content;
        }

        // Fallback: search for JSON blocks inside message
        $flat = json_encode($resp);
        if (preg_match('/SELECT\s.+FROM\s.+/i', $flat, $matches)) {
            $sql = trim($matches[0]);
            $sql = rtrim($sql, "; \t\n\r\0\x0B");
            return $sql;
        }

        // fallback to raw text if nothing found
        return is_string($resp) ? trim($resp) : '';
    }


    /**
     * Small helper to preview long strings safely (trim to $len chars).
     */
    private function preview(?string $s, int $len = 1000): ?string
    {
        if ($s === null) return null;
        $s = (string) $s;
        if (mb_strlen($s) <= $len) return $s;
        return mb_substr($s, 0, $len) . '... [truncated]';
    }

    /**
     * Shorten payload for logging.
     */
    private function shortenPayload(array $payload, int $maxChars = 1000): array
    {
        $copy = $payload;

        if (isset($copy['messages']) && is_array($copy['messages'])) {
            $copy['messages'] = array_map(function ($m) use ($maxChars) {
                return [
                    'role' => $m['role'] ?? null,
                    'content_preview' => $this->preview($m['content'] ?? '', $maxChars),
                ];
            }, $copy['messages']);
        }

        if (isset($copy['prompt'])) {
            $copy['prompt_preview'] = $this->preview((string) $copy['prompt'], $maxChars);
            unset($copy['prompt']);
        }

        return $copy;
    }

    /**
     * Open a streaming chat connection to Ollama and return the response body stream.
     * Caller should read from the returned Psr\Http\Message\StreamInterface.
     */
    public function streamChat(array $messages, array $opts = [])
    {
        $payload = array_merge([
            'model' => $this->model,
            'messages' => $messages,
        ], $opts);

        Log::info('OllamaService.streamChat - request', [
            'started_at' => now()->toDateTimeString(),
            'payload_preview' => $this->shortenPayload($payload),
        ]);

        // Use infinite timeout while streaming (controller handles cancellation)
        $resp = $this->client->post('api/chat', [
            'json' => $payload,
            'stream' => true,
            'timeout' => 0,
        ]);

        return $resp->getBody(); // Psr\Http\Message\StreamInterface
    }

    /**
     * Parse newline-delimited JSON (NDJSON) into an array of decoded objects,
     * and also return assembled assistant-text parts extracted from message.content.
     *
     * Returns: [
     *   'objects' => [...decoded objects...],
     *   'assembled' => 'concatenated assistant message content (string)',
     *   'finished' => bool (true if stream indicated done)
     * ]
     */
    public function parseNdjson(string $bodyStr): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $bodyStr);
        $objects = [];
        $assembledParts = [];
        $finished = false;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            // Try to decode the line
            $decoded = json_decode($line, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $objects[] = $decoded;

                // If this object contains assistant fragments, collect them
                if (isset($decoded['message']['content'])) {
                    $assembledParts[] = $decoded['message']['content'];
                } elseif (isset($decoded['choices'][0]['message']['content'])) {
                    $assembledParts[] = $decoded['choices'][0]['message']['content'];
                } elseif (isset($decoded['output']) && is_array($decoded['output'])) {
                    $assembledParts[] = implode("\n", Arr::flatten($decoded['output']));
                }

                // Stop if model signals done
                if (!empty($decoded['done']) || !empty($decoded['done_reason'])) {
                    $finished = true;
                    // don't break immediately — there might be useful content in this object already captured
                    break;
                }
                continue;
            }

            // Some NDJSON fragments may be partial JSON; attempt to trim control chars and decode again
            $clean = trim($line, "\0\x0B\x1F");
            $decoded2 = json_decode($clean, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded2)) {
                $objects[] = $decoded2;
                if (isset($decoded2['message']['content'])) {
                    $assembledParts[] = $decoded2['message']['content'];
                } elseif (isset($decoded2['choices'][0]['message']['content'])) {
                    $assembledParts[] = $decoded2['choices'][0]['message']['content'];
                } elseif (isset($decoded2['output']) && is_array($decoded2['output'])) {
                    $assembledParts[] = implode("\n", Arr::flatten($decoded2['output']));
                }
                if (!empty($decoded2['done']) || !empty($decoded2['done_reason'])) {
                    $finished = true;
                    break;
                }
                continue;
            }

            // If cannot decode, we ignore the line but keep a preview in debug
            if ($this->debug) {
                Log::debug('OllamaService.parseNdjson - skipped undecodable line', [
                    'preview' => $this->preview($line, 200),
                ]);
            }
        }

        return [
            'objects' => $objects,
            'assembled' => implode('', $assembledParts),
            'finished' => $finished,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\AiDatabaseService;
use App\Services\OllamaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiController extends Controller
{
    protected OllamaService $ollama;
    protected AiDatabaseService $dbService;
    protected bool $useDb = false;

    public function __construct(OllamaService $ollama, AiDatabaseService $dbService)
    {
        $this->ollama = $ollama;
        $this->dbService = $dbService;
    }

    /**
     * Show the AI interface and history (NEWEST first).
     */
    public function index(Request $request)
    {
        $history = $request->session()->get('ai_history', []);

        // Normalize and ensure html fields exist
        $history = array_map(function ($item) {
            $item['answer'] = $item['answer'] ?? '';
            $item['explanation'] = $item['explanation'] ?? null;
            $item['code'] = $item['code'] ?? null;
            $item['timestamp'] = $item['timestamp'] ?? now()->toDateTimeString();

            $item['answer_html'] = $item['answer_html'] ?? nl2br(e($item['answer']));
            $item['explanation_html'] = $item['explanation_html'] ?? ($item['explanation'] ? nl2br(e($item['explanation'])) : null);
            $item['code_html'] = $item['code_html'] ?? ($item['code'] ? $this->formatCodeBlock($item['code']) : null);

            return $item;
        }, $history);

        // Sort newest first
        usort($history, function ($a, $b) {
            return strtotime($b['timestamp']) <=> strtotime($a['timestamp']);
        });

        return view('ai.index', ['history' => $history]);
    }

    /**
     * Non-streaming fallback endpoint (keeps previous behavior).
     */
    public function ask(Request $request)
    {
        $request->validate(['question' => 'required|string|max:2000']);
        $question = $request->input('question');

        $system = [
            'role' => 'system',
            'content' => "You are Milind AI, a helpful assistant. Provide clear, concise, and accurate responses. Format your response as JSON with these keys: 'answer' (main response), 'explanation' (optional brief clarification), 'code' (optional code with language specified in triple backticks)."
        ];

        $user = [
            'role' => 'user',
            'content' => $question
        ];

        try {
            $resp = $this->ollama->chat([$system, $user], ['stream' => false]);
            $rawText = $this->ollama->extractText($resp);
        } catch (\Throwable $e) {
            Log::error('Ollama call failed: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(['success' => false, 'message' => 'AI service error: ' . $e->getMessage()], 500);
        }

        // Try to extract JSON, fallback to plain text
        $json = $this->extractJsonFromText($rawText);

        $answerText = $json['answer'] ?? $rawText;
        $explanationText = $json['explanation'] ?? null;
        $codeText = $json['code'] ?? null;

        // Ensure we have some content
        if (empty($answerText) && empty($rawText)) {
            $answerText = "I apologize, but I couldn't generate a response. Please try again.";
        }

        $chat = [
            'id' => (string) Str::uuid(),
            'question' => $question,
            'answer' => $answerText,
            'answer_html' => nl2br(e($answerText)),
            'explanation' => $explanationText,
            'explanation_html' => $explanationText ? nl2br(e($explanationText)) : null,
            'code' => $codeText,
            'code_html' => $codeText ? $this->formatCodeBlock($codeText) : null,
            'timestamp' => now()->toDateTimeString(),
        ];

        // Save newest-first
        $history = $request->session()->get('ai_history', []);
        array_unshift($history, $chat);
        $history = array_slice($history, 0, 200);
        $request->session()->put('ai_history', $history);

        return response()->json(['success' => true, 'chat' => $chat]);
    }

    /**
     * Streaming endpoint: returns NDJSON chunks to client as they arrive.
     * Enhanced DB-mode with better SQL generation and result processing.
     */
    public function streamAsk(Request $request)
    {
        $request->validate(['question' => 'required|string|max:2000']);
        $question = trim($request->input('question'));

        // Read DB-mode from session (persist across requests)
        $dbMode = (bool)$request->session()->get('ai_db_mode', false);

        // Toggle DB mode commands
        if (strcasecmp($question, '/db:on') === 0) {
            $request->session()->put('ai_db_mode', true);
            Log::info('DB mode enabled by user', ['ip' => $request->ip()]);
            return response()->json(['success' => true, 'message' => 'Database mode enabled']);
        }
        if (strcasecmp($question, '/db:off') === 0) {
            $request->session()->put('ai_db_mode', false);
            Log::info('DB mode disabled by user', ['ip' => $request->ip()]);
            return response()->json(['success' => true, 'message' => 'Database mode disabled']);
        }

        // Enhanced DB mode with better SQL generation
        if ($dbMode) {
            if ($this->isDatabaseRelatedQuery($question)) {
                try {
                    return $this->handleDatabaseQuery($request, $question);
                } catch (\Throwable $e) {
                    Log::error('Database query handling failed', ['message' => $e->getMessage(), 'exception' => $e]);
                    return response()->json(['success' => false, 'message' => 'Database query error: ' . $e->getMessage()], 500);
                }
            }
        }

        // Otherwise → normal streaming (existing code unchanged)
        $system = [
            'role' => 'system',
            'content' => "You are Milind AI, a helpful and intelligent assistant. Provide clear, accurate, and helpful responses to user questions. Be conversational and friendly while maintaining professionalism."
        ];

        $user = [
            'role' => 'user',
            'content' => $question
        ];

        try {
            $bodyStream = $this->ollama->streamChat([$system, $user], ['stream' => true]);
        } catch (\Throwable $e) {
            Log::error('streamAsk - ollama stream failed: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(['success' => false, 'message' => 'AI service error: ' . $e->getMessage()], 500);
        }

        $response = new StreamedResponse(function () use ($bodyStream, $request, $question) {
            // Disable output buffering for real-time streaming
            if (ob_get_level()) {
                while (ob_get_level()) ob_end_flush();
            }

            // Send headers to prevent buffering
            echo '';
            flush();

            $assembled = '';
            $fullResponse = '';

            try {
                while (!$bodyStream->eof()) {
                    $chunk = $bodyStream->read(1024);
                    if ($chunk === '' || $chunk === null) {
                        usleep(50000); // 50ms
                        continue;
                    }

                    // Accumulate for final parsing
                    $assembled .= $chunk;

                    // Try to parse NDJSON lines from chunk
                    $lines = explode("\n", $chunk);
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;

                        $decoded = json_decode($line, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            // Extract content from Ollama response
                            if (isset($decoded['message']['content'])) {
                                $content = $decoded['message']['content'];
                                $fullResponse .= $content;

                                // Send to client in our expected format
                                echo json_encode(['answer' => $content]) . "\n";
                                flush();
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::error('streamAsk - streaming read error: ' . $e->getMessage(), ['exception' => $e]);
                echo json_encode(['error' => 'Streaming error occurred']) . "\n";
                flush();
            }

            // After streaming is complete, save to session
            if (!empty($fullResponse)) {
                $chat = [
                    'id' => (string) Str::uuid(),
                    'question' => $question,
                    'answer' => $fullResponse,
                    'answer_html' => $this->processTextContent($fullResponse),
                    'explanation' => null,
                    'explanation_html' => null,
                    'code' => null,
                    'code_html' => null,
                    'timestamp' => now()->toDateTimeString(),
                ];

                // Save newest-first
                $history = $request->session()->get('ai_history', []);
                array_unshift($history, $chat);
                $history = array_slice($history, 0, 200);
                $request->session()->put('ai_history', $history);
            }

            // Signal completion
            echo json_encode(['done' => true]) . "\n";
            flush();
        });

        $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
        $response->headers->set('X-Accel-Buffering', 'no'); // nginx: disable buffering

        return $response;
    }

    /**
     * Enhanced database query handler with better SQL generation and result processing
     */
    private function handleDatabaseQuery(Request $request, string $question)
    {
        $schema = $this->dbService->getSchema();
        Log::info('DB mode request received', [
            'ip' => $request->ip(),
            'question_preview' => \Illuminate\Support\Str::limit($question, 200),
            'tables_count' => count($schema)
        ]);

        // Enhanced system prompt with better instructions for natural language to SQL conversion
        $systemPrompt = $this->buildEnhancedSqlSystemPrompt($schema);

        $system = [
            'role' => 'system',
            'content' => $systemPrompt
        ];

        $user = [
            'role' => 'user',
            'content' => $question
        ];

        // Generate SQL using AI
        $resp = $this->ollama->chat([$system, $user], ['stream' => false]);
        $rawSql = trim($this->ollama->extractText($resp));

        // Clean up SQL response - remove any markdown or explanations
        $rawSql = $this->cleanSqlResponse($rawSql);

        // Safety check: must be read-only
        if (!$this->isReadOnlyQuery($rawSql)) {
            Log::warning('Blocked non-read-only query', [
                'question' => $question,
                'sql' => $rawSql
            ]);

            return response()->json([
                'success' => false,
                'answer' => "Sorry, I can only show you information. Making changes is not allowed.",
                'sql' => null,
                'results' => []
            ]);
        }

        Log::info('Generated SQL query', ['sql' => $rawSql, 'original_question' => $question]);

        // Execute the query
        $results = $this->dbService->runQuery($rawSql);

        // Process and enhance results with readable information
        $processedResults = $this->processQueryResults($results);
        // Prepare a JSON payload for AI summarization
        $summaryPrompt = [
            [
                'role' => 'system',
                'content' => "You are Milind AI. Summarize database query results into a concise, human-friendly answer. Avoid listing raw IDs. Provide useful context if possible."
            ],
            [
                'role' => 'user',
                'content' => "Question: {$question}\nQuery Results (JSON): " . json_encode($processedResults)
            ]
        ];


        // Call AI to generate a natural answer
        try {
            $summaryResp = $this->ollama->chat($summaryPrompt, ['stream' => false]);
            $readableAnswer = trim($this->ollama->extractText($summaryResp));

            // Fallback to built-in generator if AI fails
            if (empty($readableAnswer)) {
                $readableAnswer = $this->generateHumanReadableResponse($question, $processedResults, $results);
            }
        } catch (\Throwable $e) {
            Log::error('AI summarization failed: ' . $e->getMessage());
            $readableAnswer = $this->generateHumanReadableResponse($question, $processedResults, $results);
        }

        // Save chat entry for history
        $chat = [
            'id' => (string) Str::uuid(),
            'question' => $question,
            'answer' => $readableAnswer,
            'answer_html' => nl2br(e($readableAnswer)),
            'explanation' => null,
            'explanation_html' => null,
            'code' => $rawSql,
            'code_html' => $this->formatCodeBlock($rawSql),
            'timestamp' => now()->toDateTimeString(),
        ];

        $history = $request->session()->get('ai_history', []);
        array_unshift($history, $chat);
        $history = array_slice($history, 0, 200);
        $request->session()->put('ai_history', $history);

        return response()->json([
            'success' => true,
            'sql' => $rawSql,
            'results' => $processedResults,
            'answer' => $readableAnswer
        ]);
    }

    private function buildEnhancedSqlSystemPrompt(array $schema): string
    {
        $schemaDescription = "Database Schema:\n";
        foreach ($schema as $table => $columns) {
            $schemaDescription .= "Table: {$table}\n";
            $schemaDescription .= "Columns: " . implode(', ', $columns) . "\n\n";
        }

        return "You are Milind AI, an expert SQL generator.

            {$schemaDescription}

            RULES:
            1. Generate **ONLY valid SQL SELECT statements**.
            2. DO NOT include any explanation, text, or commentary. Do not use backticks, markdown, or quotes outside SQL syntax.
            3. Only use table and column names from the schema provided.
            4. Use proper JOINs where needed:
            - assigned_driver_id → drivers.id
            - assigned_truck_id → vehicles.id
            - assigned_trailer_id → vehicles.id
            - route_id → routes.id
            5. Use LIKE for partial matches on text fields.
            6. Always select meaningful fields (driver name, vehicle plate, load description, route origin/destination).

            Examples:
            - 'driver working on load 123' →
            SELECT d.name FROM drivers d
            JOIN loads l ON d.id = l.assigned_driver_id
            WHERE l.id = 123;

            - 'truck assigned to load 456' →
            SELECT v.plate_number FROM vehicles v
            JOIN loads l ON v.id = l.assigned_truck_id
            WHERE l.id = 456;

            - 'heaviest load per driver' →
            SELECT d.name, MAX(l.weight_kg) AS max_weight
            FROM drivers d
            JOIN loads l ON d.id = l.assigned_driver_id
            GROUP BY d.id
            ORDER BY max_weight DESC;

            IMPORTANT:
            - Return only the SQL query, nothing else. No text, no explanations.
            - No INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, or other operations.
            ";
    }


    /**
     * Check if query is database-related based on keywords
     */
    private function isDatabaseRelatedQuery(string $question): bool
    {
        $question = strtolower(trim($question));

        // Database entity keywords
        $dbKeywords = [
            'driver',
            'drivers',
            'load',
            'loads',
            'vehicle',
            'vehicles',
            'truck',
            'trucks',
            'route',
            'routes',
            'delivery',
            'deliveries',
            'shipment',
            'shipments'
        ];

        // Database action phrases
        $dbActionPhrases = [
            'show me',
            'list all',
            'find all',
            'which driver',
            'which vehicle',
            'which truck',
            'which load',
            'who is assigned',
            'what truck',
            'what vehicle',
            'what driver',
            'assigned to',
            'working on',
            'handling',
            'status of'
        ];

        // Check for database action phrases
        foreach ($dbActionPhrases as $phrase) {
            if (strpos($question, $phrase) !== false) {
                return true;
            }
        }

        // Check for database entity keywords
        foreach ($dbKeywords as $keyword) {
            if (strpos($question, $keyword) !== false) {
                return true;
            }
        }

        // Check for ID patterns (load 123, driver 456, etc.)
        if (preg_match('/\b(load|driver|vehicle|truck|route)\s+\d+\b/', $question)) {
            return true;
        }

        // Check for count queries
        if (preg_match('/\b(how many|count|total)\s+(drivers?|loads?|vehicles?|trucks?|routes?)\b/', $question)) {
            return true;
        }

        return false;
    }

    /**
     * Check if question contains database-specific keywords
     */
    private function containsSpecificDatabaseKeywords(string $question): bool
    {
        $question = strtolower($question);

        // Specific database-related keywords that indicate data queries
        $dbKeywords = [
            'driver',
            'drivers',
            'load',
            'loads',
            'vehicle',
            'vehicles',
            'truck',
            'trucks',
            'route',
            'routes',
            'delivery',
            'deliveries',
            'shipment',
            'shipments',
            'assigned',
            'working on',
            'handling',
            'plate number',
            'vehicle id',
            'driver id',
            'load id',
            'route id',
            'show me all',
            'list all',
            'find all',
            'which driver',
            'which vehicle',
            'which truck',
            'which load',
            'who is assigned',
            'what truck',
            'what vehicle',
            'what driver'
        ];

        // Action words that typically indicate database queries
        $actionWords = [
            'show me',
            'list',
            'find',
            'search',
            'get',
            'fetch',
            'which',
            'who is',
            'what is the status',
            'how many',
            'count',
            'total',
            'all drivers',
            'all loads',
            'all vehicles'
        ];

        // Check for database keywords
        foreach ($dbKeywords as $keyword) {
            if (strpos($question, $keyword) !== false) {
                return true;
            }
        }

        // Check for action words combined with potential data terms
        foreach ($actionWords as $action) {
            if (strpos($question, $action) !== false) {
                // If action word is found, check if it's followed by data-related terms
                $dataTerms = ['driver', 'load', 'vehicle', 'truck', 'route', 'delivery', 'shipment'];
                foreach ($dataTerms as $term) {
                    if (strpos($question, $term) !== false) {
                        return true;
                    }
                }
            }
        }

        // Check for ID patterns (load 123, driver 456, etc.)
        if (preg_match('/\b(load|driver|vehicle|truck|route)\s+\d+\b/', $question)) {
            return true;
        }

        // Check for status queries
        if (preg_match('/status\s+of\s+(load|driver|vehicle|truck|route)/', $question)) {
            return true;
        }

        return false;
    }

    /**
     * Validate that the SQL query is read-only (SELECT only)
     */
    private function isReadOnlyQuery(string $sql): bool
    {
        $sql = trim(strtoupper($sql));

        // Remove comments
        $sql = preg_replace('/--.*$/m', '', $sql);
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);

        // Check if it starts with SELECT
        if (!preg_match('/^SELECT\s/i', $sql)) {
            return false;
        }

        // Check for dangerous keywords
        $dangerousKeywords = [
            'INSERT',
            'UPDATE',
            'DELETE',
            'DROP',
            'CREATE',
            'ALTER',
            'TRUNCATE',
            'REPLACE',
            'MERGE',
            'CALL',
            'EXEC',
            'EXECUTE',
            'GRANT',
            'REVOKE',
            'COMMIT',
            'ROLLBACK',
            'SAVEPOINT'
        ];

        foreach ($dangerousKeywords as $keyword) {
            if (preg_match('/\b' . $keyword . '\b/i', $sql)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Clean SQL response from AI to remove markdown and explanations
     */
    private function cleanSqlResponse(string $rawSql): string
    {
        // Remove markdown code blocks
        $rawSql = preg_replace('/```(?:sql)?\s*\n?/', '', $rawSql);
        $rawSql = preg_replace('/```\s*$/', '', $rawSql);

        // Remove common prefixes
        $rawSql = preg_replace('/^(Here\'s the SQL query:|SQL:|Query:)\s*/i', '', $rawSql);

        // Split by lines and get only the SQL part
        $lines = explode("\n", $rawSql);
        $sqlLines = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Skip explanatory lines
            if (preg_match('/^(This query|The query|Explanation|Note:)/i', $line)) {
                break;
            }

            $sqlLines[] = $line;
        }

        return trim(implode(' ', $sqlLines));
    }

    /**
     * Process query results to add readable names for IDs
     */
    private function processQueryResults($results)
    {
        if (!is_array($results) || empty($results)) {
            return $results;
        }

        $processedResults = [];

        foreach ($results as $row) {
            $processedRow = $row;

            // Add driver information
            if (isset($row['driver_id'])) {
                $driver = DB::table('drivers')->where('id', $row['driver_id'])->first();
                $processedRow['driver_name'] = $driver?->name ?? 'Unknown Driver';
                $processedRow['driver_status'] = $driver?->status ?? 'Unknown';
            }

            // Add vehicle information
            if (isset($row['vehicle_id'])) {
                $vehicle = DB::table('vehicles')->where('id', $row['vehicle_id'])->first();
                $processedRow['vehicle_plate'] = $vehicle?->plate_number ?? 'Unknown Vehicle';
                $processedRow['vehicle_model'] = $vehicle?->model ?? 'Unknown Model';
            }

            // Add load information
            if (isset($row['load_id'])) {
                $load = DB::table('loads')->where('id', $row['load_id'])->first();
                $processedRow['load_description'] = $load?->description ?? 'Unknown Load';
                $processedRow['load_status'] = $load?->status ?? 'Unknown Status';
            }

            // Add route information
            if (isset($row['route_id'])) {
                $route = DB::table('routes')->where('id', $row['route_id'])->first();
                $processedRow['route_info'] = $route ? "{$route->origin} → {$route->destination}" : 'Unknown Route';
            }

            $processedResults[] = $processedRow;
        }

        return $processedResults;
    }

    /**
     * Generate human-readable response from query results
     */
    private function generateHumanReadableResponse(string $question, $processedResults, $originalResults): string
    {
        if (is_string($originalResults)) {
            return $originalResults;
        }

        if (!is_array($processedResults) || empty($processedResults)) {
            return "No results found for your query.";
        }

        $response = "";
        $resultCount = count($processedResults);

        // Determine response type based on question content
        if (stripos($question, 'driver') !== false && stripos($question, 'load') !== false) {
            // Driver-load queries
            if (isset($processedResults[0]['driver_name']) || isset($processedResults[0]['name'])) {
                $driverName = $processedResults[0]['driver_name'] ?? $processedResults[0]['name'] ?? 'Unknown Driver';
                $response = "Driver found: {$driverName}";

                if (isset($processedResults[0]['load_description'])) {
                    $response .= " (working on load: {$processedResults[0]['load_description']})";
                }
            }
        } elseif (stripos($question, 'truck') !== false || stripos($question, 'vehicle') !== false) {
            // Vehicle queries
            if (isset($processedResults[0]['vehicle_plate']) || isset($processedResults[0]['plate_number'])) {
                $plate = $processedResults[0]['vehicle_plate'] ?? $processedResults[0]['plate_number'] ?? 'Unknown Vehicle';
                $response = "Vehicle found: {$plate}";

                if (isset($processedResults[0]['vehicle_model'])) {
                    $response .= " (Model: {$processedResults[0]['vehicle_model']})";
                }
            }
        } elseif (stripos($question, 'load') !== false) {
            // Load queries
            if (isset($processedResults[0]['load_description']) || isset($processedResults[0]['description'])) {
                $loadDesc = $processedResults[0]['load_description'] ?? $processedResults[0]['description'] ?? 'Unknown Load';
                $response = "Load found: {$loadDesc}";

                if (isset($processedResults[0]['load_status'])) {
                    $response .= " (Status: {$processedResults[0]['load_status']})";
                }
            }
        }

        // Fallback to generic response
        if (empty($response)) {
            if ($resultCount === 1) {
                $response = "Found 1 result:\n";
            } else {
                $response = "Found {$resultCount} results:\n";
            }

            foreach ($processedResults as $index => $row) {
                if ($index >= 5) { // Limit to first 5 results
                    $response .= "\n... and " . ($resultCount - 5) . " more results.";
                    break;
                }

                $rowDesc = [];
                foreach ($row as $key => $value) {
                    if (in_array($key, ['name', 'driver_name', 'vehicle_plate', 'plate_number', 'load_description', 'description'])) {
                        $rowDesc[] = "{$key}: {$value}";
                    }
                }

                if (!empty($rowDesc)) {
                    $response .= "\n" . ($index + 1) . ". " . implode(', ', $rowDesc);
                }
            }
        }

        return $response ?: json_encode($processedResults, JSON_PRETTY_PRINT);
    }

    /**
     * Clear history server-side (POST)
     */
    public function clearHistory(Request $request)
    {
        $request->session()->forget('ai_history');
        return response()->json(['success' => true]);
    }

    /**
     * Try to find a JSON object containing expected keys (answer/explanation/code).
     * Returns decoded array or null.
     */
    private function extractJsonFromText(string $text): ?array
    {
        if (trim($text) === '') {
            return null;
        }

        // Remove common prefixes/suffixes that might interfere
        $text = trim($text);

        // Try to find JSON blocks
        if (preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $text, $matches)) {
            foreach ($matches[0] as $candidate) {
                $decoded = json_decode($candidate, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    // Prefer candidates with 'answer' key
                    if (array_key_exists('answer', $decoded)) {
                        return $decoded;
                    }
                }
            }

            // Return first valid JSON if no 'answer' key found
            foreach ($matches[0] as $candidate) {
                $decoded = json_decode($candidate, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        // Try fenced JSON blocks
        if (preg_match('/```json\s*([^`]+)```/i', $text, $matches)) {
            $decoded = json_decode(trim($matches[1]), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        // Try the entire text as JSON
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        // Look for JSON-like structures and attempt repair
        if (preg_match('/\{.*"answer".*\}/', $text, $matches)) {
            $candidate = $matches[0];
            $decoded = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Convert fenced code blocks into <pre><code class="language-..."> ... </code></pre>
     */
    private function formatCodeBlock(string $text): string
    {
        return preg_replace_callback('/```(\w+)?\n?([^`]+)```/m', function ($matches) {
            $language = $matches[1] ?: 'text';
            $code = htmlspecialchars(trim($matches[2]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return "<pre><code class=\"language-{$language}\">{$code}</code></pre>";
        }, $text);
    }

    /**
     * Convert plain text / light-markdown into safe HTML.
     *
     * - Supports fenced code blocks: ```lang\ncode\n```
     * - Supports inline `code`
     * - Linkifies http(s) urls
     * - Preserves paragraphs and line breaks
     *
     * @param  string  $text
     * @return string  HTML-safe content
     */
    protected function processTextContent(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // 1) Extract fenced code blocks (```lang\n...\n```) and replace with placeholders
        $codeBlocks = [];
        $placeholderPrefix = '___CODEBLOCK_';
        $i = 0;

        $text = preg_replace_callback(
            '/```([\w\-+]*)\r?\n([\s\S]*?)\r?\n```/m',
            function ($matches) use (&$codeBlocks, $placeholderPrefix, &$i) {
                $lang = trim($matches[1] ?? '');
                $code = $matches[2] ?? '';
                $key = $placeholderPrefix . ($i++);
                // store raw code and lang; we'll escape when restoring
                $codeBlocks[$key] = [
                    'lang' => $lang,
                    'code' => $code,
                ];
                return $key;
            },
            $text
        );

        // 2) Handle inline code `like this`
        // Temporarily replace with placeholders too so escaping won't destroy them
        $inlineBlocks = [];
        $inlinePrefix = '___INLINECODE_';
        $j = 0;

        $text = preg_replace_callback(
            '/`([^`\r\n]+)`/',
            function ($m) use (&$inlineBlocks, $inlinePrefix, &$j) {
                $key = $inlinePrefix . ($j++);
                $inlineBlocks[$key] = $m[1];
                return $key;
            },
            $text
        );

        // 3) Escape the remaining text to prevent XSS
        $text = e($text); // Laravel helper, same as htmlspecialchars(..., ENT_QUOTES, 'UTF-8')

        // 4) Linkify URLs (http/https). Do this after escaping so anchors are safe.
        $text = preg_replace_callback(
            '#(https?://[^\s<]+)#i',
            function ($m) {
                $url = e($m[1]);
                // target + rel for safety
                return "<a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\">{$url}</a>";
            },
            $text
        );

        // 5) Restore inline code placeholders (escaped inside <code>)
        foreach ($inlineBlocks as $key => $raw) {
            $escaped = e($raw);
            $text = str_replace($key, "<code>{$escaped}</code>", $text);
        }

        // 6) Convert paragraphs: split by two or more newlines -> <p>...</p>
        //    and convert single newlines to <br>.
        // We operate on encoded text (so no untrusted HTML).
        $paragraphs = preg_split('/\r?\n\r?\n+/', $text);
        $htmlParts = [];
        foreach ($paragraphs as $p) {
            // Trim and convert single newlines to <br>
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            // Convert remaining single newlines to <br>
            $p = nl2br($p, false);
            $htmlParts[] = "<p>{$p}</p>";
        }
        $text = implode("\n\n", $htmlParts);

        // 7) Restore fenced code blocks (escape code contents safely)
        foreach ($codeBlocks as $key => $info) {
            $lang = $info['lang'] ? 'language-' . e($info['lang']) : '';
            $codeEscaped = e($info['code']);
            // Use <pre><code class="language-xxx">...</code></pre> for syntax highlighters
            $replacement = "<pre><code class=\"{$lang}\">{$codeEscaped}</code></pre>";
            $text = str_replace(e($key), $replacement, $text); // note: placeholders were escaped earlier
            // in some cases placeholder may be unescaped; try plain replace too
            $text = str_replace($key, $replacement, $text);
        }

        return $text;
    }
}

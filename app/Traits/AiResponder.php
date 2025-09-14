<?php

namespace App\Traits;

use Illuminate\Support\Facades\DB;

trait AiResponder
{
    /**
     * Main entry for AI conversation.
     *
     * @param string $input
     * @param bool $useDb
     * @return string
     */
    public function respondToUser(string $input, bool $useDb = true): string
    {
        $normalized = strtolower(trim($input));

        // Handle small talk first
        if ($this->isSmallTalk($normalized)) {
            return $this->smallTalkResponse($normalized);
        }

        // Handle DB queries if allowed
        if ($useDb) {
            $dbResponse = $this->handleDatabaseQuery($normalized);
            if ($dbResponse) {
                return $dbResponse;
            }
        }

        // Default fallback
        return "I'm not sure how to answer that yet.";
    }

    /**
     * Detect small-talk.
     */
    protected function isSmallTalk(string $input): bool
    {
        return in_array($input, ['hi', 'hello', 'hey', 'good morning', 'good evening']);
    }

    /**
     * Return small-talk responses.
     */
    protected function smallTalkResponse(string $input): string
    {
        return match ($input) {
            'hi', 'hello', 'hey' => "Hello! How can I help you today?",
            'good morning'       => "Good morning! ☀️",
            'good evening'       => "Good evening! 🌙",
            default              => "Hi there!"
        };
    }

    /**
     * Handle natural language DB queries.
     */
    protected function handleDatabaseQuery(string $input): ?string
    {
        // Example: "which driver is driving load 1234"
        if (preg_match('/driver.*load\s+(\d+)/', $input, $matches)) {
            $loadId = $matches[1] ?? null;
            if ($loadId) {
                $driver = DB::table('loads')
                    ->join('drivers', 'loads.driver_id', '=', 'drivers.id')
                    ->where('loads.id', $loadId)
                    ->select('drivers.name')
                    ->first();

                if ($driver) {
                    return "Driver for load {$loadId} is {$driver->name}.";
                } else {
                    return "No driver found for load {$loadId}.";
                }
            }
        }

        // Add more patterns here later
        return null;
    }
}

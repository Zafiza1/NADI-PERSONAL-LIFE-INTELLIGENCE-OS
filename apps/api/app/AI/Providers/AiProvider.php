<?php

namespace App\AI\Providers;

use App\AI\AiReply;
use App\AI\AiUnavailable;

interface AiProvider
{
    public function name(): string;

    public function model(): string;

    public function isConfigured(): bool;

    /**
     * @param  list<array{role: string, content: string, tool_calls?: list<array>, tool_call_id?: string, tool_name?: string}>  $messages
     * @param  list<array{name: string, description: string, parameters: array}>  $tools
     * @param  array|null  $schema  JSON schema the answer must follow
     *
     * @throws AiUnavailable
     */
    public function chat(array $messages, array $tools = [], ?array $schema = null): AiReply;
}

<?php

namespace App\AI\Providers;

use App\AI\AiReply;

/** Any endpoint speaking the OpenAI-compatible chat completions format. */
final class ExternalProvider implements AiProvider
{
    use SendsRequests;

    public function name(): string
    {
        return 'Penyedia eksternal';
    }

    public function model(): string
    {
        return (string) config('nadi.ai.external.model');
    }

    public function isConfigured(): bool
    {
        return config('nadi.ai.external.url') && config('nadi.ai.external.key') && $this->model() !== '';
    }

    public function chat(array $messages, array $tools = [], ?array $schema = null): AiReply
    {
        $body = ['model' => $this->model(), 'messages' => array_map(function ($m) {
            $out = ['role' => $m['role'], 'content' => $m['content']];
            if (isset($m['tool_calls'])) {
                $out['tool_calls'] = array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function',
                    'function' => ['name' => $c['name'], 'arguments' => json_encode((object) $c['arguments'])]], $m['tool_calls']);
            }

            return isset($m['tool_call_id']) ? $out + ['tool_call_id' => $m['tool_call_id']] : $out;
        }, $messages)];
        if ($tools) {
            $body['tools'] = $this->functions($tools);
        }
        if ($schema) {
            $body['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'answer', 'schema' => $schema]];
        }
        $message = $this->send(rtrim(config('nadi.ai.external.url'), '/').'/chat/completions', $body, config('nadi.ai.external.key'))['choices'][0]['message'] ?? [];

        return new AiReply(trim((string) ($message['content'] ?? '')), array_map(fn ($c) => [
            'id' => (string) ($c['id'] ?? str()->uuid()), 'name' => (string) ($c['function']['name'] ?? ''),
            'arguments' => (array) json_decode($c['function']['arguments'] ?? '{}', true),
        ], $message['tool_calls'] ?? []));
    }
}

<?php

namespace App\AI\Providers;

use App\AI\AiReply;

final class OllamaProvider implements AiProvider
{
    use SendsRequests;

    public function name(): string
    {
        return 'Ollama';
    }

    public function model(): string
    {
        return (string) config('nadi.ai.ollama.model');
    }

    public function isConfigured(): bool
    {
        return (bool) config('nadi.ai.ollama.url') && $this->model() !== '';
    }

    public function chat(array $messages, array $tools = [], ?array $schema = null): AiReply
    {
        $body = [
            'model' => $this->model(), 'stream' => false, 'options' => ['temperature' => 0.2, 'num_ctx' => 8192],
            'messages' => array_map(function ($m) {
                $out = ['role' => $m['role'], 'content' => $m['content']];
                if (isset($m['tool_calls'])) {
                    $out['tool_calls'] = array_map(fn ($c) => ['function' => ['name' => $c['name'], 'arguments' => (object) $c['arguments']]], $m['tool_calls']);
                }

                return isset($m['tool_name']) ? $out + ['tool_name' => $m['tool_name']] : $out;
            }, $messages),
        ];
        if ($tools) {
            $body['tools'] = $this->functions($tools);
        }
        if ($schema) {
            $body['format'] = $schema;
        }
        $message = $this->send(rtrim(config('nadi.ai.ollama.url'), '/').'/api/chat', $body)['message'] ?? [];

        return new AiReply(trim((string) ($message['content'] ?? '')), array_map(fn ($c) => [
            'id' => (string) str()->uuid(), 'name' => (string) ($c['function']['name'] ?? ''), 'arguments' => (array) ($c['function']['arguments'] ?? []),
        ], $message['tool_calls'] ?? []));
    }
}

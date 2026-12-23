<?php

namespace App\AI;

final class AiReply
{
    /** @param list<array{id: string, name: string, arguments: array}> $toolCalls */
    public function __construct(public readonly string $content, public readonly array $toolCalls = []) {}
}

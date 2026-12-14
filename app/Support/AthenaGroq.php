<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class AthenaGroq
{
    public const MODEL = 'openai/gpt-oss-20b';
    public const TOOL = 'query_cbed';

    private const API = 'https://api.groq.com/openai/v1';

    public function inferenceConfigurationError(): ?string
    {
        $error = $this->connectionConfigurationError();
        if ($error !== null) {
            return $error;
        }

        return config('services.athena.free_plan_confirmed') === true ? null
            : 'Confirm the key’s organization is on the Groq Free Plan, then set GROQ_FREE_PLAN_CONFIRMED=true on the server.';
    }

    public function modelAvailable(): bool
    {
        $response = $this->client()->get($this->baseUrl().'/models')->throw();

        return collect($response->json('data'))->contains(fn ($model) => ($model['id'] ?? null) === self::MODEL
            && ($model['active'] ?? true) !== false);
    }

    public function route(AthenaPrompt $prompt, array $questions, array $previous = [], bool $requireTool = false): array
    {
        if (($error = $this->inferenceConfigurationError()) !== null) {
            throw new UnexpectedValueException($error);
        }

        $response = $this->client()->post($this->baseUrl().'/chat/completions', [
            'model' => config('services.athena.model'),
            'messages' => $prompt->messages($questions, $previous),
            'service_tier' => 'on_demand',
            'reasoning_effort' => 'low',
            'reasoning_format' => 'hidden',
            'tools' => [[
                'type' => 'function',
                'function' => [
                    'name' => self::TOOL,
                    'description' => 'Read live CBED data through Laravel using only the modules and filters in the system instructions.',
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'queries' => [
                                'type' => 'array', 'maxItems' => 3,
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'properties' => ['module' => ['type' => 'string'], 'filters' => ['type' => 'object']],
                                    'required' => ['module', 'filters'],
                                ],
                            ],
                            'clarification' => [
                                'type' => 'string',
                                'enum' => ['subject', 'measure', 'scope', 'unsupported'],
                                'description' => 'Use with an empty query list only when a data request cannot be resolved.',
                            ],
                        ],
                        'required' => ['queries'],
                    ],
                ],
            ]],
            'tool_choice' => $requireTool ? ['type' => 'function', 'function' => ['name' => self::TOOL]] : 'auto',
            'parallel_tool_calls' => false,
            'temperature' => 0,
            'max_completion_tokens' => 650,
        ])->throw();
        $calls = $response->json('choices.0.message.tool_calls', []);
        $finish = $response->json('choices.0.finish_reason');
        if ($calls !== [] || $finish === 'tool_calls' || $requireTool) {
            if ($finish !== 'tool_calls' || ! is_array($calls) || ! array_is_list($calls) || count($calls) !== 1
                || data_get($calls, '0.type') !== 'function' || data_get($calls, '0.function.name') !== self::TOOL) {
                throw new UnexpectedValueException('Invalid Groq function call.');
            }
            $arguments = data_get($calls, '0.function.arguments');
            $plan = is_string($arguments) ? json_decode($arguments, true) : null;
            if (! is_array($plan) || array_diff(array_keys($plan), ['queries', 'clarification'])
                || ! is_array($plan['queries'] ?? null) || ! array_is_list($plan['queries']) || count($plan['queries']) > 3
                || ($plan['queries'] === [] && ! in_array($plan['clarification'] ?? null, ['subject', 'measure', 'scope', 'unsupported'], true))
                || ($plan['queries'] !== [] && array_key_exists('clarification', $plan))) {
                throw new UnexpectedValueException('Invalid Groq function arguments.');
            }

            return $plan;
        }

        $answer = $response->json('choices.0.message.content');
        if ($finish !== 'stop' || ! is_string($answer) || trim($answer) === '' || mb_strlen($answer) > 1400) {
            throw new UnexpectedValueException('Invalid Groq reply.');
        }

        return ['queries' => [], 'answer' => trim($answer)];
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.athena.base_url'), '/');
    }

    private function client(): PendingRequest
    {
        if (($error = $this->connectionConfigurationError()) !== null) {
            throw new UnexpectedValueException($error);
        }

        $client = Http::acceptJson()->withToken((string) config('services.athena.api_key'))
            ->withoutRedirecting()->connectTimeout(5)->timeout(15);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $client->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        return $client;
    }

    private function connectionConfigurationError(): ?string
    {
        return match (true) {
            $this->baseUrl() !== self::API => 'Set ATHENA_BASE_URL to https://api.groq.com/openai/v1.',
            config('services.athena.model') !== self::MODEL => 'Set ATHENA_MODEL to openai/gpt-oss-20b.',
            ! str_starts_with((string) config('services.athena.api_key'), 'gsk_') => 'Set ATHENA_API_KEY to a Groq API key.',
            default => null,
        };
    }
}

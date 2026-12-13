<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use function Laravel\Ai\agent;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Le banc d'essai : la même question posée à plusieurs modèles.
Artisan::command('bench {question} {--models=deepseek/deepseek-v4.1-flash-1017,qwen/qwen3.7-flash,openai/gpt-6-luna,google/gemini-4-hydrogen} {--raw}', function (string $question, string $models, bool $raw) {
    $prices = Http::get('https://openrouter.ai/api/v1/models')
        ->collect('data')
        ->keyBy('id');

    $rows = [];
    foreach (explode(',', $models) as $model) {
        $start = microtime(true);
        $stream = agent(instructions: 'Réponds en français.')
            ->stream($question, provider: 'openrouter', model: $model);

        foreach ($stream as $event) {
            if ($raw && in_array($event->type(), ['reasoning_delta', 'text_delta', 'stream_end'])) {
                $this->line(json_encode(Arr::only($event->toArray(), ['type', 'delta', 'usage']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            }
        }

        $this->line("<info>{$model}</info> : " . Str::limit(str_replace("\n", ' ', $stream->text), 200));

        $price = $prices[$model]['pricing'];
        $cost = $stream->usage->inputTokens * $price['prompt'] + $stream->usage->outputTokens * $price['completion'];

        $rows[] = [
            $model,
            number_format(microtime(true) - $start, 1, ',', ' ') . ' s',
            $stream->usage->inputTokens,
            $stream->usage->outputTokens,
            $stream->usage->reasoningTokens ?? 0,
            number_format($cost, 6, ',', '') . ' $',
        ];
    }

    $this->table(['Modèle', 'Durée', 'Jetons entrés', 'Jetons sortis', 'dont réflexion', 'Coût'], $rows);
})->purpose('Pose la même question à plusieurs modèles et compare durée, jetons et coût');

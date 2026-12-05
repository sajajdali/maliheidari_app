<?php

namespace App\Services\AI;

use App\Domain\Billing\Models\Setting;

class AiManager
{
    /**
     * Resolve active AI client. All live AI analysis connects to OpenAI.
     * Falls back cleanly to StubAiClient only when provider is 'stub' or no API key is configured.
     *
     * @param  'food'|'inbody'  $task
     */
    public function client(string $task = 'food'): AiClientInterface
    {
        $provider = (string) (Setting::getValue('ai.provider') ?: config('services.ai.driver', 'openai'));
        $dbKey = (string) (Setting::getValue('ai.api_key') ?? '');
        $apiKey = $dbKey !== '' ? $dbKey : (string) config('services.ai.api_key', '');
        $baseUrl = (string) (Setting::getValue('ai.base_url') ?: config('services.ai.base_url', 'https://api.openai.com/v1'));

        $model = $task === 'inbody'
            ? (string) (Setting::getValue('ai.model_inbody') ?: config('services.ai.model_inbody', 'gpt-4.1-mini'))
            : (string) (Setting::getValue('ai.model_food') ?: config('services.ai.model_food', 'gpt-4.1-mini'));

        // Prefer live OpenAI whenever a key is present, unless the operator explicitly chose stub.
        $useOpenAi = trim($apiKey) !== '' && $provider !== 'stub';
        if ($useOpenAi) {
            return new OpenAiClient(trim($apiKey), $model, $baseUrl, AiSocksProxy::proxyUrl());
        }

        return new StubAiClient($model);
    }
}

<?php

namespace App\Services\AI;

interface AiClientInterface
{
    /**
     * @param  array{title:string, raw_input:?string, image_path:?string, remaining_kcal:int, meal_name:string}  $payload
     * @return array{title:string, is_estimate:bool, recommendation:string, items:array<int,array<string,mixed>>, tokens_in:int, cached_tokens_in:int, tokens_out:int, model_used:string, raw:array<string,mixed>}
     */
    public function analyzeFood(array $payload): array;

    /**
     * @param  array{image_path:string, hint_weight:?float, hint_height:?int, hint_gender:?string}  $payload
     * @return array{device_model:string, name_on_sheet:?string, scan_date:string, values:array<string,mixed>, confidence:array<string,float>, tokens_in:int, cached_tokens_in:int, tokens_out:int, model_used:string, raw:array<string,mixed>}
     */
    public function extractInBody(array $payload): array;

    public function providerName(): string;

    public function modelName(): string;

    public function isSimulated(): bool;
}

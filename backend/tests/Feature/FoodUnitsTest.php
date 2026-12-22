<?php

use App\Domain\Logging\Services\FoodAnalyzerService;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([PermissionsAndRolesSeeder::class, CoreCatalogSeeder::class]);
});

it('converts rice in cups to tablespoons and sangak in spatulas to palms', function () {
    $svc = app(FoodAnalyzerService::class);
    $out = $svc->normalizeUnits([
        ['name' => 'برنج', 'amount' => 1, 'unit' => 'لیوان', 'grams' => 150],
        ['name' => 'نان سنگک', 'amount' => 1, 'unit' => 'کفگیر', 'grams' => 60],
        ['name' => 'سیب', 'amount' => 1, 'unit' => 'عدد', 'grams' => 150],
    ], 'برنج و نان سنگک و سیب');

    expect($out[0]['unit'])->toBe('قاشق غذاخوری')->and($out[0]['amount'])->toEqual(6.0)
        ->and($out[1]['unit'])->toBe('کف دست')->and($out[1]['amount'])->toEqual(2.0)
        ->and($out[2]['unit'])->toBe('عدد');
});

it('keeps a unit the client typed', function () {
    $out = app(FoodAnalyzerService::class)->normalizeUnits(
        [['name' => 'برنج', 'amount' => 1, 'unit' => 'لیوان', 'grams' => 150]],
        'یک لیوان برنج خوردم',
    );
    expect($out[0]['unit'])->toBe('لیوان');
});

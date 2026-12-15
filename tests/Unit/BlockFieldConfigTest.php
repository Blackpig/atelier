<?php

use BlackpigCreatif\Atelier\Forms\Components\BlockManager;
use BlackpigCreatif\Atelier\Support\BlockFieldConfig;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use Filament\Forms\Components\TextInput;

it('keeps allowlisted methods with plain values', function (): void {
    expect(BlockFieldConfig::sanitise([
        'title' => ['placeholder' => 'Title', 'maxLength' => 60, 'required' => false],
        'layout' => ['options' => ['a' => 'A', 'b' => ['nested' => 'B']]],
    ]))->toBe([
        'title' => ['placeholder' => 'Title', 'maxLength' => 60, 'required' => false],
        'layout' => ['options' => ['a' => 'A', 'b' => ['nested' => 'B']]],
    ]);
});

it('refuses methods outside the allowlist and values that are not plain', function (): void {
    expect(BlockFieldConfig::sanitise([
        'images' => [
            'disk' => 'local',
            'directory' => '../',
            'acceptedFileTypes' => ['application/x-php'],
            'visibility' => 'public',
            'afterStateUpdated' => 'x',
            'default' => fn (): string => 'x',
            'options' => ['a' => new stdClass],
        ],
        'title' => 'not an array',
    ]))->toBe([]);
});

it('lets the app extend the allowlist but never with storage methods', function (): void {
    config()->set('atelier.configurable_methods', ['prefix', 'disk', 'directory']);

    expect(BlockFieldConfig::configurableMethods())->toContain('prefix')
        ->not->toContain('disk')
        ->not->toContain('directory')
        ->and(BlockFieldConfig::sanitise(['url' => ['prefix' => 'https://', 'disk' => 'local']]))
        ->toBe(['url' => ['prefix' => 'https://']]);
});

it('sees methods a localised field forwards to its clones', function (): void {
    $field = TextInput::make('title')->localised();

    expect(method_exists($field, 'placeholder'))->toBeFalse()
        ->and(BlockFieldConfig::supportsMethod($field, 'placeholder'))->toBeTrue()
        ->and(BlockFieldConfig::supportsMethod($field, 'visible'))->toBeTrue()
        ->and(BlockFieldConfig::supportsMethod($field, 'noSuchMethod'))->toBeFalse()
        ->and(BlockFieldConfig::supportsMethod(TextInput::make('plain'), 'noSuchMethod'))->toBeFalse();
});

it('hands the modal only sanitised per-resource configuration', function (): void {
    $manager = BlockManager::make('blocks')
        ->configureBlock(PlainBlock::class, [
            'title' => ['placeholder' => 'Title', 'disk' => 'local'],
            'images' => ['directory' => '../'],
        ])
        ->configureBlock(PlainBlock::class, fn (array $schema): array => $schema);

    expect($manager->getFieldConfigurations())->toBe([
        PlainBlock::class => ['title' => ['placeholder' => 'Title']],
    ]);
});

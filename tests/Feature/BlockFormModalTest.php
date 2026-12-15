<?php

use BlackpigCreatif\Atelier\Blocks\HeroBlock;
use BlackpigCreatif\Atelier\Livewire\BlockFormModal;
use BlackpigCreatif\Atelier\Plugins\InternalLinkPlugin;
use BlackpigCreatif\Atelier\Support\BlockFieldConfig;
use BlackpigCreatif\Atelier\Tests\Fixtures\LocalisedBlock;
use BlackpigCreatif\Atelier\Tests\Fixtures\OtherBlock;
use BlackpigCreatif\Truchement\Filament\LocalisedSwitcher;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    Repeater::fake();
    BlockFieldConfig::clear();
});

function modal(array $fieldConfigurations = [], array $blockClasses = [LocalisedBlock::class, HeroBlock::class]): Testable
{
    return Livewire::test(BlockFormModal::class, [
        'componentStatePath' => 'data.blocks',
        'blockClasses' => $blockClasses,
        'fieldConfigurations' => $fieldConfigurations,
    ]);
}

function modalField(Testable $modal, string $key): mixed
{
    return $modal->instance()->form->getFlatFields(withHidden: true)[$key] ?? null;
}

it('opens a block in the marked shape and dispatches marked data on save', function (): void {
    $uuid = (string) Str::uuid();

    modal()
        ->call('open', 'data.blocks', LocalisedBlock::class, $uuid, [
            'title' => ['_t' => ['en' => 'Hello', 'fr' => 'Bonjour', 'nl' => 'Hallo']],
            'content' => ['_t' => ['en' => '<p>Hi</p>']],
            'ctas' => [['url' => '/x', 'label' => ['_t' => ['en' => 'Go', 'nl' => 'Ga']]]],
            'is_published' => true,
            '_revision' => 2,
        ])
        ->assertSet('isOpen', true)
        ->assertSet('blockData.title._t.fr', 'Bonjour')
        ->assertSet('blockData.ctas.0.label._t.nl', 'Ga')
        ->set('blockData.title._t.fr', 'Salut')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('isOpen', false)
        ->assertDispatched('block-form-saved', fn (string $name, array $params): bool => $params['uuid'] === $uuid
            && $params['type'] === LocalisedBlock::class
            && $params['componentStatePath'] === 'data.blocks'
            && $params['data']['title']['_t']['fr'] === 'Salut'
            && $params['data']['title']['_t']['nl'] === 'Hallo'
            && $params['data']['ctas'][0]['url'] === '/x'
            && $params['data']['ctas'][0]['label']['_t']['nl'] === 'Ga'
            && ! array_key_exists('_revision', $params['data']));
});

it('accepts the bare locale maps and plain values of Atelier 2 data', function (): void {
    modal()
        ->call('open', 'data.blocks', LocalisedBlock::class, null, [
            'title' => ['en' => 'Hi', 'fr' => 'Salut'],
            'ctas' => [['url' => '/x', 'label' => 'Go']],
        ])
        ->assertSet('blockData.title._t.fr', 'Salut')
        ->assertSet('blockData.ctas.0.label._t.en', 'Go');
});

it('opens and saves the in-package hero block with its localised call to action repeater', function (): void {
    modal()
        ->call('open', 'data.blocks', HeroBlock::class, null, [
            'headline' => ['_t' => ['en' => 'Hi', 'fr' => 'Salut', 'nl' => 'Hoi']],
            'ctas' => [['url' => '/x', 'style' => 'primary', 'label' => ['_t' => ['en' => 'Go', 'nl' => 'Ga']]]],
        ])
        ->assertSet('blockData.headline._t.nl', 'Hoi')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('block-form-saved', fn (string $name, array $params): bool => Str::isUuid($params['uuid']));
});

it('requires a localised field in the default locale only', function (): void {
    modal()
        ->call('open', 'data.blocks', LocalisedBlock::class, null, ['title' => ['_t' => ['fr' => 'Seulement FR']]])
        ->call('save')
        ->assertHasErrors(['blockData.title._t.en' => 'required'])
        ->assertNotDispatched('block-form-saved');
});

it('refuses a block type the manager does not offer', function (string $type): void {
    modal()
        ->call('open', 'data.blocks', $type, null, [])
        ->assertSet('isOpen', false)
        ->assertSet('blockType', null)
        ->assertNotified();
})->with([
    'a block outside this manager' => OtherBlock::class,
    'a class that is not a block' => stdClass::class,
    'a missing class' => 'App\\Blocks\\Missing',
]);

it('refuses a malformed uuid', function (): void {
    modal()
        ->call('open', 'data.blocks', LocalisedBlock::class, 'not-a-uuid', [])
        ->assertSet('isOpen', false)
        ->assertNotified();
});

it('ignores an open event meant for another block manager', function (): void {
    modal()
        ->call('open', ['componentStatePath' => 'data.other', 'blockType' => LocalisedBlock::class, 'uuid' => null, 'data' => []])
        ->assertSet('isOpen', false)
        ->assertSet('blockType', null);
});

it('locks the properties the browser must not change', function (string $property, mixed $value): void {
    expect(fn () => modal()->set($property, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'blockType' => ['blockType', OtherBlock::class],
    'uuid' => ['uuid', '6f1c1c2e-8f7a-4d2b-9f50-6b7f9b1a0c11'],
    'componentStatePath' => ['componentStatePath', 'data.other'],
    'blockClasses' => ['blockClasses', [OtherBlock::class]],
    'fieldConfigurations' => ['fieldConfigurations', [LocalisedBlock::class => ['images' => ['disk' => 'local']]]],
]);

it('ignores field configurations sent with the open event', function (): void {
    $modal = modal()->call('open', [
        'componentStatePath' => 'data.blocks',
        'blockType' => LocalisedBlock::class,
        'uuid' => null,
        'data' => [],
        'fieldConfigurations' => ['images' => ['acceptedFileTypes' => ['application/x-php']]],
    ]);

    expect(modalField($modal, 'images')->getAcceptedFileTypes())->not->toContain('application/x-php');
});

it('applies allowlisted per-resource configuration and refuses storage settings', function (): void {
    $modal = modal([LocalisedBlock::class => [
        'images' => ['maxFiles' => 2, 'acceptedFileTypes' => ['application/x-php'], 'disk' => 'forged', 'directory' => '../'],
    ]])->call('open', 'data.blocks', LocalisedBlock::class, null, []);

    $images = modalField($modal, 'images');

    expect($images->getMaxFiles())->toBe(2)
        ->and($images->getAcceptedFileTypes())->not->toContain('application/x-php')
        ->and($images->getDiskName())->not->toBe('forged')
        ->and($images->getDirectory())->not->toBe('../');
});

it('applies configuration to every locale of a localised field', function (): void {
    $modal = modal([LocalisedBlock::class => ['title' => ['placeholder' => 'Your title', 'maxLength' => 40]]])
        ->call('open', 'data.blocks', LocalisedBlock::class, null, []);

    foreach (['en', 'fr', 'nl'] as $locale) {
        expect(modalField($modal, "title._t.{$locale}")->getPlaceholder())->toBe('Your title')
            ->and(modalField($modal, "title._t.{$locale}")->getMaxLength())->toBe(40);
    }
});

it('applies global BlockConfigurator configuration to localised fields', function (): void {
    BlockFieldConfig::register(LocalisedBlock::class, 'title', ['hint' => 'Global help']);

    $modal = modal()->call('open', 'data.blocks', LocalisedBlock::class, null, []);

    expect(modalField($modal, 'title._t.fr')->getHint())->toBe('Global help');
});

it('finds and edits localised fields by name in the schema helpers', function (): void {
    $names = fn (array $schema): array => array_map(fn ($component): string => $component->getName(), $schema);

    $flat = [TextInput::make('headline')->localised(), TextInput::make('subheadline')->localised()];

    expect($names(BlockFieldConfig::insertAfter($flat, 'headline', [TextInput::make('kicker')->localised()])))
        ->toBe(['headline', 'kicker', 'subheadline'])
        ->and($names(BlockFieldConfig::removeFields($flat, 'subheadline')))->toBe(['headline'])
        ->and(BlockFieldConfig::insertAfter($flat, 'headline', [])[0])->toBeInstanceOf(LocalisedSwitcher::class);
});

it('attaches the internal link plugin to every locale of a localised rich editor', function (): void {
    $editor = RichEditor::make('content')->localised();

    (new ReflectionMethod(BlockFormModal::class, 'attachInternalLinksToRichEditors'))
        ->invoke(new BlockFormModal, [$editor], fn (): array => []);

    $plugins = new ReflectionProperty(RichEditor::class, 'plugins');

    foreach ($editor->getClones() as $clone) {
        expect($plugins->getValue($clone))->toHaveCount(1)
            ->and($plugins->getValue($clone)[0])->toBeInstanceOf(InternalLinkPlugin::class);
    }
});

it('previews an offered block with its own defaults', function (): void {
    modal()
        ->call('openPreview', ['componentStatePath' => 'data.blocks', 'blockType' => LocalisedBlock::class, 'data' => [
            'title' => ['_t' => ['en' => 'Preview title']],
        ]])
        ->assertSet('isPreview', true)
        ->assertSet('previewHtml', fn (string $html): bool => str_contains($html, '<h2>Preview title</h2>')
            && str_contains($html, '<p>Preview default</p>'));
});

it('refuses to preview a block the manager does not offer', function (): void {
    modal()
        ->call('openPreview', ['componentStatePath' => 'data.blocks', 'blockType' => OtherBlock::class, 'data' => []])
        ->assertSet('isOpen', false)
        ->assertSet('previewHtml', null)
        ->assertNotified();
});

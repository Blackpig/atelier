<?php

use BlackpigCreatif\Atelier\Blocks\HeroBlock;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use BlackpigCreatif\Truchement\Filament\LocalisedSwitcher;
use BlackpigCreatif\Truchement\Localised;
use Filament\Forms\Components\TextInput;

function blockWith(array $data, ?string $locale = null): PlainBlock
{
    $block = (new PlainBlock)->fill($data);

    return $locale === null ? $block : $block->setLocale($locale);
}

it('reads the current locale and falls back through the default locale', function (): void {
    $block = blockWith(['title' => Localised::make(['en' => 'Hello', 'nl' => 'Hallo'])]);

    app()->setLocale('nl');
    expect($block->getTranslated('title'))->toBe('Hallo');

    app()->setLocale('fr');
    expect($block->getTranslated('title'))->toBe('Hello');
});

it('falls back to the default locale rather than the first stored key', function (): void {
    $block = blockWith(['title' => Localised::make(['nl' => 'Hallo', 'en' => 'Hello'])], 'fr');

    expect($block->getTranslated('title'))->toBe('Hello');
});

it('prefers the block locale and an explicit locale over the app locale', function (): void {
    $block = blockWith(['title' => Localised::make(['en' => 'Hello', 'fr' => 'Bonjour', 'nl' => 'Hallo'])], 'fr');
    app()->setLocale('nl');

    expect($block->getTranslated('title'))->toBe('Bonjour')
        ->and($block->getTranslated('title', 'nl'))->toBe('Hallo');
});

it('returns plain values as they are', function (): void {
    $block = blockWith(['columns' => 3, 'caption' => 'Plain', 'images' => [['original' => 'a.jpg'], ['original' => 'b.jpg']]]);

    expect($block->getTranslated('columns'))->toBe(3)
        ->and($block->getTranslated('caption'))->toBe('Plain')
        ->and($block->getTranslated('images'))->toHaveCount(2)
        ->and($block->getTranslated('missing'))->toBeNull();
});

it('accepts marked values and bare locale maps, which preview data still produces', function (): void {
    $block = blockWith([
        'marked' => ['_t' => ['en' => 'M-en', 'fr' => 'M-fr']],
        'bare' => ['en' => 'B-en', 'fr' => 'B-fr'],
    ], 'fr');

    expect($block->getTranslated('marked'))->toBe('M-fr')
        ->and($block->getTranslated('bare'))->toBe('B-fr');
});

it('lists every translation of a field', function (): void {
    $block = blockWith(['title' => Localised::make(['fr' => 'Salut', 'en' => 'Hi']), 'plain' => 'x', 'bare' => ['en' => 'a']]);

    expect($block->getTranslations('title'))->toBe(['en' => 'Hi', 'fr' => 'Salut'])
        ->and($block->getTranslations('bare'))->toBe(['en' => 'a'])
        ->and($block->getTranslations('plain'))->toBe([])
        ->and($block->getTranslations('missing'))->toBe([]);
});

it('ignores the deprecated translatable field list', function (): void {
    expect(PlainBlock::getTranslatableFields())->toBe([]);
});

it('resolves call to action labels in every stored shape', function (): void {
    $block = (new HeroBlock)->setLocale('fr');
    $label = fn (mixed $value, ?string $locale = null): string => $block->getCallToActionLabel(['label' => $value], $locale);

    expect($label(Localised::make(['en' => 'Go', 'fr' => 'Aller'])))->toBe('Aller')
        ->and($label(['_t' => ['en' => 'Go']]))->toBe('Go')
        ->and($label('Plain'))->toBe('Plain')
        ->and($label(Localised::make(['en' => 'Go', 'nl' => 'Ga']), 'nl'))->toBe('Ga')
        ->and($block->getCallToActionLabel([]))->toBe('');
});

it('labels repeater items from marked, bare and plain state without failing', function (mixed $state, string $expected): void {
    app()->setLocale('fr');

    $label = (new ReflectionMethod(HeroBlock::class, 'getRepeaterItemLabel'))->invoke(null, $state);

    expect($label)->toBe($expected);
})->with([
    'marked' => [['label' => ['_t' => ['en' => 'Go', 'fr' => 'Aller']]], 'Aller'],
    'marked, current locale missing' => [['label' => ['_t' => ['en' => 'Go']]], 'Go'],
    'bare locale map' => [['label' => ['en' => 'Go']], 'Go'],
    'plain' => [['label' => 'Plain'], 'Plain'],
    'empty' => [['label' => ['_t' => []]], 'Call to Action'],
    'no label' => [['url' => '/x'], 'Call to Action'],
    'no state' => [null, 'Call to Action'],
]);

it('localises the call to action label in container mode and leaves the other fields alone', function (): void {
    $children = collect(HeroBlock::getCallToActionsField()->getDefaultChildComponents())
        ->keyBy(fn ($component) => $component->getName());

    expect($children['label'])->toBeInstanceOf(LocalisedSwitcher::class)
        ->and($children['url'])->toBeInstanceOf(TextInput::class)
        ->and($children['icon'])->toBeInstanceOf(TextInput::class);
});

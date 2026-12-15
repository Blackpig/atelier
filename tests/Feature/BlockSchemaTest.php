<?php

use BlackpigCreatif\Atelier\Blocks\CarouselBlock;
use BlackpigCreatif\Atelier\Blocks\FaqsBlock;
use BlackpigCreatif\Atelier\Blocks\GalleryBlock;
use BlackpigCreatif\Atelier\Blocks\HeroBlock;
use BlackpigCreatif\Atelier\Blocks\ImageBlock;
use BlackpigCreatif\Atelier\Blocks\TextBlock;
use BlackpigCreatif\Atelier\Blocks\TextWithImageBlock;
use BlackpigCreatif\Atelier\Blocks\TextWithTwoImagesBlock;
use BlackpigCreatif\Atelier\Blocks\VideoBlock;
use BlackpigCreatif\Atelier\Support\BlockFieldConfig;
use BlackpigCreatif\Truchement\Filament\LocalisedSwitcher;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Log;

/** @return list<string> localised field names, with container children as parent.child */
function localisedFieldNames(array $components, string $prefix = ''): array
{
    $names = [];

    foreach ($components as $component) {
        if ($component instanceof LocalisedSwitcher) {
            $names[] = $prefix . $component->getName();

            continue;
        }

        if ($component instanceof Repeater || $component instanceof Builder) {
            $names = [...$names, ...localisedFieldNames($component->getDefaultChildComponents(), $prefix . $component->getName() . '.')];

            continue;
        }

        $property = new ReflectionProperty(Component::class, 'childComponents');

        foreach ($property->getValue($component) as $children) {
            if (is_array($children)) {
                $names = [...$names, ...localisedFieldNames($children, $prefix)];
            }
        }
    }

    return $names;
}

it('localises exactly the translated fields of each in-package block', function (string $block, array $expected): void {
    expect(localisedFieldNames($block::getSchema()))->toEqualCanonicalizing($expected);
})->with([
    'hero' => [HeroBlock::class, ['headline', 'subheadline', 'description', 'ctas.label']],
    'text' => [TextBlock::class, ['title', 'subtitle', 'content', 'ctas.label']],
    'image' => [ImageBlock::class, ['title', 'subtitle', 'ctas.label']],
    'text with image' => [TextWithImageBlock::class, ['title', 'subtitle', 'content', 'ctas.label']],
    'text with two images' => [TextWithTwoImagesBlock::class, ['title', 'subtitle', 'content', 'image_1_caption', 'image_2_caption', 'ctas.label']],
    'gallery' => [GalleryBlock::class, ['title']],
    'carousel' => [CarouselBlock::class, ['title']],
    'video' => [VideoBlock::class, ['title', 'subtitle', 'description']],
    'faqs' => [FaqsBlock::class, ['faqs.question', 'faqs.answer']],
]);

it('keeps the translatable alias working for client blocks and ChambreNoir', function (): void {
    $field = TextInput::make('headline')->required()->placeholder('Say it')->translatable();

    expect($field)->toBeInstanceOf(LocalisedSwitcher::class)
        ->and($field->getName())->toBe('headline');
});

it('requires a translatable field in the default locale only', function (): void {
    $clones = TextInput::make('headline')->required()->translatable()->getClones();

    expect($clones['en']->isRequired())->toBeTrue()
        ->and($clones['fr']->isRequired())->toBeFalse()
        ->and($clones['nl']->isRequired())->toBeFalse();
});

it('logs the deprecation once per request outside production', function (): void {
    Log::spy();

    TextInput::make('one')->translatable();
    TextInput::make('two')->translatable();

    Log::shouldHaveReceived('warning')->once();
});

it('does not log the deprecation in production', function (): void {
    Log::spy();
    app()->detectEnvironment(fn (): string => 'production');

    TextInput::make('one')->translatable();

    Log::shouldNotHaveReceived('warning');
});

it('inserts after and removes a localised field by name', function (): void {
    $names = fn (array $schema): array => localisedFieldNames($schema);

    $inserted = BlockFieldConfig::insertAfter(HeroBlock::getSchema(), 'headline', [TextInput::make('kicker')->localised()]);
    $removed = BlockFieldConfig::removeFields(HeroBlock::getSchema(), 'subheadline');

    expect($names($inserted))->toContain('headline', 'kicker')
        ->and($names($removed))->not->toContain('subheadline')
        ->and($names($removed))->toContain('headline', 'description');
});

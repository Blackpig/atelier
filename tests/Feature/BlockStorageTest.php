<?php

use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use BlackpigCreatif\Truchement\Localised;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function makeBlock(array $data, string $type = PlainBlock::class): AtelierBlock
{
    return AtelierBlock::create([
        'blockable_type' => 'page',
        'blockable_id' => 1,
        'block_type' => $type,
        'data' => $data,
    ])->fresh();
}

it('adds a nullable json data column', function (): void {
    expect(Schema::hasColumn('atelier_blocks', 'data'))->toBeTrue();

    $block = AtelierBlock::create(['blockable_type' => 'page', 'blockable_id' => 1, 'block_type' => PlainBlock::class]);

    expect($block->fresh()->data)->toBeNull();
});

it('stores translated values in the marked shape and reads them back as Localised', function (): void {
    $block = makeBlock([
        'title' => ['_t' => ['en' => 'Hello', 'fr' => 'Bonjour']],
        'columns' => 3,
        'ctas' => [['url' => '/x', 'label' => ['_t' => ['en' => 'Go', 'nl' => 'Ga']]]],
    ]);

    $stored = json_decode(DB::table('atelier_blocks')->value('data'), true);

    expect($stored['title']['_t'])->toBe(['en' => 'Hello', 'fr' => 'Bonjour'])
        ->and($stored['columns'])->toBe(3)
        ->and($block->data['title'])->toBeInstanceOf(Localised::class)
        ->and($block->data['title']->in('fr'))->toBe('Bonjour')
        ->and($block->data['ctas'][0]['label']->in('nl'))->toBe('Ga')
        ->and($block->data['ctas'][0]['url'])->toBe('/x');
});

it('accepts Localised values on write', function (): void {
    $block = makeBlock(['title' => Localised::make(['en' => 'Hi', 'fr' => 'Salut'])]);

    expect($block->data['title']->all())->toBe(['en' => 'Hi', 'fr' => 'Salut']);
});

it('strips blank locales on write, which is what the modal emits for untouched locales', function (): void {
    $block = makeBlock([
        'title' => ['_t' => ['en' => 'Hi', 'fr' => null, 'nl' => '']],
        'content' => ['_t' => ['en' => '<p>Body</p>', 'fr' => '<p></p>', 'nl' => '<p>&nbsp;</p>']],
    ]);

    expect($block->data['title']->all())->toBe(['en' => 'Hi'])
        ->and($block->data['content']->all())->toBe(['en' => '<p>Body</p>']);
});

it('keeps locales that are not configured', function (): void {
    $block = makeBlock(['title' => ['_t' => ['en' => 'Hi', 'de' => 'Hallo']]]);

    expect($block->data['title']->all())->toBe(['en' => 'Hi', 'de' => 'Hallo']);
});

it('hydrates a block instance with its data', function (): void {
    $block = makeBlock(['title' => ['_t' => ['en' => 'Hello', 'fr' => 'Bonjour']], 'columns' => 3]);

    $instance = $block->hydrateBlock('fr');

    expect($instance)->toBeInstanceOf(PlainBlock::class)
        ->and($instance->get('columns'))->toBe(3)
        ->and($instance->getTranslated('title'))->toBe('Bonjour');
});

it('hydrates a block with no data as an empty block', function (): void {
    $block = makeBlock([]);
    $block->update(['data' => null]);

    expect($block->fresh()->hydrateBlock()->get('title'))->toBeNull();
});

it('refuses to hydrate a class that is not an Atelier block', function (string $type): void {
    $block = makeBlock([], $type);

    $block->hydrateBlock();
})->with([stdClass::class, 'App\\Nope', ''])->throws(InvalidArgumentException::class);

it('hydrates once per locale per request', function (): void {
    $block = makeBlock(['title' => ['_t' => ['en' => 'Hi']]]);

    expect($block->hydrateBlock('en'))->toBe($block->hydrateBlock('en'))
        ->and($block->hydrateBlock('fr'))->not->toBe($block->hydrateBlock('en'));

    $first = $block->hydrateBlock('en');
    $block->clearCache();

    expect($block->hydrateBlock('en'))->not->toBe($first);
});

it('clears the cached block for every configured locale', function (): void {
    config(['atelier.cache' => ['enabled' => true, 'ttl' => 60, 'prefix' => 'test_block_']]);
    $block = makeBlock(['title' => ['_t' => ['en' => 'Hi']]]);

    foreach (['en', 'fr', 'nl'] as $locale) {
        $block->hydrateBlock($locale);
        expect(cache()->has("test_block_{$block->id}_{$locale}"))->toBeTrue();
    }

    $block->clearCache();

    foreach (['en', 'fr', 'nl'] as $locale) {
        expect(cache()->has("test_block_{$block->id}_{$locale}"))->toBeFalse();
    }
});

it('keeps Localised values through serialisation, as a cache store would', function (): void {
    $block = makeBlock(['title' => ['_t' => ['en' => 'Hi', 'fr' => 'Salut']]]);

    $copy = unserialize(serialize($block->hydrateBlock('fr')));

    expect($copy->get('title'))->toBeInstanceOf(Localised::class)
        ->and($copy->getTranslated('title'))->toBe('Salut');
});

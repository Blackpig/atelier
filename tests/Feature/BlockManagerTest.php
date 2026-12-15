<?php

use BlackpigCreatif\Atelier\Forms\Components\BlockManager;
use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\Atelier\Tests\Fixtures\Livewire\PageForm;
use BlackpigCreatif\Atelier\Tests\Fixtures\OtherBlock;
use BlackpigCreatif\Atelier\Tests\Fixtures\Page;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function storeBlock(Page $page, array $data = [], string $type = PlainBlock::class, int $position = 0, bool $published = true): AtelierBlock
{
    return $page->blocks()->create([
        'block_type' => $type,
        'position' => $position,
        'is_published' => $published,
        'data' => $data,
    ]);
}

function stateFor(AtelierBlock ...$blocks): array
{
    return array_map(fn (AtelierBlock $block): array => [
        'uuid' => $block->uuid,
        'type' => $block->block_type,
        'data' => $block->getFormData(),
        'is_published' => $block->is_published,
    ], $blocks);
}

function rawData(AtelierBlock $block): array
{
    return json_decode(DB::table('atelier_blocks')->where('id', $block->id)->value('data'), true);
}

it('hydrates the state from the data column in the marked shape', function (): void {
    $page = Page::create();
    storeBlock($page, ['title' => ['_t' => ['en' => 'Hello', 'fr' => 'Bonjour']], 'columns' => 2], published: false);

    Livewire::test(PageForm::class, ['record' => $page])
        ->assertSet('data.blocks.0.type', PlainBlock::class)
        ->assertSet('data.blocks.0.data.title._t.fr', 'Bonjour')
        ->assertSet('data.blocks.0.data.columns', 2)
        ->assertSet('data.blocks.0.data.is_published', false)
        ->assertSet('data.blocks.0.is_published', false);
});

it('saves blocks to the data column in state order', function (): void {
    $page = Page::create();
    $first = (string) Str::uuid();
    $second = (string) Str::uuid();

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [
            ['uuid' => $first, 'type' => PlainBlock::class, 'is_published' => false, 'data' => [
                'title' => ['_t' => ['en' => 'One', 'fr' => 'Un', 'nl' => null]],
                'is_published' => false,
                '_revision' => 3,
            ]],
            ['uuid' => $second, 'type' => PlainBlock::class, 'is_published' => true, 'data' => ['columns' => 2]],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $blocks = $page->blocks()->get();

    expect($blocks->pluck('uuid')->all())->toBe([$first, $second])
        ->and($blocks->pluck('position')->all())->toBe([0, 1])
        ->and($blocks[0]->is_published)->toBeFalse()
        ->and(rawData($blocks[0]))->toBe(['title' => ['_t' => ['en' => 'One', 'fr' => 'Un']]])
        ->and(rawData($blocks[1]))->toBe(['columns' => 2])
        ->and(DB::table('atelier_block_attributes')->count())->toBe(0);
});

it('updates kept blocks, reorders them and deletes the ones removed from the state', function (): void {
    $page = Page::create();
    $kept = storeBlock($page, ['columns' => 1], position: 0);
    $removed = storeBlock($page, ['columns' => 2], position: 1);
    $moved = storeBlock($page, ['columns' => 3], position: 2);

    [$movedState, $keptState] = stateFor($moved, $kept);
    $keptState['data']['columns'] = 10;

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [$movedState, $keptState])
        ->call('save')
        ->assertHasNoErrors();

    expect($page->blocks()->pluck('uuid')->all())->toBe([$moved->uuid, $kept->uuid])
        ->and(AtelierBlock::find($removed->id))->toBeNull()
        ->and(rawData($kept))->toBe(['columns' => 10]);
});

it('keeps the nl translation when another locale is edited', function (): void {
    $page = Page::create();
    $block = storeBlock($page, ['title' => ['_t' => ['en' => 'Hi', 'fr' => 'Salut', 'nl' => 'Hoi']]]);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks.0.data.title._t.fr', 'Bonjour')
        ->call('save')
        ->assertHasNoErrors();

    expect(rawData($block)['title']['_t'])->toBe(['en' => 'Hi', 'fr' => 'Bonjour', 'nl' => 'Hoi']);
});

it('refuses a block type the manager does not offer', function (string $type): void {
    $page = Page::create();

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [['uuid' => (string) Str::uuid(), 'type' => $type, 'data' => []]])
        ->call('save')
        ->assertHasErrors('data.blocks');

    expect(AtelierBlock::count())->toBe(0);
})->with([
    'a block outside this manager' => OtherBlock::class,
    'a class that is not a block' => stdClass::class,
    'a missing class' => 'App\\Blocks\\Missing',
]);

it('keeps a stored block whose type the manager no longer offers', function (): void {
    $page = Page::create();
    $block = storeBlock($page, ['columns' => 1], OtherBlock::class);

    Livewire::test(PageForm::class, ['record' => $page])
        ->call('save')
        ->assertHasNoErrors();

    expect($block->fresh()->block_type)->toBe(OtherBlock::class);
});

it('refuses to change a stored block to a type the manager does not offer', function (): void {
    $page = Page::create();
    $block = storeBlock($page);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks.0.type', OtherBlock::class)
        ->call('save')
        ->assertHasErrors('data.blocks');

    expect($block->fresh()->block_type)->toBe(PlainBlock::class);
});

it('refuses the uuid of a block on another record', function (): void {
    $page = Page::create();
    $foreign = storeBlock(Page::create(), ['columns' => 1]);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [['uuid' => $foreign->uuid, 'type' => PlainBlock::class, 'data' => ['columns' => 9]]])
        ->call('save')
        ->assertHasErrors('data.blocks');

    expect(rawData($foreign))->toBe(['columns' => 1])
        ->and($foreign->fresh()->blockable_id)->toBe($foreign->blockable_id);
});

it('refuses malformed state', function (array $blocks): void {
    $page = Page::create();
    $block = storeBlock($page, ['columns' => 1]);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', $blocks)
        ->call('save')
        ->assertHasErrors('data.blocks');

    expect(rawData($block))->toBe(['columns' => 1]);
})->with([
    'an invalid uuid' => [[['uuid' => 'not-a-uuid', 'type' => PlainBlock::class, 'data' => []]]],
    'a missing uuid' => [[['type' => PlainBlock::class, 'data' => []]]],
    'duplicate uuids' => [[
        ['uuid' => '6f1c1c2e-8f7a-4d2b-9f50-6b7f9b1a0c11', 'type' => PlainBlock::class, 'data' => []],
        ['uuid' => '6f1c1c2e-8f7a-4d2b-9f50-6b7f9b1a0c11', 'type' => PlainBlock::class, 'data' => []],
    ]],
    'scalar data' => [[['uuid' => '6f1c1c2e-8f7a-4d2b-9f50-6b7f9b1a0c11', 'type' => PlainBlock::class, 'data' => 'x']]],
    'a keyed block list' => [['a' => ['uuid' => '6f1c1c2e-8f7a-4d2b-9f50-6b7f9b1a0c11', 'type' => PlainBlock::class, 'data' => []]]],
]);

it('checks the state again when saving directly', function (): void {
    $page = Page::create();

    $manager = Livewire::test(PageForm::class, ['record' => $page])->instance()->form->getFlatFields()['blocks'];

    expect(fn () => $manager->saveBlocks($page, [['uuid' => (string) Str::uuid(), 'type' => OtherBlock::class, 'data' => []]]))
        ->toThrow(ValidationException::class)
        ->and(AtelierBlock::count())->toBe(0);
});

it('rolls back every block when one fails to save', function (): void {
    $page = Page::create();
    $first = storeBlock($page, ['columns' => 1], position: 0);
    $orphan = storeBlock($page, ['columns' => 2], position: 1);
    $third = storeBlock($page, ['columns' => 3], position: 2);

    [$firstState, $thirdState] = stateFor($first, $third);
    $firstState['data']['columns'] = 100;
    $thirdState['data']['columns'] = NAN;

    expect(fn () => BlockManager::make('blocks')->blocks([PlainBlock::class])->saveBlocks($page, [$firstState, $thirdState]))
        ->toThrow(JsonException::class);

    expect(rawData($first))->toBe(['columns' => 1])
        ->and(AtelierBlock::find($orphan->id))->not->toBeNull()
        ->and($page->blocks()->count())->toBe(3);
});

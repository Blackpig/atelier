<?php

use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\Atelier\Support\BlockFileCleaner;
use BlackpigCreatif\Atelier\Tests\Fixtures\Livewire\PageForm;
use BlackpigCreatif\Atelier\Tests\Fixtures\Page;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use BlackpigCreatif\Truchement\Localised;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function image(string $name): array
{
    return [
        'original' => "blocks/hero/{$name}.jpg",
        'conversions' => ['thumb' => "blocks/hero/{$name}-thumb.webp"],
    ];
}

function putImage(string $name): array
{
    $image = image($name);

    Storage::disk('public')->put($image['original'], 'x');
    Storage::disk('public')->put($image['conversions']['thumb'], 'x');

    return $image;
}

function imageBlock(Page $page, array $data, int $position = 0): AtelierBlock
{
    return $page->blocks()->create(['block_type' => PlainBlock::class, 'position' => $position, 'data' => $data]);
}

beforeEach(fn () => Storage::fake('public'));

it('finds ChambreNoir images, galleries and plain upload paths in block data', function (): void {
    $files = BlockFileCleaner::files([
        'background_image' => image('a'),
        'images' => [image('b'), image('c')],
        'attachment' => 'blocks/files/brochure.pdf',
        'uploads' => ['3f1d0f0e-uuid' => 'blocks/files/one.png'],
        'items' => [['photo' => image('d'), 'caption' => ['_t' => ['en' => 'blocks/hero/not-a-file.jpg']]]],
        'title' => Localised::make(['en' => 'docs/readme.md']),
    ]);

    expect(array_keys($files))->toEqualCanonicalizing([
        'blocks/hero/a.jpg',
        'blocks/hero/b.jpg',
        'blocks/hero/c.jpg',
        'blocks/hero/d.jpg',
        'blocks/files/brochure.pdf',
        'blocks/files/one.png',
    ])->and($files['blocks/hero/a.jpg'])->toBe(image('a'))
        ->and($files['blocks/files/brochure.pdf'])->toBeNull();
});

it('does not take text, urls, option keys or temporary uploads for files', function (mixed $value): void {
    expect(BlockFileCleaner::files(['value' => $value]))->toBe([]);
})->with([
    'a heading' => 'About us',
    'a sentence with a slash' => 'Open 9/5 daily.',
    'a url' => 'https://example.com/image.jpg',
    'a root relative link' => '/contact.html',
    'an option key' => 'primary',
    'a temporary upload' => 'livewire-tmp/abc.jpg',
    'a traversal' => '../secrets/.env.bak',
    'a number' => 42,
]);

it('deletes an image replaced in an edit and keeps the unchanged one', function (): void {
    $page = Page::create();
    $old = putImage('old');
    $kept = putImage('kept');
    $new = putImage('new');
    imageBlock($page, ['background_image' => $old, 'images' => [$kept]]);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks.0.data.background_image', $new)
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing([$old['original'], $old['conversions']['thumb']]);
    Storage::disk('public')->assertExists([$kept['original'], $new['original'], $new['conversions']['thumb']]);
});

it('deletes the files of a block removed from the page', function (): void {
    $page = Page::create();
    $image = putImage('gone');
    Storage::disk('public')->put('blocks/files/gone.pdf', 'x');
    imageBlock($page, ['background_image' => $image, 'attachment' => 'blocks/files/gone.pdf']);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [])
        ->call('save')
        ->assertHasNoErrors();

    expect($page->blocks()->count())->toBe(0);
    Storage::disk('public')->assertMissing([$image['original'], $image['conversions']['thumb'], 'blocks/files/gone.pdf']);
});

it('deletes the files of a block deleted directly', function (): void {
    $image = putImage('direct');
    $block = imageBlock(Page::create(), ['images' => [$image]]);

    $block->delete();

    Storage::disk('public')->assertMissing($image['original']);
});

it('removes a single gallery image and keeps the rest', function (): void {
    $page = Page::create();
    [$first, $second] = [putImage('one'), putImage('two')];
    imageBlock($page, ['images' => [$first, $second]]);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks.0.data.images', [$second])
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing($first['original']);
    Storage::disk('public')->assertExists($second['original']);
});

it('keeps a file that another block still uses', function (): void {
    $shared = putImage('shared');
    $block = imageBlock(Page::create(), ['background_image' => $shared]);
    imageBlock(Page::create(), ['background_image' => $shared]);

    $block->delete();

    Storage::disk('public')->assertExists([$shared['original'], $shared['conversions']['thumb']]);
});

it('keeps a file moved to another block on the same page', function (): void {
    $page = Page::create();
    $image = putImage('moved');
    $from = imageBlock($page, ['background_image' => $image], 0);
    $to = imageBlock($page, [], 1);

    Livewire::test(PageForm::class, ['record' => $page])
        ->set('data.blocks', [[
            'uuid' => $to->uuid,
            'type' => PlainBlock::class,
            'data' => ['background_image' => $image],
        ]])
        ->call('save')
        ->assertHasNoErrors();

    expect(AtelierBlock::find($from->id))->toBeNull();
    Storage::disk('public')->assertExists($image['original']);
});

it('keeps the files when the save rolls back', function (): void {
    $page = Page::create();
    $image = putImage('rollback');
    $block = imageBlock($page, ['background_image' => $image]);

    expect(fn () => DB::transaction(function () use ($block): void {
        $block->update(['data' => []]);
        BlockFileCleaner::deleteAfterCommit(BlockFileCleaner::files(['background_image' => image('rollback')]));
        $block->delete();

        throw new RuntimeException('Save failed');
    }))->toThrow(RuntimeException::class);

    Storage::disk('public')->assertExists([$image['original'], $image['conversions']['thumb']]);
    expect(AtelierBlock::find($block->id))->not->toBeNull();
});

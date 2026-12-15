<?php

use BlackpigCreatif\Atelier\Blocks\FaqsBlock;
use BlackpigCreatif\Atelier\Blocks\TextBlock;
use BlackpigCreatif\Truchement\Localised;

function faqs(array $items, ?string $locale = null): FaqsBlock
{
    $block = (new FaqsBlock)->fill(['faqs' => $items]);

    return $locale === null ? $block : $block->setLocale($locale);
}

it('returns complete pairs as plain strings in the block locale', function (): void {
    $block = faqs([
        ['question' => Localised::make(['en' => 'Why?', 'fr' => 'Pourquoi ?']), 'answer' => Localised::make(['en' => 'Because.', 'fr' => 'Parce que.'])],
    ], 'fr');

    expect($block->getValidFaqPairs())->toBe([['question' => 'Pourquoi ?', 'answer' => 'Parce que.']]);
});

it('falls back to the default locale per field', function (): void {
    $block = faqs([
        ['question' => Localised::make(['en' => 'Why?']), 'answer' => Localised::make(['en' => 'Because.', 'nl' => 'Omdat.'])],
    ], 'nl');

    expect($block->getValidFaqPairs())->toBe([['question' => 'Why?', 'answer' => 'Omdat.']]);
});

it('drops pairs that are blank, which a Localised object alone would hide from empty()', function (): void {
    $block = faqs([
        ['question' => Localised::make([]), 'answer' => Localised::make(['en' => 'Orphan answer'])],
        ['question' => Localised::make(['en' => 'No answer']), 'answer' => Localised::make(['en' => '<p></p>'])],
        ['question' => Localised::make(['en' => 'Kept']), 'answer' => Localised::make(['en' => 'Yes'])],
    ]);

    expect($block->getValidFaqPairs())->toBe([['question' => 'Kept', 'answer' => 'Yes']]);
});

it('still reads FAQs saved as plain strings before the fields were translatable', function (): void {
    $block = faqs([['question' => 'Old question', 'answer' => 'Old answer']], 'fr');

    expect($block->getValidFaqPairs())->toBe([['question' => 'Old question', 'answer' => 'Old answer']]);
});

it('reports FAQPage structured data only when a pair is complete', function (): void {
    expect(faqs([['question' => Localised::make(['en' => 'Q']), 'answer' => Localised::make([])]])->getSchemaType())->toBeNull()
        ->and(faqs([['question' => Localised::make(['en' => 'Q']), 'answer' => Localised::make(['en' => 'A'])]])->getSchemaType())->not->toBeNull();
});

it('renders the French question and answer on a French page', function (): void {
    $html = faqs([
        ['question' => Localised::make(['en' => 'Why?', 'fr' => 'Pourquoi ?']), 'answer' => Localised::make(['en' => 'Because.', 'fr' => 'Parce que.'])],
    ], 'fr')->render()->render();

    expect($html)->toContain('Pourquoi ?')->toContain('Parce que.')->not->toContain('Because.');
});

it('renders the French title and content of a text block', function (): void {
    $html = (new TextBlock)->fill([
        'title' => Localised::make(['en' => 'Welcome', 'fr' => 'Bienvenue']),
        'content' => Localised::make(['en' => '<p>Take a seat</p>', 'fr' => '<p>Asseyez-vous</p>']),
    ])->setLocale('fr')->render()->render();

    expect($html)->toContain('Bienvenue')->toContain('Asseyez-vous')->not->toContain('Take a seat');
});

it('reads a subtitle in the block locale, which the old getTranslatableFields list dropped for five blocks', function (): void {
    $block = (new TextBlock)->fill(['subtitle' => Localised::make(['en' => 'Take a seat', 'fr' => 'Asseyez-vous'])])->setLocale('fr');

    expect($block->getTranslated('subtitle'))->toBe('Asseyez-vous');
});

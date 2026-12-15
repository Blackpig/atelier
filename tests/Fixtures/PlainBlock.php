<?php

namespace BlackpigCreatif\Atelier\Tests\Fixtures;

use BlackpigCreatif\Atelier\Abstracts\BaseBlock;
use Illuminate\Contracts\View\View;

class PlainBlock extends BaseBlock
{
    public static function getLabel(): string
    {
        return 'Plain';
    }

    public static function getSchema(): array
    {
        return [];
    }

    public function render(): View
    {
        return view('atelier::blocks.text-block', $this->getViewData());
    }
}

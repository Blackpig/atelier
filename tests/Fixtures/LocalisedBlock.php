<?php

namespace BlackpigCreatif\Atelier\Tests\Fixtures;

use BlackpigCreatif\Atelier\Abstracts\BaseBlock;
use BlackpigCreatif\ChambreNoir\Forms\Components\RetouchMediaUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Contracts\View\View;

class LocalisedBlock extends BaseBlock
{
    public static function getLabel(): string
    {
        return 'Localised';
    }

    public static function getSchema(): array
    {
        return [
            Section::make('Content')->schema([
                TextInput::make('title')->required()->localised(),
                RichEditor::make('content')->localised(),
            ]),
            RetouchMediaUpload::make('images')->multiple(),
            Repeater::make('ctas')
                ->schema([
                    TextInput::make('url'),
                    TextInput::make('label'),
                ])
                ->localised(except: ['url']),
        ];
    }

    public static function getPreviewDefaults(): array
    {
        return ['subtitle' => 'Preview default'];
    }

    public static function getViewPath(): string
    {
        return 'fixtures::localised-block';
    }

    public function render(): View
    {
        return view(static::getViewPath(), $this->getViewData());
    }
}

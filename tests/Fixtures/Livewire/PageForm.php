<?php

namespace BlackpigCreatif\Atelier\Tests\Fixtures\Livewire;

use BlackpigCreatif\Atelier\Forms\Components\BlockManager;
use BlackpigCreatif\Atelier\Tests\Fixtures\Page;
use BlackpigCreatif\Atelier\Tests\Fixtures\PlainBlock;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

class PageForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?array $data = [];

    public Page $record;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                BlockManager::make('blocks')->blocks([PlainBlock::class]),
            ])
            ->statePath('data')
            ->model($this->record);
    }

    public function save(): void
    {
        $this->form->getState();
        $this->form->saveRelationships();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

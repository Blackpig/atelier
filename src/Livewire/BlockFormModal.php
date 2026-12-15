<?php

namespace BlackpigCreatif\Atelier\Livewire;

use BlackpigCreatif\Atelier\Abstracts\BaseBlock;
use BlackpigCreatif\Atelier\AtelierPlugin;
use BlackpigCreatif\Atelier\Plugins\InternalLinkPlugin;
use BlackpigCreatif\Atelier\Support\BlockFieldConfig;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component as LivewireComponent;
use ReflectionProperty;
use Throwable;

/**
 * Each BlockManager renders its own modal and hands it, at mount, the block classes it offers
 * and its per-resource field configurations. Those are locked, so nothing the browser sends
 * to open() can widen them.
 */
class BlockFormModal extends LivewireComponent implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    #[Locked]
    public ?string $blockType = null;

    #[Locked]
    public ?string $uuid = null;

    #[Locked]
    public ?string $componentStatePath = null;

    /** @var list<string> */
    #[Locked]
    public array $blockClasses = [];

    /** @var array<string, array<string, array<string, mixed>>> block class => field => [method => value] */
    #[Locked]
    public array $fieldConfigurations = [];

    public bool $isOpen = false;

    public bool $isPreview = false;

    public ?string $previewHtml = null;

    public array $blockData = [];

    /**
     * @param  list<string>  $blockClasses
     * @param  array<string, array<string, array<string, mixed>>>  $fieldConfigurations
     */
    public function mount(?string $componentStatePath = null, array $blockClasses = [], array $fieldConfigurations = []): void
    {
        $this->componentStatePath = $componentStatePath;
        $this->blockClasses = array_values(array_filter($blockClasses, is_string(...)));
        $this->fieldConfigurations = array_map(
            fn (mixed $fields): array => is_array($fields) ? BlockFieldConfig::sanitise($fields) : [],
            array_filter($fieldConfigurations, fn (mixed $fields, mixed $class): bool => is_string($class), ARRAY_FILTER_USE_BOTH),
        );
    }

    public function getListeners(): array
    {
        return [
            'openBlockFormModal' => 'open',
            'open-block-form-modal' => 'open',
            'openBlockPreview' => 'openPreview',
        ];
    }

    public function getModalWidth(): string
    {
        return config('atelier.modal.width', '5xl');
    }

    public function isAllowedBlockType(mixed $blockType): bool
    {
        return is_string($blockType)
            && in_array($blockType, $this->blockClasses, true)
            && class_exists($blockType)
            && is_subclass_of($blockType, BaseBlock::class);
    }

    public function form(Schema $schema): Schema
    {
        if (! $this->isAllowedBlockType($this->blockType)) {
            return $schema->components([]);
        }

        $schemaComponents = $this->blockType::getSchema();

        foreach (BlockFieldConfig::getSchemaModifiers($this->blockType) as $modifier) {
            $schemaComponents = $modifier($schemaComponents);
        }

        // Per-resource configuration overrides the global BlockConfigurator configuration field by field.
        $configurations = array_merge(
            BlockFieldConfig::getAllForBlock($this->blockType),
            BlockFieldConfig::sanitise($this->fieldConfigurations[$this->blockType] ?? []),
        );

        if ($configurations !== []) {
            $this->applyConfigurationsToComponents($schemaComponents, $configurations);
        }

        if ($internalLinksCallback = $this->getInternalLinksCallback()) {
            $this->attachInternalLinksToRichEditors($schemaComponents, $internalLinksCallback);
        }

        return $schema
            ->components($schemaComponents)
            ->statePath('blockData');
    }

    /**
     * @param  array<int, mixed>  $components
     * @param  array<string, array<string, mixed>>  $configurations
     */
    protected function applyConfigurationsToComponents(array $components, array $configurations): void
    {
        foreach ($components as $component) {
            if (! $component instanceof Component) {
                continue;
            }

            $name = method_exists($component, 'getName') ? $component->getName() : null;

            foreach ($configurations[$name] ?? [] as $method => $value) {
                if (is_string($method) && BlockFieldConfig::supportsMethod($component, $method)) {
                    $component->{$method}($value);
                }
            }

            foreach ($this->childComponentsOf($component) as $children) {
                $this->applyConfigurationsToComponents($children, $configurations);
            }
        }
    }

    protected function getInternalLinksCallback(): ?Closure
    {
        try {
            return AtelierPlugin::get()->getInternalLinksSearchCallback();
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  array<int, mixed>  $components */
    protected function attachInternalLinksToRichEditors(array $components, Closure $callback): void
    {
        foreach ($components as $component) {
            if (! $component instanceof Component) {
                continue;
            }

            if ($component instanceof RichEditor) {
                $component->plugins([InternalLinkPlugin::make($callback)]);

                continue;
            }

            foreach ($this->childComponentsOf($component) as $children) {
                $this->attachInternalLinksToRichEditors($children, $callback);
            }
        }
    }

    // Read before the schema is mounted, so the components have no container to resolve
    // closures against yet. Truchement's per-locale clones live here too.
    /** @return list<array<int, mixed>> */
    private function childComponentsOf(Component $component): array
    {
        if (! property_exists($component, 'childComponents')) {
            return [];
        }

        $children = (new ReflectionProperty($component, 'childComponents'))->getValue($component);

        return is_array($children) ? array_values(array_filter($children, is_array(...))) : [];
    }

    public function open(mixed $componentStatePath = null, mixed $blockType = null, mixed $uuid = null, mixed $data = []): void
    {
        if (is_array($componentStatePath)) {
            ['componentStatePath' => $componentStatePath, 'blockType' => $blockType, 'uuid' => $uuid, 'data' => $data]
                = $componentStatePath + ['componentStatePath' => null, 'blockType' => null, 'uuid' => null, 'data' => []];
        }

        // The open event is global, so every manager on the page hears it. Only the one it names answers.
        if ($componentStatePath !== $this->componentStatePath) {
            return;
        }

        if (! $this->isAllowedBlockType($blockType) || ($uuid !== null && (! is_string($uuid) || ! Str::isUuid($uuid)))) {
            $this->refuse();

            return;
        }

        $this->blockType = $blockType;
        $this->uuid = $uuid;
        $this->isOpen = true;
        $this->isPreview = false;
        $this->previewHtml = null;
        $this->blockData = [];

        $this->form->fill($this->withoutMetadata(is_array($data) ? $data : []));

        $this->dispatch('open-modal', id: 'block-form-modal');
    }

    public function save(): void
    {
        if (! $this->isAllowedBlockType($this->blockType)) {
            $this->refuse();

            return;
        }

        $data = $this->form->getState();

        $this->uuid ??= (string) Str::uuid();

        $this->dispatch(
            'block-form-saved',
            uuid: $this->uuid,
            type: $this->blockType,
            data: $data,
            componentStatePath: $this->componentStatePath,
        );

        $this->close();

        Notification::make()
            ->success()
            ->title(__('Block saved'))
            ->send();
    }

    public function close(): void
    {
        $this->isOpen = false;
        $this->isPreview = false;
        $this->previewHtml = null;
        $this->blockType = null;
        $this->uuid = null;
        $this->blockData = [];

        $this->form->fill([]);

        $this->dispatch('close-modal', id: 'block-form-modal');
    }

    public function openPreview(mixed $componentStatePath = null, mixed $blockType = null, mixed $data = []): void
    {
        if (is_array($componentStatePath)) {
            ['componentStatePath' => $componentStatePath, 'blockType' => $blockType, 'data' => $data]
                = $componentStatePath + ['componentStatePath' => null, 'blockType' => null, 'data' => []];
        }

        if ($componentStatePath !== $this->componentStatePath) {
            return;
        }

        if (! $this->isAllowedBlockType($blockType)) {
            $this->refuse();

            return;
        }

        $this->blockType = $blockType;
        $this->uuid = null;
        $this->isOpen = true;
        $this->isPreview = true;
        $this->blockData = [];
        $this->previewHtml = $this->generatePreview($blockType, is_array($data) ? $data : []);

        $this->dispatch('open-modal', id: 'block-form-modal');
    }

    /** @param  class-string<BaseBlock>  $blockType */
    protected function generatePreview(string $blockType, array $data): string
    {
        try {
            $block = (new $blockType)->fill([...$blockType::getPreviewDefaults(), ...$this->withoutMetadata($data)]);

            return view($block::getViewPath(), $block->getViewData())->render();
        } catch (Throwable $e) {
            Log::error('Atelier: block preview failed', ['class' => $blockType, 'message' => $e->getMessage()]);

            return '<div class="text-red-600 p-4">' . e(__('Error generating preview: :message', ['message' => $e->getMessage()])) . '</div>';
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function withoutMetadata(array $data): array
    {
        return array_filter($data, fn (mixed $key): bool => ! str_starts_with((string) $key, '_'), ARRAY_FILTER_USE_KEY);
    }

    private function refuse(): void
    {
        Notification::make()
            ->danger()
            ->title(__('This block cannot be edited here.'))
            ->send();
    }

    public function render(): View
    {
        return view('atelier::livewire.block-form-modal');
    }
}

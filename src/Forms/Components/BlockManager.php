<?php

namespace BlackpigCreatif\Atelier\Forms\Components;

use BlackpigCreatif\Atelier\Abstracts\BaseBlock;
use BlackpigCreatif\Atelier\Abstracts\BaseBlockCollection;
use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\Atelier\Support\BlockFileCleaner;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BlockManager extends Field
{
    protected string $view = 'atelier::forms.components.block-manager';

    protected array | string | Closure $blockClasses = [];

    protected bool | Closure $isAddable = true;

    protected bool | Closure $isEditable = true;

    protected bool | Closure $isDeletable = true;

    protected bool | Closure $isReorderable = true;

    protected bool | Closure $isCollapsible = false;

    protected ?string $addButtonLabel = null;

    protected array $fieldConfigurations = [];

    /**
     * Set the available block classes
     *
     * Accepts:
     * - Array of block classes: [HeroBlock::class, TextBlock::class]
     * - Array of BlockCollection classes: [BasicBlocks::class, EcommerceBlocks::class]
     * - Mixed array: [BasicBlocks::class, CustomBlock::class]
     * - Single BlockCollection class string: BasicBlocks::class
     * - Closure returning array: fn() => [...]
     * - Empty/not set: Falls back to config('atelier.blocks')
     */
    public function blocks(array | string | Closure $blockClasses = []): static
    {
        $this->blockClasses = $blockClasses;

        return $this;
    }

    /**
     * Get the registered block classes
     * Falls back to config('atelier.blocks') if not explicitly set
     * Resolves BlockCollection classes to their block arrays
     */
    public function getBlockClasses(): array
    {
        $blocks = $this->evaluate($this->blockClasses);

        // If no blocks explicitly set, use config default
        if (empty($blocks)) {
            $blocks = config('atelier.blocks', []);
        }

        // If it's a single BlockCollection class string, convert to array
        if (is_string($blocks)) {
            $blocks = [$blocks];
        }

        // Resolve BlockCollections to their block classes
        return $this->resolveBlockCollections($blocks);
    }

    /**
     * Resolve BlockCollection classes to their block arrays
     *
     * @return array<int, class-string>
     */
    protected function resolveBlockCollections(array $blocks): array
    {
        $resolved = [];

        foreach ($blocks as $block) {
            // Check if this is a BlockCollection class
            if (is_string($block) && class_exists($block)) {
                $reflection = new \ReflectionClass($block);

                // If it's a BlockCollection, get its blocks
                if ($reflection->isSubclassOf(BaseBlockCollection::class)) {
                    $collectionBlocks = $block::make();
                    $resolved = array_merge($resolved, $collectionBlocks);

                    continue;
                }
            }

            // Otherwise, it's a regular block class
            $resolved[] = $block;
        }

        // Remove duplicates and reindex
        return array_values(array_unique($resolved));
    }

    /**
     * Configure a specific field in a block
     *
     * @param  string  $blockClass  The block class to configure
     * @param  string  $fieldName  The field name to modify
     * @param  array  $config  Configuration array (e.g., ['maxItems' => 1])
     */
    public function configureField(string $blockClass, string $fieldName, array $config): static
    {
        $key = $blockClass . '::' . $fieldName;
        $this->fieldConfigurations[$key] = $config;

        return $this;
    }

    /**
     * Configure a block with multiple field configs or schema modifier
     *
     * Accepts either:
     * - Array of field configurations: ['fieldName' => ['config' => 'value']]
     * - Closure for full schema modification: fn($schema) => $modifiedSchema
     */
    public function configureBlock(string $blockClass, array | Closure $configuration): static
    {
        if ($configuration instanceof Closure) {
            // Schema modifier - store with special key
            $key = $blockClass . '::__schema_modifier__';
            $this->fieldConfigurations[$key] = $configuration;
        } else {
            // Array of field configs - register each one
            foreach ($configuration as $fieldName => $config) {
                $this->configureField($blockClass, $fieldName, $config);
            }
        }

        return $this;
    }

    /**
     * Get field configurations formatted for frontend
     *
     * Returns configurations nested by block class:
     * [
     *   'App\Blocks\HeroBlock' => ['ctas' => ['maxItems' => 2]],
     *   'App\Blocks\TextBlock' => ['heading' => ['maxLength' => 100]]
     * ]
     */
    public function getFieldConfigurations(): array
    {
        $nested = [];

        foreach ($this->fieldConfigurations as $key => $config) {
            // Skip schema modifiers - they can't be serialized to frontend
            if (str_contains($key, '::__schema_modifier__')) {
                continue;
            }

            // Key format: "BlockClass::fieldName"
            if (str_contains($key, '::')) {
                [$blockClass, $fieldName] = explode('::', $key, 2);

                if (! isset($nested[$blockClass])) {
                    $nested[$blockClass] = [];
                }

                $nested[$blockClass][$fieldName] = $config;
            }
        }

        return $nested;
    }

    /**
     * Get block metadata for all registered block classes
     */
    public function getBlockMetadata(): array
    {
        $blockClasses = $this->getBlockClasses();
        $metadata = [];

        foreach ($blockClasses as $blockClass) {
            if (! class_exists($blockClass)) {
                continue;
            }

            $icon = $blockClass::getIcon();
            $iconSvg = $this->getIconSvg($icon);

            $metadata[$blockClass] = [
                'label' => $blockClass::getLabel(),
                'description' => $blockClass::getDescription(),
                'icon' => $icon,
                'iconSvg' => $iconSvg,
            ];
        }

        return $metadata;
    }

    /**
     * Get SVG content for an icon
     */
    protected function getIconSvg(mixed $icon): ?string
    {
        // Handle HtmlString (custom SVG)
        if ($icon instanceof Htmlable) {
            return $icon->toHtml();
        }

        // Handle string icons
        if (is_string($icon)) {
            // Check if it's an Atelier custom icon
            if (str_starts_with($icon, 'atelier.icons.')) {
                $iconName = str_replace('atelier.icons.', '', $icon);
                $iconPath = __DIR__ . '/../../../resources/views/components/icons/' . $iconName . '.blade.php';

                if (file_exists($iconPath)) {
                    return file_get_contents($iconPath);
                }
            }

            // For heroicons, render them using Filament's icon system
            if (str_starts_with($icon, 'heroicon-')) {
                return $this->renderHeroicon($icon);
            }
        }

        // For other cases, return null
        return null;
    }

    /**
     * Render a Heroicon to SVG string
     */
    protected function renderHeroicon(string $icon): ?string
    {
        try {
            // Use Filament's icon rendering
            $iconHtml = FilamentIcon::resolve($icon);

            if ($iconHtml) {
                return $iconHtml;
            }

            // Fallback: Try to render using Blade
            return Blade::render(
                '<x-filament::icon :icon="$icon" class="w-6 h-6" />',
                ['icon' => $icon]
            );
        } catch (\Exception $e) {
            Log::warning('Failed to render heroicon', [
                'icon' => $icon,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Configure addability
     */
    public function addable(bool | Closure $condition = true): static
    {
        $this->isAddable = $condition;

        return $this;
    }

    public function isAddable(): bool
    {
        return $this->evaluate($this->isAddable);
    }

    /**
     * Configure editability
     */
    public function editable(bool | Closure $condition = true): static
    {
        $this->isEditable = $condition;

        return $this;
    }

    public function isEditable(): bool
    {
        return $this->evaluate($this->isEditable);
    }

    /**
     * Configure deletability
     */
    public function deletable(bool | Closure $condition = true): static
    {
        $this->isDeletable = $condition;

        return $this;
    }

    public function isDeletable(): bool
    {
        return $this->evaluate($this->isDeletable);
    }

    /**
     * Configure reorderability
     */
    public function reorderable(bool | Closure $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    public function isReorderable(): bool
    {
        return $this->evaluate($this->isReorderable);
    }

    /**
     * Configure collapsibility
     */
    public function collapsible(bool | Closure $condition = true): static
    {
        $this->isCollapsible = $condition;

        return $this;
    }

    public function isCollapsible(): bool
    {
        return $this->evaluate($this->isCollapsible);
    }

    /**
     * Control whether users can edit existing blocks.
     *
     * Accepts a boolean or a Closure for dynamic authorization.
     * When false, the edit (pencil) icon is hidden.
     */
    public function canEditBlock(bool | Closure $condition = true): static
    {
        $this->isEditable = $condition;

        return $this;
    }

    /**
     * Control whether users can create new blocks.
     *
     * Accepts a boolean or a Closure for dynamic authorization.
     * The Closure receives the current record and Livewire component via Filament's
     * evaluate context, e.g. fn ($record) => $record->isOwnedBy(auth()->user())
     */
    public function canCreateBlock(bool | Closure $condition = true): static
    {
        $this->isAddable = $condition;

        return $this;
    }

    /**
     * Control whether users can reorder blocks via drag-and-drop.
     *
     * Accepts a boolean or a Closure for dynamic authorization.
     * When false, the drag handle is hidden and sorting is disabled.
     */
    public function canReorderBlocks(bool | Closure $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    /**
     * Control whether users can delete blocks.
     *
     * Accepts a boolean or a Closure for dynamic authorization.
     * When false, the delete icon is hidden including during hover state.
     */
    public function canDeleteBlock(bool | Closure $condition = true): static
    {
        $this->isDeletable = $condition;

        return $this;
    }

    /**
     * Set add button label
     */
    public function addButtonLabel(?string $label): static
    {
        $this->addButtonLabel = $label;

        return $this;
    }

    public function getAddButtonLabel(): string
    {
        return $this->addButtonLabel ?? __('Add Content Block');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);

        $this->afterStateHydrated(function (BlockManager $component, ?Model $record): void {
            if ($component->getLivewire() instanceof ViewRecord) {
                $component->editable(false);
                $component->deletable(false);
                $component->addable(false);
                $component->reorderable(false);
            }

            if (! $record || ! method_exists($record, 'blocks')) {
                return;
            }

            $component->state($record->blocks()->get()->map(fn (AtelierBlock $block): array => [
                'uuid' => $block->uuid,
                'type' => $block->block_type,
                'data' => [...$block->getFormData(), 'is_published' => $block->is_published],
                'position' => $block->position,
                'is_published' => $block->is_published,
            ])->all());
        });

        $this->rule(fn (BlockManager $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $error = $component->findStateError($value, $component->getRecord());

            if ($error !== null) {
                $fail($error);
            }
        });

        $this->saveRelationshipsUsing(function (BlockManager $component, mixed $state): void {
            $record = $component->getRecord();

            if (! $record || ! method_exists($record, 'blocks')) {
                return;
            }

            $component->saveBlocks($record, $state);
        });

        $this->dehydrated();
    }

    /**
     * The state comes from the browser, so it is checked again here even though the form
     * rule has already run: a type outside this manager, a malformed uuid or another
     * record's uuid stops the whole save before anything is written.
     */
    public function saveBlocks(Model $record, mixed $state): void
    {
        if (($error = $this->findStateError($state, $record)) !== null) {
            throw ValidationException::withMessages([$this->getStatePath() => $error]);
        }

        $blocks = array_values(array_map($this->normaliseBlock(...), $state ?? []));
        $connection = $record->blocks()->getRelated()->getConnectionName();

        DB::connection($connection)->transaction(function () use ($record, $blocks, $connection): void {
            [$kept, $removed] = $record->blocks()->get()
                ->partition(fn (AtelierBlock $block): bool => in_array($block->uuid, array_column($blocks, 'uuid'), true));

            // Model delete() so the observer clears the cache and removes the block's files.
            $removed->each(fn (AtelierBlock $block): ?bool => $block->delete());

            $before = [];

            foreach ($kept as $block) {
                $before += BlockFileCleaner::files($block->data);
            }

            $after = [];

            foreach ($blocks as $position => $block) {
                $saved = $record->blocks()->updateOrCreate(
                    ['uuid' => $block['uuid']],
                    [
                        'block_type' => $block['type'],
                        'position' => $position,
                        'is_published' => $block['is_published'],
                        'data' => $block['data'],
                    ],
                );

                $after += BlockFileCleaner::files($saved->data);
            }

            BlockFileCleaner::deleteAfterCommit(BlockFileCleaner::removed($before, $after), $connection);
        });
    }

    public function findStateError(mixed $state, ?Model $record): ?string
    {
        if ($state === null) {
            return null;
        }

        if (! is_array($state) || ! array_is_list($state)) {
            return __('The blocks could not be saved: the block list is malformed.');
        }

        $uuids = [];

        foreach ($state as $block) {
            if (! is_array($block) || ! is_string($block['uuid'] ?? null) || ! Str::isUuid($block['uuid'])) {
                return __('The blocks could not be saved: a block has no valid identifier.');
            }

            if (isset($block['data']) && ! is_array($block['data'])) {
                return __('The blocks could not be saved: a block has malformed data.');
            }

            $uuids[] = $block['uuid'];
        }

        if (count($uuids) !== count(array_unique($uuids))) {
            return __('The blocks could not be saved: two blocks share an identifier.');
        }

        $existing = $this->existingBlockTypes($record, $uuids);

        if ($existing === null) {
            return __('The blocks could not be saved: a block belongs to another record.');
        }

        foreach ($state as $block) {
            $type = $block['type'] ?? null;

            if (! is_string($type) || ! $this->isAllowedBlockType($type, $existing[$block['uuid']] ?? null)) {
                return __('The blocks could not be saved: a block type is not available here.');
            }
        }

        return null;
    }

    /**
     * Block types already stored for these uuids, or null when a uuid is taken by a block of
     * another record (uuids are unique across the table).
     *
     * @param  array<int, string>  $uuids
     * @return array<string, string>|null
     */
    protected function existingBlockTypes(?Model $record, array $uuids): ?array
    {
        $types = [];

        foreach (AtelierBlock::query()->whereIn('uuid', $uuids)->get() as $block) {
            $ownedByRecord = $record !== null
                && $block->blockable_type === $record->getMorphClass()
                && (string) $block->blockable_id === (string) $record->getKey();

            if (! $ownedByRecord) {
                return null;
            }

            $types[$block->uuid] = $block->block_type;
        }

        return $types;
    }

    // A stored block keeps its type even if this manager no longer offers it, so editing a page
    // never fails because a block class was dropped from a collection. New types must be offered.
    protected function isAllowedBlockType(string $type, ?string $storedType): bool
    {
        if (! class_exists($type) || ! is_subclass_of($type, BaseBlock::class)) {
            return false;
        }

        return $type === $storedType || in_array($type, $this->getBlockClasses(), true);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{uuid: string, type: string, is_published: bool, data: array<string, mixed>}
     */
    protected function normaliseBlock(array $block): array
    {
        $data = $block['data'] ?? [];

        return [
            'uuid' => $block['uuid'],
            'type' => $block['type'],
            'is_published' => (bool) ($block['is_published'] ?? $data['is_published'] ?? true),
            'data' => array_filter(
                $data,
                fn (string | int $key): bool => $key !== 'is_published' && ! str_starts_with((string) $key, '_'),
                ARRAY_FILTER_USE_KEY,
            ),
        ];
    }

    /**
     * Get block class by type string
     */
    public function getBlockClass(string $type): ?string
    {
        $blockClasses = $this->getBlockClasses();

        foreach ($blockClasses as $class) {
            if ($class === $type || $class::getBlockIdentifier() === $type) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Generate a new UUID
     */
    public function generateUuid(): string
    {
        return (string) Str::uuid();
    }
}

<?php

namespace BlackpigCreatif\Atelier\Abstracts;

use BlackpigCreatif\Atelier\Concerns\HasCommonOptions;
use BlackpigCreatif\Atelier\Contracts\HasCompositeSchema;
use BlackpigCreatif\Atelier\Contracts\HasSchemaContribution;
use BlackpigCreatif\Atelier\Contracts\HasStandaloneSchema;
use BlackpigCreatif\Truchement\Locales;
use BlackpigCreatif\Truchement\Localised;
use Filament\Support\Enums\IconSize;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

abstract class BaseBlock implements HasCompositeSchema, HasSchemaContribution, HasStandaloneSchema
{
    use HasCommonOptions;

    protected array $data = [];

    protected ?int $blockId = null;

    protected ?string $locale = null;

    // Abstract methods that must be implemented
    abstract public static function getSchema(): array;

    abstract public static function getLabel(): string;

    abstract public function render(): ViewContract;

    // Optional methods to override
    public static function getDescription(): ?string
    {
        return null;
    }

    public static function getIcon(): string | IconSize | Htmlable | null
    {
        return 'heroicon-o-square-3-stack-3d';
    }

    public static function getBlockIdentifier(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public static function getViewPath(): string
    {
        return 'atelier::blocks.' . static::getBlockIdentifier();
    }

    /**
     * Values the admin preview uses for keys a stored block lacks (blocks saved before a field existed).
     *
     * @return array<string, mixed>
     */
    public static function getPreviewDefaults(): array
    {
        return [];
    }

    /** @deprecated Translatable fields are declared with ->localised() in the schema and stored self-describing. Ignored. */
    public static function getTranslatableFields(): array
    {
        return [];
    }

    // Data management
    public function fill(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function setBlockId(int $id): static
    {
        $this->blockId = $id;

        return $this;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    public function set(string $key, mixed $value): static
    {
        data_set($this->data, $key, $value);

        return $this;
    }

    /**
     * The value for a locale, falling back through the default locale. Plain values (fields that
     * were never translatable) come back as they are. Marked values and bare locale maps are
     * accepted because preview data and older callers still produce them.
     */
    public function getTranslated(string $key, ?string $locale = null): mixed
    {
        $value = $this->get($key);

        if ($value instanceof Localised) {
            return $value->in($locale ?? $this->locale);
        }

        if (is_array($value) && (Locales::isMarked($value) || $this->isLocaleMap($value))) {
            return Localised::make($value)->in($locale ?? $this->locale);
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public function getTranslations(string $key): array
    {
        $value = $this->get($key);

        if ($value instanceof Localised) {
            return $value->all();
        }

        if (is_array($value) && (Locales::isMarked($value) || $this->isLocaleMap($value))) {
            return Localised::make($value)->all();
        }

        return [];
    }

    // View data helper
    public function getViewData(): array
    {
        return array_merge(
            $this->data,
            [
                'block' => $this,
                'blockId' => $this->blockId,
                'locale' => $this->locale,
            ]
        );
    }

    // Validation
    public function validate(): bool
    {
        // Override for custom validation
        return true;
    }

    // HasCompositeSchema defaults — override in blocks that contribute to Article schemas

    public function contributesToComposite(): bool
    {
        return false;
    }

    public function getCompositeContribution(): ?array
    {
        return null;
    }

    // HasStandaloneSchema defaults — override in blocks that hand-craft their own schema

    public function hasStandaloneSchema(): bool
    {
        return false;
    }

    public function toStandaloneSchema(): ?array
    {
        return null;
    }

    // HasSchemaContribution defaults — override in blocks that use the driver pattern

    public function getSchemaType(): ?\BackedEnum
    {
        return null;
    }

    /** @return array<string, mixed> */
    public function getSchemaData(): array
    {
        return [];
    }

    private function isLocaleMap(array $value): bool
    {
        return $value !== [] && array_diff(array_keys($value), Locales::codes()) === [];
    }
}

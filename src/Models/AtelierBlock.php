<?php

namespace BlackpigCreatif\Atelier\Models;

use BlackpigCreatif\Atelier\Abstracts\BaseBlock;
use BlackpigCreatif\Truchement\Casts\AsLocalised;
use BlackpigCreatif\Truchement\Locales;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AtelierBlock extends Model
{
    protected $fillable = [
        'blockable_type',
        'blockable_id',
        'block_type',
        'position',
        'uuid',
        'is_published',
        'data',
    ];

    /** @var array<string, BaseBlock> hydrated blocks for this request, by locale */
    protected array $hydrated = [];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'position' => 'integer',
            'data' => AsLocalised::structure(),
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->table = config('atelier.table_prefix', 'atelier_') . 'blocks';
    }

    protected static function booted(): void
    {
        static::creating(function (AtelierBlock $block) {
            if (! $block->uuid) {
                $block->uuid = (string) Str::uuid();
            }
        });
    }

    public function blockable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @deprecated Block data lives in the `data` column. The EAV rows remain only for atelier:migrate-to-json. */
    public function attributes(): HasMany
    {
        return $this->hasMany(AtelierBlockAttribute::class, 'block_id')
            ->orderBy('sort_order');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * The stored data in Truchement's marked shape ({"_t": {...}} for translated values),
     * which is what the block form and the BlockManager state hold.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        $data = json_decode($this->getAttributes()['data'] ?? 'null', true);

        return is_array($data) ? $data : [];
    }

    protected function instance(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->hydrateBlock()
        );
    }

    public function hydrateBlock(?string $locale = null): BaseBlock
    {
        $locale ??= app()->getLocale();

        return $this->hydrated[$locale] ??= $this->resolveBlock($locale);
    }

    protected function resolveBlock(string $locale): BaseBlock
    {
        $cacheKey = $this->getCacheKey($locale);

        if (config('atelier.cache.enabled') && ($cached = cache()->get($cacheKey)) instanceof BaseBlock) {
            return $cached;
        }

        $class = $this->block_type;

        if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, BaseBlock::class)) {
            throw new InvalidArgumentException('Block type [' . (is_string($class) ? $class : get_debug_type($class)) . '] is not an Atelier block.');
        }

        $instance = (new $class)
            ->fill($this->data ?? [])
            ->setBlockId($this->id)
            ->setLocale($locale);

        if (config('atelier.cache.enabled')) {
            cache()->put($cacheKey, $instance, config('atelier.cache.ttl'));
        }

        return $instance;
    }

    private function getCacheKey(string $locale): string
    {
        return config('atelier.cache.prefix') . "{$this->id}_{$locale}";
    }

    public function clearCache(): void
    {
        $this->hydrated = [];

        foreach (Locales::codes() as $locale) {
            cache()->forget($this->getCacheKey($locale));
        }
    }

    public function render(?string $locale = null): View
    {
        return $this->hydrateBlock($locale)->render();
    }
}

<?php

namespace BlackpigCreatif\Atelier\Concerns;

use BlackpigCreatif\Atelier\Support\BlockFieldConfig;
use BlackpigCreatif\Truchement\Localised;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

trait HasCallToActions
{
    /**
     * Get the CallToActions Repeater field
     */
    public static function getCallToActionsField(): Repeater
    {
        $config = config('atelier.features.button_styles', []);
        $styleOptions = collect($config['options'] ?? [])
            ->mapWithKeys(fn ($opt, $key) => [$key => $opt['label']]);

        $field = Repeater::make('ctas')
            ->label('Call to Actions')
            ->schema([
                TextInput::make('url')
                    ->label('URL')
                    ->required()
                    ->rules([
                        'required',
                        function () {
                            return function (string $attribute, $value, \Closure $fail) {
                                // Allow relative paths starting with /
                                if (str_starts_with($value, '/')) {
                                    return;
                                }

                                // Allow full URLs (must have protocol)
                                if (filter_var($value, FILTER_VALIDATE_URL)) {
                                    return;
                                }

                                $fail('The URL must be a valid URL (https://...) or a relative path starting with /');
                            };
                        },
                    ])
                    ->helperText('Enter a full URL (https://...) or a relative path (/page)')
                    ->columnSpanFull(),

                TextInput::make('icon')
                    ->label('Icon')
                    ->placeholder('heroicon-o-arrow-right')
                    ->helperText('Optional Heroicon name')
                    ->columnSpanFull(),

                Select::make('style')
                    ->label('Button Style')
                    ->options($styleOptions)
                    ->default('primary')
                    ->required()
                    ->native(false),

                Toggle::make('new_tab')
                    ->label('Open in new tab')
                    ->default(false),

                TextInput::make('label')
                    ->label('Button Label')
                    ->required()
                    ->columnSpanFull(),
            ])
            ->columns(2)
            ->reorderable()
            ->collapsible()
            ->itemLabel(
                fn (?array $state): string => static::getRepeaterItemLabel($state)
            )
            ->addActionLabel('Add Call to Action')
            ->columnSpanFull()
            ->defaultItems(0);

        $field->localised(except: ['url', 'icon', 'style', 'new_tab']);

        // Apply any field configurations from global registry
        $fieldConfig = BlockFieldConfig::get(static::class, 'ctas');

        if (! empty($fieldConfig)) {
            foreach ($fieldConfig as $method => $value) {
                if (method_exists($field, $method)) {
                    $field = $field->{$method}($value);
                }
            }
        }

        return $field;
    }

    protected static function getRepeaterItemLabel(?array $state): string
    {
        $label = $state['label'] ?? null;

        return is_string($label) || is_array($label)
            ? (string) (Localised::make($label)->in() ?: 'Call to Action')
            : 'Call to Action';
    }

    /**
     * Get all CTAs for this block
     */
    public function getCallToActions(): array
    {
        return $this->get('ctas', []);
    }

    /**
     * Check if block has any CTAs
     */
    public function hasCallToActions(): bool
    {
        $ctas = $this->getCallToActions();

        return ! empty($ctas) && is_array($ctas);
    }

    public function getCallToActionLabel(array $cta, ?string $locale = null): string
    {
        $label = $cta['label'] ?? null;

        return $label === null
            ? ''
            : (string) Localised::make($label)->in($locale ?? $this->locale);
    }

    /**
     * Get CSS class for a CTA based on style selection
     *
     * @param  string|array  $cta  CTA array or style key
     */
    public function getCallToActionStyleClass(string | array $cta): string
    {
        $styleKey = is_array($cta) ? ($cta['style'] ?? 'primary') : $cta;

        return config("atelier.features.button_styles.options.{$styleKey}.class", 'btn btn-primary');
    }

    /**
     * Get target attribute for a CTA
     */
    public function getCallToActionTarget(array $cta): string
    {
        return ($cta['new_tab'] ?? false) ? '_blank' : '_self';
    }

    /**
     * Check if URL is external
     */
    public function isExternalUrl(string $url): bool
    {
        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
    }
}

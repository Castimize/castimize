<?php

namespace App\Nova;

use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\FormData;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class ChainPrice extends Resource
{
    /**
     * @var class-string<\App\Models\ChainPrice>
     */
    public static $model = \App\Models\ChainPrice::class;

    public static $title = 'id';

    public static $search = [
        'id',
    ];

    /**
     * @var string[]
     */
    public static $with = [
        'material',
        'chainType',
        'chainSize',
    ];

    public static function label(): string
    {
        return __('Chain prices');
    }

    public static function singularLabel(): string
    {
        return __('Chain price');
    }

    /**
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            BelongsTo::make(__('Material'), 'material', Material::class)
                ->sortable(),

            BelongsTo::make(__('Type'), 'chainType', ChainType::class)
                ->sortable(),

            BelongsTo::make(__('Size'), 'chainSize', ChainSize::class)
                ->sortable(),

            Select::make(__('Currency'), 'currency_code')
                ->options(fn () => array_filter(\App\Models\Currency::pluck('name', 'code')->all()))
                ->hideFromIndex()
                ->rules('required'),

            \Laravel\Nova\Fields\Currency::make(__('Price'), 'price')
                ->min(0)
                ->step(0.01)
                ->locale(config('app.format_locale'))
                ->rules('required')
                ->dependsOn(
                    ['currency_code'],
                    function (\Laravel\Nova\Fields\Currency $field, NovaRequest $request, FormData $formData) {
                        $field->currency($formData->currency_code ?? 'USD');
                    }
                )
                ->onlyOnForms(),

            Text::make(__('Price'), function () {
                return currencyFormatter((float) $this->price, $this->currency_code);
            })
                ->exceptOnForms(),
        ];
    }
}

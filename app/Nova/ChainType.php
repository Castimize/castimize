<?php

namespace App\Nova;

use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;

class ChainType extends Resource
{
    /**
     * @var class-string<\App\Models\ChainType>
     */
    public static $model = \App\Models\ChainType::class;

    public static $title = 'name';

    public static $search = [
        'id',
        'name',
        'wp_key',
    ];

    /**
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make(__('Name'), 'name')
                ->rules('required')
                ->sortable()
                ->help(__('Shown to the customer in the chain selection')),

            Text::make(__('WordPress key'), 'wp_key')
                ->rules('required')
                ->creationRules('unique:chain_types,wp_key')
                ->updateRules('unique:chain_types,wp_key,{{resourceId}}')
                ->sortable()
                ->help(__('Value WordPress sends with the order for this type')),

            Textarea::make(__('Description'), 'description')
                ->alwaysShow(),

            Image::make(__('Image'), 'image')
                ->disk('s3')
                ->path('chains')
                ->prunable(),

            Text::make(__('HS code'), 'hs_code')
                ->hideFromIndex()
                ->help(__('Customs tariff number, falls back to the material when empty')),

            Text::make(__('HS code description'), 'hs_code_description')
                ->hideFromIndex(),

            Boolean::make(__('Active'), 'active')
                ->sortable(),

            HasMany::make(__('Prices'), 'prices', ChainPrice::class),
        ];
    }
}

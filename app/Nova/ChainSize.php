<?php

namespace App\Nova;

use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class ChainSize extends Resource
{
    /**
     * @var class-string<\App\Models\ChainSize>
     */
    public static $model = \App\Models\ChainSize::class;

    public static $title = 'name';

    public static $search = [
        'id',
        'name',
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
                ->help(__('Shown to the customer in the chain selection, e.g. "45 cm"')),

            Number::make(__('Length'), 'length')
                ->min(0)
                ->step(0.01)
                ->rules('required')
                ->sortable(),

            Select::make(__('Unit'), 'unit')
                ->options(['cm' => 'cm', 'in' => 'inch'])
                ->rules('required')
                ->displayUsingLabels(),

            Number::make(__('Weight (grams)'), 'weight_grams')
                ->min(0)
                ->step(0.01)
                ->nullable()
                ->hideFromIndex()
                ->help(__('Used for the customs declaration')),

            Boolean::make(__('Active'), 'active')
                ->sortable(),

            HasMany::make(__('Prices'), 'prices', ChainPrice::class),
        ];
    }
}

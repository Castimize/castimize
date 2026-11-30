<?php

namespace App\Providers;

use App\Nova\ChainPrice;
use App\Nova\ChainSize;
use App\Nova\ChainType;
use App\Nova\City;
use App\Nova\Complaint;
use App\Nova\ComplaintReason;
use App\Nova\Country;
use App\Nova\Currency;
use App\Nova\CurrencyHistoryRate;
use App\Nova\Customer;
use App\Nova\CustomerShipment;
use App\Nova\Dashboards\CastimizeDashboard;
use App\Nova\Dashboards\ManufacturerDashboard;
use App\Nova\Invoice;
use App\Nova\Language;
use App\Nova\LogisticsZone;
use App\Nova\LogRequest;
use App\Nova\Manufacturer;
use App\Nova\ManufacturerChainCost;
use App\Nova\ManufacturerShipment;
use App\Nova\Material;
use App\Nova\MaterialGroup;
use App\Nova\Model;
use App\Nova\Order;
use App\Nova\OrderQueue;
use App\Nova\PaymentFee;
use App\Nova\Price;
use App\Nova\Rejection;
use App\Nova\RejectionReason;
use App\Nova\Reprint;
use App\Nova\ReprintCulprit;
use App\Nova\ReprintReason;
use App\Nova\Settings\Billing\AddressSettings;
use App\Nova\Settings\Shipping\CustomsItemSettings;
use App\Nova\Settings\Shipping\DcSettings;
use App\Nova\Settings\Shipping\GeneralSettings;
use App\Nova\Settings\Shipping\ParcelSettings;
use App\Nova\Settings\Shipping\PickupSettings;
use App\Nova\ShippingFee;
use App\Nova\ShopOwner;
use App\Nova\State;
use App\Nova\User;
// use CodencoDev\NovaGridSystem\NovaGridSystem;
use Devloops\NovaSystemSettings\NovaSystemSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Kaiserkiwi\NovaQueueManagement\Resources\FailedJob;
use Kaiserkiwi\NovaQueueManagement\Resources\Job;
use Kaiserkiwi\NovaQueueManagement\Tool;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaApplicationServiceProvider;
use Sereny\NovaPermissions\Nova\Permission as NovaPermission;
use Sereny\NovaPermissions\Nova\Role as NovaRole;
use Sereny\NovaPermissions\NovaPermissions;

class NovaServiceProvider extends NovaApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot()
    {
        parent::boot();

        // Always register Role and Permission resources so MorphToMany fields
        // work for users with assign-roles permission, regardless of tool canSee.
        Nova::resources([NovaRole::class, NovaPermission::class]);

        //        Nova::withBreadcrumbs();

        Nova::mainMenu(function (Request $request) {
            if ($request->user()->isManufacturer()) {
                Nova::withoutGlobalSearch();

                return [
                    MenuSection::dashboard(ManufacturerDashboard::class)
                        ->icon('chart-bar'),
                    MenuSection::make(__('PO\'s'), [
                        MenuItem::resource(Manufacturer\Po::class),
                        MenuItem::resource(Manufacturer\Shipment::class),
                    ])->icon('truck'),
                    MenuSection::make(__('Settings'), [
                        MenuItem::make(
                            __('Profile'),
                            "/resources/profiles/{$request->user()->manufacturer->id}/edit"
                        ),
                    ])->icon('cog'),
                ];
            }

            return [
                MenuSection::dashboard(CastimizeDashboard::class)
                    ->icon('chart-bar'),

                MenuSection::make(__('Customers'), [
                    MenuItem::resource(Order::class),
                    MenuItem::resource(OrderQueue::class),
                    MenuItem::resource(Customer::class),
                    MenuItem::resource(ShopOwner::class)
                        ->canSee(function (NovaRequest $request) {
                            return $request->user()->isSuperAdmin() || $request->user()->username = 'oknoeff';
                        }),
                    MenuItem::resource(PaymentFee::class)
                        ->canSee(function (NovaRequest $request) {
                            return $request->user()->isSuperAdmin() || $request->user()->username = 'oknoeff';
                        }),
                    MenuItem::resource(Reprint::class),
                    MenuItem::resource(Rejection::class),
                ])->icon('clipboard-list')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Manufacturers'), [
                    MenuItem::resource(Manufacturer::class),
                ])->icon('office-building')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Materials'), [
                    MenuItem::resource(Material::class),
                    MenuItem::resource(Price::class),
                    MenuItem::resource(ChainType::class),
                    MenuItem::resource(ChainSize::class),
                    MenuItem::resource(ChainPrice::class),
                    MenuItem::resource(ManufacturerChainCost::class),
                    MenuItem::resource(Model::class),
                    //                    MenuItem::resource(PreferredManufacturer::class),
                ])->icon('collection')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Logistics'), [
                    MenuItem::resource(CustomerShipment::class),
                    MenuItem::resource(ManufacturerShipment::class),
                    MenuItem::resource(LogisticsZone::class),
                    MenuItem::resource(ShippingFee::class),
                    MenuItem::resource(Country::class),
                ])->icon('truck')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Complaints'), [
                    MenuItem::resource(Complaint::class),
                ])->icon('exclamation-circle')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Invoices'), [
                    MenuItem::resource(Invoice::class),
                ])->icon('document-text')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isBackendUser();
                    }),

                MenuSection::make(__('Users'), [
                    MenuItem::resource(User::class),
                ])->icon('user')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isSuperAdmin() || $request->user()->isAdmin();
                    }),

                MenuSection::make(__('Internationalization'), [
                    MenuItem::resource(Currency::class),
                    MenuItem::resource(CurrencyHistoryRate::class),
                    MenuItem::resource(Language::class),
                    MenuItem::resource(Country::class),
                    MenuItem::resource(State::class),
                    MenuItem::resource(City::class),
                ])->icon('globe')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isSuperAdmin() || $request->user()->isAdmin();
                    }),

                MenuSection::make(__('Settings'), [
                    MenuItem::externalLink(__('System settings'), '/admin/system-settings'),
                    MenuItem::resource(MaterialGroup::class),
                    MenuItem::resource(ReprintCulprit::class),
                    MenuItem::resource(ReprintReason::class),
                    MenuItem::resource(RejectionReason::class),
                    MenuItem::resource(ComplaintReason::class),
                ])->icon('cog')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isSuperAdmin() || $request->user()->isAdmin();
                    }),

                MenuSection::make(__('Roles and Permissions'), [
                    MenuItem::make(__('Roles'), '/resources/roles'),
                    MenuItem::make(__('Permissions'), '/resources/permissions'),
                ])->icon('shield-check')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isSuperAdmin();
                    }),

                MenuSection::make(__('Queue'), [
                    MenuItem::resource(Job::class)->withBadge(fn () => \Kaiserkiwi\NovaQueueManagement\Models\Job::count()),
                    MenuItem::resource(FailedJob::class)->withBadge(fn () => \Kaiserkiwi\NovaQueueManagement\Models\FailedJob::count()),
                    MenuItem::resource(LogRequest::class),
                ])->icon('collection')
//                    ->collapsable()
                    ->canSee(function (NovaRequest $request) {
                        return $request->user()->isSuperAdmin();
                    }),
            ];
        });
    }

    /**
     * Register the Nova routes.
     */
    protected function routes()
    {
        Nova::routes()
            ->withAuthenticationRoutes(default: true)
            ->withPasswordResetRoutes()
            ->register();
    }

    /**
     * Register the Nova gate.
     *
     * This gate determines who can access Nova in non-local environments.
     */
    protected function gate()
    {
        Gate::define('viewNova', function ($user) {
            return $user->isSuperAdmin() ||
                $user->isBackendUser() ||
                $user->hasRole('manufacturer');
        });
    }

    /**
     * Get the dashboards that should be listed in the Nova sidebar.
     *
     * @return array
     */
    protected function dashboards()
    {
        return [
            CastimizeDashboard::make()->canSee(function ($request) {
                return $request->user()->isBackendUser();
            }),
            ManufacturerDashboard::make()->canSee(function ($request) {
                return $request->user()->isManufacturer();
            }),
        ];
    }

    /**
     * Get the tools that should be listed in the Nova sidebar.
     *
     * @return array
     */
    public function tools()
    {
        return [
            (new NovaPermissions)->canSee(function ($request) {
                return $request->user()->isSuperAdmin();
            }),
            //            new NovaGridSystem(),
            new Tool,
            NovaSystemSettings::make([
                // General

                // Billing
                AddressSettings::make(),

                // Shipping
                GeneralSettings::make(),
                DcSettings::make(),
                ParcelSettings::make(),
                CustomsItemSettings::make(),
                PickupSettings::make(),
            ]),
        ];
    }

    /**
     * Register any application services.
     */
    public function register()
    {
        //
    }
}

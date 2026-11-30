<?php

declare(strict_types=1);

namespace App\DTO\Order;

use App\Enums\Admin\CurrencyEnum;
use App\Helpers\MonetaryAmount;
use App\Models\Country;
use App\Models\Material;
use App\Models\Shop;
use App\Services\Admin\CalculatePricesService;
use App\Services\Admin\ChainsService;
use App\Services\Admin\CurrencyService;
use Etsy\Resources\Receipt;
use Spatie\LaravelData\Data;

class UploadDTO extends Data
{
    public function __construct(
        public ?string $wpId,
        public ?int $materialId,
        public ?string $materialName,
        public string $name,
        public string $fileName,
        public float $modelVolumeCc,
        public float $modelXLength,
        public float $modelYLength,
        public float $modelZLength,
        public float $modelBoxVolume,
        public float $surfaceArea,
        public int $modelParts,
        public int $quantity,
        public bool $inCents,
        public MonetaryAmount $subtotal,
        public ?MonetaryAmount $subtotalTax,
        public MonetaryAmount $total,
        public ?MonetaryAmount $totalTax,
        public ?array $metaData,
        public int $customerLeadTime,
        public ?string $chainTypeKey = null,
        public ?int $chainSizeId = null,
    ) {}

    public static function fromWpRequest($lineItem, string $countryIso): self
    {
        $country = Country::where('alpha2', $countryIso)->first();
        $name = null;
        $fileName = null;
        $material = null;
        $modelVolumeCc = null;
        $modelBoxVolume = null;
        $modelXLength = 0.01;
        $modelYLength = 0.01;
        $modelZLength = 0.01;
        $surfaceArea = null;
        $customerLeadTime = null;
        $chainTypeKey = null;
        $chainSizeId = null;

        foreach ($lineItem->meta_data as $metaData) {
            if ($metaData->key === ChainsService::META_KEY_TYPE) {
                $chainTypeKey = $metaData->value ?: null;
            }
            if ($metaData->key === ChainsService::META_KEY_SIZE) {
                $chainSizeId = $metaData->value ? (int) $metaData->value : null;
            }
            if ($metaData->key === 'pa_p3d_filename') {
                $name = $metaData->value;
            }
            if ($metaData->key === 'pa_p3d_model') {
                $fileName = $metaData->value;
            }
            if ($metaData->key === 'pa_p3d_material') {
                [$materialId, $materialName] = array_pad(explode('. ', $metaData->value), 2, null);
                $material = Material::where('wp_id', $materialId)->first();
                $customerLeadTime = $material->dc_lead_time + ($country->logisticsZone->shippingFee?->default_lead_time ?? 0);
            }
            if ($metaData->key === '_p3d_stats_material_volume') {
                $modelVolumeCc = $metaData->value;
            }
            if ($metaData->key === '_p3d_stats_box_volume') {
                $modelBoxVolume = $metaData->value;
            }
            if ($metaData->key === '_p3d_stats_surface_area') {
                $surfaceArea = $metaData->value;
            }
        }

        return new self(
            wpId: $lineItem->id ? ((string) $lineItem->id) : null,
            materialId: $material?->id,
            materialName: $material?->name,
            name: $name ?? '',
            fileName: $fileName ?? '',
            modelVolumeCc: (float) ($modelVolumeCc ?? 0),
            modelXLength: (float) $modelXLength,
            modelYLength: (float) $modelYLength,
            modelZLength: (float) $modelZLength,
            modelBoxVolume: (float) ($modelBoxVolume ?? 0),
            surfaceArea: (float) ($surfaceArea ?? 0),
            modelParts: 1,
            quantity: $lineItem->quantity ?? 1,
            inCents: false,
            subtotal: MonetaryAmount::fromString($lineItem->subtotal ?? '0'),
            subtotalTax: MonetaryAmount::fromString($lineItem->subtotal_tax ?? '0'),
            total: MonetaryAmount::fromString($lineItem->total ?? '0'),
            totalTax: MonetaryAmount::fromString($lineItem->total_tax ?? '0'),
            metaData: $lineItem->meta_data ?? [],
            customerLeadTime: $customerLeadTime ?? 0,
            chainTypeKey: $chainTypeKey,
            chainSizeId: $chainSizeId,
        );
    }

    public static function fromEtsyReceipt(Shop $shop, Receipt $receipt, $line, ?int $taxPercentage = null): self
    {
        $country = Country::where('alpha2', $receipt->country_iso)->first();
        $model = $line['shop_listing_model']->model;
        $material = $line['material'];

        $customerLeadTime = $material->dc_lead_time + ($country->logisticsZone->shippingFee?->default_lead_time ?? 0);

        $total = (new CalculatePricesService)->calculatePriceOfModel(
            price: $material->prices->first(),
            materialVolume: (float) $model->model_volume_cc,
            surfaceArea: (float) $model->model_surface_area_cm2,
        );

        if (
            array_key_exists('shop_currency', $shop->shop_oauth) &&
            $shop->shop_oauth['shop_currency'] !== config('app.currency') &&
            in_array(CurrencyEnum::from($shop->shop_oauth['shop_currency']), CurrencyEnum::cases(), true)
        ) {
            /** @var CurrencyService $currencyService */
            $currencyService = app(CurrencyService::class);
            $total = $currencyService->convertCurrency(config('app.currency'), $shop->shop_oauth['shop_currency'], $total);
        }

        $total = MonetaryAmount::fromFloat($total)->multiply($line['transaction']->quantity ?? 1);

        $totalTax = new MonetaryAmount;
        if ($taxPercentage) {
            $totalTax = MonetaryAmount::fromFloat(($taxPercentage / 100) * $total->toFloat());
        }

        $metaDataWeight = $model->model_volume_cc * $material->density;
        $metaDataScale = sprintf('&times;%s (%s &times; %s &times; %s cm)', $model->model_scale, round($model->model_x_length, 2), round($model->model_y_length, 2), round($model->model_x_length, 2));

        $metaData = [
            ['key' => 'pa_p3d_printer', 'value' => '3. Default'],
            ['key' => 'pa_p3d_filename', 'value' => $model->name],
            ['key' => 'pa_p3d_material', 'value' => sprintf('%s. %s', $material->wp_id, $material->name)],
            ['key' => 'pa_p3d_model', 'value' => str_replace('wp-content/uploads/p3d/', '', $model->file_name)],
            ['key' => 'pa_p3d_unit', 'value' => 'mm'],
            ['key' => 'pa_p3d_scale', 'value' => $metaDataScale],
            ['key' => '_p3d_stats_material_volume', 'value' => round($model->model_volume_cc, 2)],
            ['key' => '_p3d_stats_print_time', 'value' => '0'],
            ['key' => '_p3d_stats_surface_area', 'value' => round($model->model_surface_area_cm2, 2)],
            ['key' => '_p3d_stats_weight', 'value' => round($metaDataWeight, 2)],
            ['key' => '_p3d_stats_box_volume', 'value' => round($model->model_box_volume, 2)],
        ];

        return new self(
            wpId: $model->wp_id ? ((string) $model->wp_id) : null,
            materialId: $material->id,
            materialName: $material->name,
            name: $model->name,
            fileName: str_replace('wp-content/uploads/p3d/', '', $model->file_name),
            modelVolumeCc: $model->model_volume_cc,
            modelXLength: $model->model_x_length,
            modelYLength: $model->model_y_length,
            modelZLength: $model->model_z_length,
            modelBoxVolume: $model->model_box_volume,
            surfaceArea: $model->model_surface_area_cm2,
            modelParts: 1,
            quantity: $line['transaction']->quantity ?? 1,
            inCents: true,
            subtotal: $total,
            subtotalTax: $totalTax,
            total: $total,
            totalTax: $totalTax,
            metaData: $metaData,
            customerLeadTime: $customerLeadTime,
        );
    }
}

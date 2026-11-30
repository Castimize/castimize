<?php

namespace App\Services\Admin;

use App\Enums\Admin\UploadProductTypesEnum;
use App\Models\ChainPrice;
use App\Models\ChainSize;
use App\Models\ChainType;
use App\Models\ManufacturerChainCost;
use App\Models\Material;
use App\Models\Upload;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ChainsService
{
    public const META_KEY_TYPE = 'pa_chain_type';

    public const META_KEY_SIZE = 'pa_chain_size';

    /**
     * The materials that are sold with chains, with the active types and sizes (and prices) per material.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getOptions(): Collection
    {
        $prices = ChainPrice::query()
            ->with(['material', 'chainType', 'chainSize'])
            ->whereHas('chainType', fn ($query) => $query->where('active', true))
            ->whereHas('chainSize', fn ($query) => $query->where('active', true))
            ->get();

        return $prices->groupBy('material_id')->map(function (Collection $materialPrices): array {
            /** @var Material $material */
            $material = $materialPrices->first()->material;

            return [
                'material_wp_id' => $material->wp_id,
                'material_name' => $material->name,
                'types' => $materialPrices->groupBy('chain_type_id')->map(function (Collection $typePrices): array {
                    /** @var ChainType $type */
                    $type = $typePrices->first()->chainType;

                    return [
                        'key' => $type->wp_key,
                        'name' => $type->name,
                        'description' => $type->description,
                        'image' => $type->image ? Storage::disk('s3')->url($type->image) : null,
                        'sizes' => $typePrices->map(fn (ChainPrice $price): array => [
                            'id' => $price->chain_size_id,
                            'name' => $price->chainSize->name,
                            'length' => $price->chainSize->length,
                            'unit' => $price->chainSize->unit,
                            'price' => $price->price,
                            'currency_code' => $price->currency_code,
                        ])->values()->all(),
                    ];
                })->values()->all(),
            ];
        })->values();
    }

    public function findPrice(int $materialId, int $chainTypeId, int $chainSizeId): ?ChainPrice
    {
        return ChainPrice::query()
            ->where('material_id', $materialId)
            ->where('chain_type_id', $chainTypeId)
            ->where('chain_size_id', $chainSizeId)
            ->first();
    }

    public function findManufacturerCost(int $manufacturerId, Upload $chainUpload): ?ManufacturerChainCost
    {
        return ManufacturerChainCost::query()
            ->where('active', true)
            ->where('manufacturer_id', $manufacturerId)
            ->where('material_id', $chainUpload->material_id)
            ->where('chain_type_id', $chainUpload->chain_type_id)
            ->where('chain_size_id', $chainUpload->chain_size_id)
            ->first();
    }

    /**
     * Create the chain order line that belongs to a model upload. The price comes from the backend prices
     * and is converted to the currency of the order.
     */
    public function createChainUpload(Upload $parent, ?string $chainTypeKey, ?int $chainSizeId): ?Upload
    {
        if (empty($chainTypeKey) || empty($chainSizeId)) {
            return null;
        }

        $chainType = ChainType::where('wp_key', $chainTypeKey)->first();
        $chainSize = ChainSize::find($chainSizeId);
        $chainPrice = $chainType && $chainSize && $parent->material_id
            ? $this->findPrice($parent->material_id, $chainType->id, $chainSize->id)
            : null;

        if ($chainPrice === null) {
            Log::error('Chain order line not created: no chain price found', [
                'upload_id' => $parent->id,
                'order_id' => $parent->order_id,
                'chain_type' => $chainTypeKey,
                'chain_size_id' => $chainSizeId,
                'material_id' => $parent->material_id,
            ]);

            return null;
        }

        $currencyCode = $parent->currency_code;
        $unitPrice = app(CurrencyService::class)->convertCurrency($chainPrice->currency_code, $currencyCode, $chainPrice->price);
        $total = round($unitPrice * $parent->quantity, 2);
        $taxPercentage = (float) ($parent->order?->tax_percentage ?? 0);
        $totalTax = round($total * $taxPercentage / 100, 2);

        return Upload::create([
            'product_type' => UploadProductTypesEnum::Chain->value,
            'parent_upload_id' => $parent->id,
            'chain_type_id' => $chainType->id,
            'chain_size_id' => $chainSize->id,
            'order_id' => $parent->order_id,
            'material_id' => $parent->material_id,
            'customer_id' => $parent->customer_id,
            'currency_id' => $parent->currency_id,
            'name' => sprintf('%s - %s - %s', __('Chain'), $chainType->name, $chainSize->name),
            'material_name' => $parent->material_name,
            'model_parts' => 1,
            'quantity' => $parent->quantity,
            'subtotal' => $total,
            'subtotal_tax' => $totalTax,
            'total' => $total,
            'total_tax' => $totalTax,
            'currency_code' => $currencyCode,
            'customer_lead_time' => $parent->customer_lead_time,
            'created_by' => $parent->created_by,
            'updated_by' => $parent->updated_by,
        ]);
    }
}

<?php

namespace App\Services\Admin;

use App\Enums\Shippo\ShippoCarriersEnum;
use App\Enums\Shippo\ShippoCustomsDeclarationContentTypesEnum;
use App\Enums\Shippo\ShippoCustomsDeclarationIncoTermsEnum;
use App\Models\Country;
use App\Models\CustomerShipment;
use App\Models\ManufacturerShipment;
use App\Models\Order;
use App\Nova\Settings\Shipping\DcSettings;
use App\Nova\Settings\Shipping\GeneralSettings;
use App\Services\Shippo\ShippoService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;
use Shippo_ApiError;
use Shippo_Object;
use Throwable;

class ShippingService
{
    protected $_shippoService;

    protected $_transliterationService;

    protected $_fromAddress;

    protected $_toAddress;

    public function getFromAddress(): array
    {
        return $this->_fromAddress;
    }

    /**
     * @return ShippingService
     */
    public function setFromAddress(array $address): static
    {
        $this->_fromAddress = $address;

        return $this;
    }

    public function getToAddress(): array
    {
        return $this->_toAddress;
    }

    /**
     * @return $this
     */
    public function setToAddress(array $address): static
    {
        $this->_toAddress = $address;

        return $this;
    }

    public function __construct(
        public GeneralSettings $generalSettings,
        public DcSettings $dcSettings
    ) {
        $this->_shippoService = app(ShippoService::class);
        $this->_transliterationService = app(AddressTransliterationService::class);
    }

    public function createShippoAddress(string $type = 'From', bool $validate = true): Shippo_Object
    {
        $getAddressMethod = 'get'.$type.'Address';
        $getShipmentAddressMethod = 'getShipment'.$type.'Address';
        $setAddressMethod = 'set'.$type.'Address';
        $createAddressMethod = 'create'.$type.'Address';
        $cacheKey = $this->_shippoService->getCacheKey($this->$getAddressMethod());

        // return Cache::remember($cacheKey . '_v3', 31556926, function() use ($getAddressMethod, $setAddressMethod, $createAddressMethod, $getShipmentAddressMethod) {
        return $this->_shippoService->$setAddressMethod($this->$getAddressMethod())
            ->$createAddressMethod($validate)
            ->$getShipmentAddressMethod();
        // });
    }

    /**
     * @throws JsonException
     */
    public function validateAddress(string $type = 'From'): array
    {
        $getAddressMethod = 'get'.$type.'Address';
        $shippoAddress = $this->createShippoAddress($type);
        $address = $this->$getAddressMethod();
        [$valid, $errorMessages] = $this->checkAddressValid($shippoAddress['validation_results']);
        $addressChanged = false;
        $address['object_id'] = $shippoAddress['object_id'];

        if (
            ! empty($shippoAddress['street_no']) ||
            $address['street1'] !== $shippoAddress['street1'] ||
            $address['city'] !== $shippoAddress['city'] ||
            $address['state'] !== $shippoAddress['state'] ||
            $address['zip'] !== $shippoAddress['zip'] ||
            $address['country'] !== $shippoAddress['country']
        ) {
            $addressChanged = true;
            $address['street1'] = $shippoAddress['street1'].(! empty($shippoAddress['street_no']) ? ' '.$shippoAddress['street_no'] : '');
            $address['city'] = $shippoAddress['city'];
            $address['state'] = $shippoAddress['state'];
            $address['zip'] = $shippoAddress['zip'];
            $address['country'] = $shippoAddress['country'];
        }

        return [
            'valid' => $valid,
            'address' => $address,
            'address_changed' => $addressChanged,
            'messages' => $errorMessages,
        ];
    }

    /**
     * @throws Shippo_ApiError
     */
    public function createShippoCustomerOrder(Order $order): void
    {
        $fromAddress = $this->mapDcDefaultToShippoAddress();
        $toAddress = $this->mapToShippoAddress($order->shipping_address);

        $shippoFromAddress = $this->setFromAddress($fromAddress)->createShippoAddress('From');
        $shippoToAddress = $this->setToAddress($toAddress)->createShippoAddress('To');
        [$valid, $errorMessages] = $this->checkAddressValid($shippoToAddress['validation_results'], $shippoToAddress['test']);
        if (! $valid) {
            $message = __('The shipping to address is invalid with the following messages').PHP_EOL;
            foreach ($errorMessages as $errorMessage) {
                $message .= $errorMessage['text'].PHP_EOL;
            }
            throw new RuntimeException($message);
        }

        $this->_shippoService
            ->setShipmentFromAddress($shippoFromAddress)
            ->setShipmentToAddress($shippoToAddress)
            ->createOrderLineItems($order->uploads)
            ->createOrder($order);
    }

    /**
     * @throws Shippo_ApiError
     */
    public function createShippoCustomerShipment(CustomerShipment $customerShipment, ?string $carrier = null): array
    {
        $carrier ??= $customerShipment->carrier ?? $this->generalSettings->defaultCarrier ?? ShippoCarriersEnum::default()->value;
        $fromAddress = $this->mapToShippoAddress($customerShipment->fromAddress);
        $toAddress = $this->mapToShippoAddress($customerShipment->toAddress);

        $shippoFromAddress = $this->setFromAddress($fromAddress)->createShippoAddress('From');
        $shippoToAddress = $this->setToAddress($toAddress)->createShippoAddress('To');
        [$valid, $errorMessages, $hasUpsAddressError] = $this->checkAddressValid($shippoToAddress['validation_results'], $shippoToAddress['test'], false);
        if (! $valid) {
            if ($hasUpsAddressError) {
                Log::warning('UPS address_error on to-address, retrying with corrected address', [
                    'original_address' => $toAddress,
                    'corrected_street1' => $shippoToAddress['street1'],
                    'corrected_city' => $shippoToAddress['city'],
                    'corrected_zip' => $shippoToAddress['zip'],
                    'messages' => $errorMessages,
                ]);
                try {
                    $shippoToAddress = $this->retryWithCorrectedAddress('To', $shippoToAddress, $toAddress);
                    Log::info('UPS to-address retry succeeded with corrected address', ['corrected_address' => $this->getToAddress()]);
                } catch (Throwable $retryException) {
                    Log::error('UPS to-address retry also failed', [
                        'retry_error' => $retryException->getMessage(),
                        'original_messages' => $errorMessages,
                    ]);
                    $message = __('The shipping to address is invalid with the following messages').PHP_EOL;
                    foreach ($errorMessages as $errorMessage) {
                        $source = $errorMessage['source'] ?? 'UNKNOWN';
                        $code = $errorMessage['code'] ?? 'UNKNOWN';
                        $message .= "[{$source} - {$code}] {$errorMessage['text']}".PHP_EOL;
                    }
                    throw new RuntimeException($message);
                }
            } else {
                $message = __('The shipping to address is invalid with the following messages').PHP_EOL;
                foreach ($errorMessages as $errorMessage) {
                    $source = $errorMessage['source'] ?? 'UNKNOWN';
                    $code = $errorMessage['code'] ?? 'UNKNOWN';
                    $message .= "[{$source} - {$code}] {$errorMessage['text']}".PHP_EOL;
                }
                throw new RuntimeException($message);
            }
        }

        // For FedEx, Shippo address validation may normalise ASCII transliterations
        // back to native characters (e.g. Schlossberg → Schloßberg). Re-transliterate
        // the validated Shippo address and re-create it without validation so the
        // ASCII version is stored in Shippo and forwarded to FedEx unchanged.
        if ($carrier === ShippoCarriersEnum::FedEx->value) {
            $shippoStreet = ($shippoToAddress['street1'] ?? '')
                .(! empty($shippoToAddress['street_no']) ? ' '.$shippoToAddress['street_no'] : '');
            $fedexToAddress = $this->mapToShippoAddress([
                'name' => $shippoToAddress['name'] ?? $toAddress['name'],
                'company' => $shippoToAddress['company'] ?? $toAddress['company'],
                'address_line1' => $shippoStreet ?: $toAddress['street1'],
                'address_line2' => $shippoToAddress['street2'] ?? $toAddress['street2'],
                'city' => $shippoToAddress['city'] ?? $toAddress['city'],
                'state' => $shippoToAddress['state'] ?? $toAddress['state'],
                'postal_code' => $shippoToAddress['zip'] ?? $toAddress['zip'],
                'country' => $shippoToAddress['country'] ?? $toAddress['country'],
                'phone' => $toAddress['phone'],
                'email' => $toAddress['email'],
            ]);
            $shippoToAddress = $this->setToAddress($fedexToAddress)->createShippoAddress('To', false);
        }

        $this->_shippoService
            ->setShipmentFromAddress($shippoFromAddress)
            ->setShipmentToAddress($shippoToAddress)
            ->createParcel($customerShipment->parcel);

        $orderNumber = null;
        $currency = null;
        $shippingCountry = null;
        $contentsType = ShippoCustomsDeclarationContentTypesEnum::GIFT->value;
        $validItemsCount = 0;
        foreach ($customerShipment->selectedPOs as $selectedPO) {
            if ($selectedPO->upload === null) {
                continue;
            }
            if ($orderNumber === null && $selectedPO->upload->order !== null) {
                $orderNumber = $selectedPO->upload->order->order_number;
                $currency = $selectedPO->upload->order->currency_code;
                $shippingCountry = $selectedPO->upload->order->shipping_country;
            }
            if ($selectedPO->upload->total > 0.00) {
                $contentsType = ShippoCustomsDeclarationContentTypesEnum::MERCHANDISE->value;
            }
            $this->_shippoService->createCustomsItem($selectedPO->upload);
            $validItemsCount++;
        }

        if ($validItemsCount === 0 || $orderNumber === null) {
            throw new RuntimeException(__('Cannot create shipment: no valid order queue items with uploads found.'));
        }

        $this->_shippoService
            ->createCustomsDeclaration([
                'exporter_reference' => $customerShipment->id,
                'importer_reference' => $orderNumber,
                'currency' => $currency,
                'contents_type' => $contentsType,
                'inco_term' => $customerShipment->inco_term ?? ShippoCustomsDeclarationIncoTermsEnum::DDU->value,
                // 'eori_number' => strtoupper($customerShipment->toAddress['country']) === 'GB' ? $this->generalSettings->eoriNumberGb : $this->generalSettings->eoriNumber,
            ])
            ->createShipment($carrier, [
                'reference_1' => $orderNumber,
            ]);
        $shippoShipment = $this->_shippoService->getShipment();
        //        dd($shippoShipment);
        $rate = $this->getCustomerShipmentRate($shippoShipment, $shippingCountry, $carrier);

        if ($rate === null) {
            $errorMessages = [];
            foreach ($shippoShipment['messages'] as $msg) {
                $source = $msg['source'] ?? 'UNKNOWN';
                $code = $msg['code'] ?? 'UNKNOWN';
                $errorMessages[] = "[{$source} - {$code}] {$msg['text']}";
            }
            throw new Shippo_ApiError(
                sprintf(
                    '%s%s%s',
                    __('No rates found for this shipment.'),
                    PHP_EOL,
                    implode(PHP_EOL, $errorMessages)
                )
            );
        }

        $this->_shippoService = $this->_shippoService
            ->createLabel($customerShipment->id, $rate['object_id']);
        $transaction = $this->_shippoService->getTransaction();
        if ($transaction && $transaction['status'] === 'SUCCESS') {
            return $this->_shippoService->toArray();
        }

        $errorMessages = [];
        foreach ($transaction['messages'] as $msg) {
            $source = $msg['source'] ?? 'UNKNOWN';
            $code = $msg['code'] ?? 'UNKNOWN';
            $errorMessages[] = "[{$source} - {$code}] {$msg['text']}";
        }
        if (! empty($errorMessages)) {
            throw new Shippo_ApiError(
                sprintf(
                    '%s%s%s',
                    __('Transaction unsuccessful.'),
                    PHP_EOL,
                    implode(PHP_EOL, $errorMessages)
                )
            );
        }

        return [];
    }

    /**
     * @throws Shippo_ApiError
     */
    public function createShippoManufacturerShipment(ManufacturerShipment $manufacturerShipment): array
    {
        $fromAddress = $this->mapToShippoAddress($manufacturerShipment->fromAddress);
        $toAddress = $this->mapToShippoAddress($manufacturerShipment->toAddress);

        $shippoFromAddress = $this->setFromAddress($fromAddress)->createShippoAddress('From');
        $shippoToAddress = $this->setToAddress($toAddress)->createShippoAddress('To');
        [$valid, $errorMessages, $hasUpsAddressError] = $this->checkAddressValid($shippoFromAddress['validation_results'], $shippoFromAddress['test'], false);
        if (! $valid) {
            if ($hasUpsAddressError) {
                Log::warning('UPS address_error on from-address, retrying with corrected address', [
                    'original_address' => $fromAddress,
                    'corrected_street1' => $shippoFromAddress['street1'],
                    'corrected_city' => $shippoFromAddress['city'],
                    'corrected_zip' => $shippoFromAddress['zip'],
                    'messages' => $errorMessages,
                ]);
                try {
                    $shippoFromAddress = $this->retryWithCorrectedAddress('From', $shippoFromAddress, $fromAddress);
                    Log::info('UPS from-address retry succeeded with corrected address', ['corrected_address' => $this->getFromAddress()]);
                } catch (Throwable $retryException) {
                    Log::error('UPS from-address retry also failed', [
                        'retry_error' => $retryException->getMessage(),
                        'original_messages' => $errorMessages,
                    ]);
                    $message = __('The shipping from address is invalid with the following messages').PHP_EOL;
                    foreach ($errorMessages as $errorMessage) {
                        $message .= $errorMessage['text'].PHP_EOL;
                    }
                    throw new RuntimeException($message);
                }
            } else {
                $message = __('The shipping from address is invalid with the following messages').PHP_EOL;
                foreach ($errorMessages as $errorMessage) {
                    $message .= $errorMessage['text'].PHP_EOL;
                }
                throw new RuntimeException($message);
            }
        }

        $this->_shippoService
            ->setShipmentFromAddress($shippoToAddress)
            ->setShipmentToAddress($shippoFromAddress)
            ->createParcel($manufacturerShipment->parcel);

        $orderNumber = null;
        $currency = null;
        $shippingCountry = $manufacturerShipment->fromAddress['country'];
        foreach ($manufacturerShipment->selectedPOs as $selectedPO) {
            if ($orderNumber === null) {
                $orderNumber = $selectedPO->upload->order->order_number;
                $currency = $selectedPO->upload->order->currency_code;
            }
            $this->_shippoService->createCustomsItem($selectedPO->upload);
        }

        // Make as return and bill to us
        $extra = [
            'is_return' => true,
            //            'billing' => [
            //                'account' => 'G2240C',
            //                'country' => 'NL',
            //                'type' => 'THIRD_PARTY',
            //                'zip' => $toAddress['zip'],
            //            ],
        ];

        $this->_shippoService
            ->createCustomsDeclaration([
                'exporter_reference' => $manufacturerShipment->id,
                'importer_reference' => $orderNumber,
                'currency' => $currency,
                // 'eori_number' => $this->generalSettings->eoriNumber,
            ])
            ->createShipment(null, $extra);
        $shippoShipment = $this->_shippoService->getShipment();
        //        dd($shippoShipment);
        $rate = $this->getCustomerShipmentRate($shippoShipment, $shippingCountry);

        if ($rate === null) {
            Log::info(print_r($shippoShipment, true));
            $errorMessages = [];
            foreach ($shippoShipment['messages'] as $message) {
                $errorMessages[] = $message['text'];
            }
            throw new Shippo_ApiError(
                sprintf(
                    '%s%s%s%s%s',
                    __('No rates found for this shipment.'),
                    PHP_EOL,
                    print_r($this->_shippoService->toArray(), true),
                    PHP_EOL,
                    implode(PHP_EOL, $errorMessages)
                )
            );
        }

        $this->_shippoService = $this->_shippoService
            ->createLabel($manufacturerShipment->id, $rate['object_id']);
        $transaction = $this->_shippoService->getTransaction();

        // Log::info(print_r($transaction, true));
        if ($transaction && $transaction['status'] === 'SUCCESS') {
            return $this->_shippoService->toArray();
        }

        $errorMessages = [];
        foreach ($transaction['messages'] as $message) {
            $errorMessages[] = $message['text'];
        }
        if (! empty($errorMessages)) {
            throw new Shippo_ApiError(
                sprintf(
                    '%s%s%s%s%s',
                    __('Transaction unsuccessful.'),
                    PHP_EOL,
                    print_r($this->_shippoService->toArray(), true),
                    PHP_EOL,
                    implode(PHP_EOL, $errorMessages)
                )
            );
        }

        return [];
    }

    public function createShippoPickup(Collection $customerShipments, array $params)
    {
        $params['transactions'] = $customerShipments->pluck('shippo_transaction_id')->toArray();
        $params['requested_start_time'] = str_replace('+00:00', 'Z', Carbon::parse($params['requested_start_time'])->setTimezone('UTC')->format('c'));
        $params['requested_end_time'] = str_replace('+00:00', 'Z', Carbon::parse($params['requested_end_time'])->setTimezone('UTC')->format('c'));

        $shippoPickup = $this->_shippoService
            ->setFromAddress($this->getFromAddress())
            ->createFromAddress()
            ->createPickup($params);
    }

    private function mapToShippoAddress(array $address): array
    {
        $transliteratedAddress = $this->_transliterationService->transliterateAddress($address);

        return [
            'name' => $transliteratedAddress['name'],
            'company' => ! empty($transliteratedAddress['company']) ? $transliteratedAddress['company'] : null,
            'street1' => $transliteratedAddress['address_line1'],
            'street2' => $transliteratedAddress['address_line2'],
            'city' => $transliteratedAddress['city'],
            'state' => $transliteratedAddress['state'] ?? null,
            'zip' => $address['postal_code'] ?? '',
            'country' => $address['country'],
            'email' => $address['email'] ?? '',
            'phone' => $address['phone'] ?? '',
        ];
    }

    private function mapDcDefaultToShippoAddress(): array
    {
        return [
            'name' => $this->dcSettings->name,
            'company' => $this->dcSettings->company,
            'street1' => $this->dcSettings->addressLine1,
            'street2' => $this->dcSettings->addressLine2,
            'city' => $this->dcSettings->city,
            'state' => $this->dcSettings->state,
            'zip' => $this->dcSettings->postalCode,
            'country' => $this->dcSettings->country,
            'email' => $this->dcSettings->email,
            'phone' => $this->dcSettings->phone,
        ];
    }

    /**
     * Pick the rate for a shipment: the service level configured on the logistics zone for the
     * carrier, otherwise the cheapest available rate.
     *
     * @param  mixed  $shippoShipment
     */
    private function getCustomerShipmentRate($shippoShipment, string $shippingCountry, ?string $carrier = null): mixed
    {
        $country = Country::with('logisticsZone')->where('alpha2', $shippingCountry)->first();
        $zone = $country?->logisticsZone;
        $serviceLevelToken = $carrier === ShippoCarriersEnum::FedEx->value
            ? $zone?->fedex_shipping_servicelevel_token
            : $zone?->shipping_servicelevel_token;

        $rates = [];
        foreach ($shippoShipment['rates'] ?? [] as $rate) {
            if ($serviceLevelToken && $rate['servicelevel']['token'] === $serviceLevelToken) {
                return $rate;
            }
            $rates[] = $rate;
        }

        if ($rates === []) {
            return null;
        }

        usort($rates, fn ($a, $b) => (float) $a['amount'] <=> (float) $b['amount']);

        if ($serviceLevelToken) {
            Log::warning('Configured shipping service level not offered by Shippo, using the cheapest rate', [
                'country' => $shippingCountry,
                'carrier' => $carrier,
                'logistics_zone_id' => $zone?->id,
                'configured_service_level_token' => $serviceLevelToken,
                'available_service_level_tokens' => array_map(fn ($rate) => $rate['servicelevel']['token'], $rates),
                'selected_service_level_token' => $rates[0]['servicelevel']['token'],
                'selected_amount' => $rates[0]['amount'],
            ]);
        }

        return $rates[0];
    }

    private function getServicelevelToken(string $shippingCountry): string
    {
        $country = Country::with('logisticsZone')->where('alpha2', $shippingCountry)->first();

        return $country->logisticsZone->shipping_servicelevel_token;
    }

    private function checkAddressValid($validation_results, bool $test = false, bool $frontend = true): array
    {
        $valid = 1;
        $errorMessages = [];
        $hasUpsAddressError = false;
        if (isset($validation_results['messages']) && $validation_results['messages']) {
            foreach ($validation_results['messages'] as $message) {
                if ($message['type'] === 'address_error') {
                    $valid = 0;
                    if (($message['source'] ?? '') === 'UPS') {
                        $hasUpsAddressError = true;
                    }
                }
                $errorMessages[] = [
                    'source' => $message['source'],
                    'code' => $message['code'],
                    'type' => $message['type'],
                    'text' => $message['text'],
                ];
            }
        }

        return [$valid, $errorMessages, $hasUpsAddressError];
    }

    private function extractCorrectedAddressFromShippoResponse(Shippo_Object $shippoAddress, array $originalMappedAddress): array
    {
        return [
            'name' => $originalMappedAddress['name'],
            'company' => $originalMappedAddress['company'],
            'street1' => $shippoAddress['street1'].(! empty($shippoAddress['street_no']) ? ' '.$shippoAddress['street_no'] : ''),
            'street2' => $originalMappedAddress['street2'],
            'city' => $shippoAddress['city'],
            'state' => $shippoAddress['state'],
            'zip' => $shippoAddress['zip'],
            'country' => $shippoAddress['country'],
            'email' => $originalMappedAddress['email'],
            'phone' => $originalMappedAddress['phone'],
        ];
    }

    private function retryWithCorrectedAddress(string $type, Shippo_Object $originalShippoAddress, array $originalMappedAddress): Shippo_Object
    {
        $correctedAddress = $this->extractCorrectedAddressFromShippoResponse($originalShippoAddress, $originalMappedAddress);
        $setMethod = 'set'.$type.'Address';

        return $this->$setMethod($correctedAddress)->createShippoAddress($type, false);
    }
}

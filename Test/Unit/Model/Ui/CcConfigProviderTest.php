<?php

namespace Omise\Payment\Test\Unit\Model\Ui;

use Magento\Payment\Model\CcConfig as MagentoCcConfig;
use Omise\Payment\Block\Adminhtml\System\Config\CardFormCustomization\Theme;
use Omise\Payment\Helper\OmiseHelper;
use Omise\Payment\Model\Capability;
use Omise\Payment\Model\Config\Cc;
use Omise\Payment\Model\Customer;
use Omise\Payment\Model\Ui\CcConfigProvider;
use PHPUnit\Framework\TestCase;

class CcConfigProviderTest extends TestCase
{
    /**
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::__construct
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::getConfig
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::getCards
     * @covers \Omise\Payment\Block\Adminhtml\System\Config\CardFormCustomization\Theme::getFormDesign
     * @covers \Omise\Payment\Block\Adminhtml\System\Config\CardFormCustomization\Theme::getDefaultFormDesign
     * @covers \Omise\Payment\Block\Adminhtml\System\Config\CardFormCustomization\Theme::getLightTheme
     */
    public function testGetConfigBuildsCreditCardCheckoutConfiguration(): void
    {
        $magentoCcConfig = $this->createMock(MagentoCcConfig::class);
        $magentoCcConfig->method('getCcMonths')->willReturn([1 => 'January']);
        $magentoCcConfig->method('getCcYears')->willReturn([2027 => '2027']);

        $omiseCcConfig = $this->createMock(Cc::class);
        $omiseCcConfig->method('getCardThemeConfig')->willReturn(null);
        $omiseCcConfig->method('getCardTheme')->willReturn('light');
        $omiseCcConfig->method('getSupportedCardIcons')->willReturn(['visa', 'mastercard', 'amex']);
        $omiseCcConfig->method('getPublicKey')->willReturn('pkey_test_123');
        $omiseCcConfig->method('getStoreLocale')->willReturn('en');

        $customer = $this->createMock(Customer::class);
        $customer->method('isLoggedIn')->willReturn(true);
        $customer->method('getMagentoCustomerId')->willReturn(42);
        $customer->method('getId')->willReturn('cus_123');
        $customer->method('cards')->with(['order' => 'reverse_chronological'])->willReturn([
            'data' => [
                ['id' => 'card_123', 'brand' => 'Visa', 'last_digits' => '4242'],
            ],
        ]);

        $capability = $this->createMock(Capability::class);
        $capability->method('getCardBrands')->willReturn(['visa', 'mastercard']);

        $omiseHelper = $this->createMock(OmiseHelper::class);
        $omiseHelper->method('normalizeCardBrands')->with(['visa', 'mastercard'])
            ->willReturn(['visa', 'mastercard']);

        $provider = new CcConfigProvider(
            $magentoCcConfig,
            $omiseCcConfig,
            $customer,
            $capability,
            $omiseHelper
        );

        $result = $provider->getConfig();

        $this->assertSame([1 => 'January'], $result['payment']['ccform']['months'][Cc::CODE]);
        $this->assertSame([2027 => '2027'], $result['payment']['ccform']['years'][Cc::CODE]);
        $this->assertSame('pkey_test_123', $result['payment'][Cc::CODE]['publicKey']);
        $this->assertTrue($result['payment'][Cc::CODE]['isCustomerLoggedIn']);
        $this->assertSame('en', $result['payment'][Cc::CODE]['locale']);
        $this->assertSame('light', $result['payment'][Cc::CODE]['theme']);
        $this->assertSame(['visa', 'mastercard'], $result['payment'][Cc::CODE]['supported_card_icons']);
        $this->assertSame([
            ['value' => 'card_123', 'label' => 'Visa **** 4242'],
        ], $result['payment'][Cc::CODE]['cards']);
    }

    /**
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::__construct
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::getCards
     */
    public function testGetCardsReturnsEmptyWhenCustomerIsNotLoggedIn(): void
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getMagentoCustomerId')->willReturn(null);

        $provider = new CcConfigProvider(
            $this->createMock(MagentoCcConfig::class),
            $this->createMock(Cc::class),
            $customer,
            $this->createMock(Capability::class),
            $this->createMock(OmiseHelper::class)
        );

        $this->assertSame([], $provider->getCards());
    }

    /**
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::__construct
     * @covers \Omise\Payment\Model\Ui\CcConfigProvider::getCards
     */
    public function testGetCardsReturnsEmptyWhenCustomerHasNoSavedCards(): void
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getMagentoCustomerId')->willReturn(42);
        $customer->method('getId')->willReturn('cus_123');
        $customer->method('cards')->with(['order' => 'reverse_chronological'])->willReturn([]);

        $provider = new CcConfigProvider(
            $this->createMock(MagentoCcConfig::class),
            $this->createMock(Cc::class),
            $customer,
            $this->createMock(Capability::class),
            $this->createMock(OmiseHelper::class)
        );

        $this->assertSame([], $provider->getCards());
    }
}

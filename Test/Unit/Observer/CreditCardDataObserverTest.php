<?php

namespace Omise\Payment\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Payment\Model\InfoInterface;
use Omise\Payment\Gateway\Request\CreditCardBuilder;
use Omise\Payment\Model\Customer;
use Omise\Payment\Observer\CreditCardDataObserver;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Omise\Payment\Observer\CreditCardDataObserver
 * @covers \Omise\Payment\Gateway\Request\CreditCardBuilder
 */
class CreditCardDataObserverTest extends TestCase
{
    private $customer;
    private $payment;
    private $information = [];

    protected function setUp(): void
    {
        $this->customer = $this->createMock(Customer::class);
        $this->payment = $this->createMock(InfoInterface::class);
        $this->payment->method('setAdditionalInformation')->willReturnCallback(function ($key, $value) {
            $this->information[$key] = $value;
        });
        $this->payment->method('unsAdditionalInformation')->willReturnCallback(function ($key) {
            unset($this->information[$key]);
        });
        $this->payment->method('getAdditionalInformation')->willReturnCallback(function ($key) {
            return $this->information[$key] ?? null;
        });
    }

    private function assign(array $additionalData)
    {
        $event = new Event([
            'data' => new DataObject(['additional_data' => $additionalData]),
            'payment_model' => $this->payment
        ]);
        (new CreditCardDataObserver($this->customer))->execute(new Observer(['event' => $event]));
    }

    private function build($manualCapture = false)
    {
        $subject = $this->createMock(PaymentDataObjectInterface::class);
        $subject->method('getPayment')->willReturn($this->payment);
        return (new CreditCardBuilder($manualCapture))->build(['payment' => $subject]);
    }

    public function testGuestTokenReplacesPreviousSelectionAndIgnoresReservedFields()
    {
        $this->information = ['charge_id' => 'old', 'customer' => 'old', 'omise_card' => 'old'];
        $this->assign([
            'omise_card_token' => 'token',
            'customer' => 'submitted',
            'card' => 'submitted',
            'charge_id' => 'submitted'
        ]);
        self::assertSame(['card' => 'token'], $this->build());
    }

    /** @dataProvider invalidGuestSelections */
    public function testRejectsInvalidGuestSelection(array $data)
    {
        $this->customer->expects(self::never())->method('addCard');
        $this->expectException(LocalizedException::class);
        $this->assign($data);
    }

    public static function invalidGuestSelections()
    {
        return [
            'customer alone' => [['customer' => 'submitted']],
            'saved card' => [['omise_card' => 'selected']],
            'save card' => [['omise_card_token' => 'token', 'omise_save_card' => true]]
        ];
    }

    public function testSavedCardUsesSessionCustomer()
    {
        $this->customer->method('isLoggedIn')->willReturn(true);
        $this->customer->method('getId')->willReturn('session');
        $this->assign(['customer' => 'submitted', 'omise_card' => 'selected']);
        self::assertSame(['customer' => 'session', 'card' => 'selected'], $this->build());
    }

    public function testSaveNewCardUsesCardReturnedForSessionCustomer()
    {
        $this->customer->method('isLoggedIn')->willReturn(true);
        $this->customer->expects(self::once())->method('addCard')->with('token')->willReturnSelf();
        $this->customer->method('getLatestCard')->willReturn(['id' => 'new']);
        $this->customer->method('getId')->willReturn('session');
        $this->assign(['omise_card_token' => 'token', 'omise_save_card' => true]);
        self::assertSame(['customer' => 'session', 'card' => 'new'], $this->build());
    }

    public function testBuilderRejectsPreviouslyStoredCustomerWithoutCard()
    {
        $this->information = ['customer' => 'old'];
        $this->expectException(LocalizedException::class);
        $this->build();
    }

    public function testCheckoutIgnoresPreviouslyStoredChargeId()
    {
        $this->information = ['charge_id' => 'old', 'omise_card_token' => 'token'];
        self::assertSame(['card' => 'token'], $this->build());
    }

    public function testManualCaptureUsesChargeRecordedOnOrderPayment()
    {
        $this->information = ['charge_id' => 'authorized'];
        self::assertSame(['charge_id' => 'authorized'], $this->build(true));
    }
}

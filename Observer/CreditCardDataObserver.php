<?php
namespace Omise\Payment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Magento\Quote\Api\Data\PaymentInterface;
use Omise\Payment\Model\Customer;

class CreditCardDataObserver extends AbstractDataAssignObserver
{
    /**
     * @var string
     */
    const TOKEN         = 'omise_card_token';
    const CARD          = 'omise_card';
    const REMEMBER_CARD = 'omise_save_card';
    const CUSTOMER      = 'customer';
    const CHARGE_ID     = 'charge_id';

    /**
     * @var Omise\Payment\Model\Customer
     */
    protected $customer;

    public function __construct(Customer $customer)
    {
        $this->customer = $customer;
    }

    /**
     * Handle 'payment_method_assign_data_omise_cc' event.
     *
     * @param  \Magento\Framework\Event\Observer $observer
     *
     * @return void
     *
     * @see    etc/events.xml
     * @see    Magento\Payment\Model\Method\AbstractMethod::assignData()
     */
    public function execute(Observer $observer)
    {
        $dataObject     = $this->readDataArgument($observer);
        $additionalData = $dataObject->getData(PaymentInterface::KEY_ADDITIONAL_DATA);

        $selection = $this->getCardSelection(is_array($additionalData) ? $additionalData : []);

        // Replace the previous checkout selection when Magento reuses a quote payment.
        $payment = $this->readPaymentModelArgument($observer);
        foreach ([self::TOKEN, self::CARD, self::CUSTOMER, self::REMEMBER_CARD, self::CHARGE_ID] as $key) {
            $payment->unsAdditionalInformation($key);
        }
        foreach ($selection as $key => $value) {
            $payment->setAdditionalInformation($key, $value);
        }
    }

    private function getCardSelection(array $data)
    {
        $card = $data[self::CARD] ?? null;
        $token = $data[self::TOKEN] ?? null;
        $remember = !empty($data[self::REMEMBER_CARD]);

        if (!$remember && empty($card)) {
            if (!is_string($token) || trim($token) === '') {
                throw new LocalizedException(__('Please enter a card to complete the payment.'));
            }
            return [self::TOKEN => $token];
        }

        if (!$this->customer->isLoggedIn()) {
            throw new LocalizedException(__('Please sign in to use a saved card.'));
        }

        $customer = $this->customer;
        if ($remember) {
            if (!is_string($token) || trim($token) === '') {
                throw new LocalizedException(__('Please enter a card to save it.'));
            }
            $customer = $customer->addCard($token);
            $card = $customer->getLatestCard()['id'] ?? null;
        }

        $customerId = $customer->getId();
        if (!$customerId || !is_string($card) || trim($card) === '') {
            throw new LocalizedException(__('Please select a saved card or enter a new card.'));
        }
        return [self::CUSTOMER => $customerId, self::CARD => $card, self::REMEMBER_CARD => $remember];
    }
}

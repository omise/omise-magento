<?php
namespace Omise\Payment\Gateway\Request;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Omise\Payment\Observer\CreditCardDataObserver;

class CreditCardBuilder implements BuilderInterface
{
    /**
     * @var string
     */
    const CARD      = 'card';
    const CUSTOMER  = 'customer';
    const CHARGE_ID = 'charge_id';

    private $manualCapture;

    public function __construct($manualCapture = false)
    {
        $this->manualCapture = $manualCapture;
    }

    /**
     * @param  array $buildSubject
     *
     * @return array
     */
    public function build(array $buildSubject)
    {
        $payment = SubjectReader::readPayment($buildSubject);
        $method  = $payment->getPayment();

        if ($this->manualCapture && ($chargeId = $method->getAdditionalInformation(CreditCardDataObserver::CHARGE_ID))) {
            return [self::CHARGE_ID => $chargeId];
        }

        $customer = $method->getAdditionalInformation(CreditCardDataObserver::CUSTOMER);
        if ($customer) {
            $card = $method->getAdditionalInformation(CreditCardDataObserver::CARD);
            if (!is_string($card) || trim($card) === '') {
                throw new LocalizedException(__('Please select a saved card or enter a new card.'));
            }
            return [self::CUSTOMER => $customer, self::CARD => $card];
        }

        $token = $method->getAdditionalInformation(CreditCardDataObserver::TOKEN);
        if (!is_string($token) || trim($token) === '') {
            throw new LocalizedException(__('Please enter a card to complete the payment.'));
        }
        return [self::CARD => $token];
    }
}

<?php

namespace Omise\Payment\Observer\WebhookObserver;

use Magento\Framework\Event\Observer;
use Omise\Payment\Model\Api\Event as ApiEvent;
use Omise\Payment\Model\Order;
use Omise\Payment\Helper\OmiseEmailHelper as EmailHelper;
use Omise\Payment\Helper\OmiseHelper as Helper;
use Omise\Payment\Model\Config\Config;
use Magento\Sales\Model\Order as MagentoOrder;
use Omise\Payment\Observer\WebhookObserver\WebhookObserver;
use Magento\Sales\Model\Order\Payment\Transaction;

class WebhookCompleteObserver extends WebhookObserver
{
    /**
     * @param \Omise\Payment\Model\Api\Event $apiEvent;
     * @param \Omise\Payment\Model\Order $order
     * @param \Omise\Payment\Helper\OmiseEmailHelper $emailHelper
     * @param \Omise\Payment\Helper\OmiseHelper $helper
     * @param \Omise\Payment\Model\Config\Config $config
     */
    public function __construct(
        ApiEvent $apiEvent,
        Order $order,
        EmailHelper $emailHelper,
        Helper $helper,
        Config $config
    ) {
        parent::__construct($apiEvent, $order, $config);
        $this->emailHelper = $emailHelper;
        $this->helper = $helper;
    }

    /**
     * @param Magento\Framework\Event\Observer $observer
     */
    public function execute(Observer $observer)
    {
        if (!$this->setUpExecute($observer)) {
            return;
        }

        $isPaymentPending = $this->orderData->getState() === MagentoOrder::STATE_PENDING_PAYMENT;
        $isOrderProcessing = $this->orderData->getState() === MagentoOrder::STATE_PROCESSING && $this->orderData->getTotalDue() > 0;

        if ($this->orderData->isPaymentReview() || $isPaymentPending || $isOrderProcessing) {
            if ($this->charge->isFailed()) {
                $this->cancelOrder();
                return;
            }

            // Successful payment
            if ($this->charge->isSuccessful()) {
                $this->processOrder();
            }

            return;
        }

        // To handle the situation where charge is manually updated as successful
        // from Omise dashboard after the order is canceled.
        if ($this->orderData->getState() === MagentoOrder::STATE_CANCELED && $this->charge->isSuccessful()) {
            $this->processCancelledOrder();
        }
    }

    /**
     * Add transaction comments to the order with message for authorise or capture
     *
     * @param boolean $isCaptured
     * @param string $amount
     */
    private function transactionCommentToOrder(bool $isCaptured, string $amount, ?string $sessionId = null)
    {
        if ($isCaptured) {
            $transaction = $this->payment->addTransaction(Transaction::TYPE_PAYMENT, $this->invoice);
            $comment = __('Amount of %1 has been paid via Omise Gateway.', $amount);
        } else {
            $transaction = $this->payment->addTransaction(Transaction::TYPE_AUTH, $this->invoice);
            $comment = __('Authorized amount of %1 via Omise Gateway (3-D Secure payment).', $amount);
        }

        if ($sessionId) {
            $transaction->setAdditionalInformation(
                Transaction::RAW_DETAILS,
                $this->helper->getChargeTransactionDetails($this->charge, $sessionId)
            );
        }

        $this->payment->addTransactionCommentsToOrder($transaction, $comment);
    }

    /**
     * Complete the transaction and set order status as processing
     *
     * @param bool $isCaptured Is capture pending
     */
    private function processOrder($isCaptured = true)
    {
        // Update order state and status.
        $this->orderData->setState(MagentoOrder::STATE_PROCESSING);
        $defaultStatus = $this->orderData->getConfig()->getStateDefaultStatus(MagentoOrder::STATE_PROCESSING);
        $this->orderData->setStatus($defaultStatus);

        $this->invoice = $this->helper->createInvoiceAndMarkAsPaid(
            $this->orderData,
            $this->charge->id,
            $isCaptured
        );

        // Set the charge transaction IDs for UPA payments created through a checkout session.
        $sessionId = $this->payment->getAdditionalInformation('session_id');
        if ($sessionId) {
            $this->payment->setTransactionId($this->charge->id);
            $this->payment->setLastTransId($this->charge->id);
            $this->payment->setAdditionalInformation('charge_id', $this->charge->id);
        }

        $this->emailHelper->sendInvoiceAndConfirmationEmails($this->orderData);

        // addTransactionCommentsToOrder with message for authorise or capture
        $amount = $isCaptured ? $this->invoice->getBaseGrandTotal() : $this->orderData->getTotalDue();
        $this->transactionCommentToOrder(
            $isCaptured,
            $this->orderData->getBaseCurrency()->formatTxt($amount),
            $sessionId
        );

        $this->orderData->save();
    }

    /**
     * Reverse the item status to ordered and process the order. Not reversing the item status
     * changes the order status to closed/complete even if we set it to be processing
     *
     * @param OmiseHelper $helper
     * @param OmiseEmailHelper $emailHelper
     */
    private function processCancelledOrder()
    {
        $this->reverseCancelledItems();
        $this->processOrder();
    }

    /**
     * Setting the item status from cancelled to ordered to properly set the order status
     *
     * @return void
     */
    private function reverseCancelledItems()
    {
        $items = $this->orderData->getAllItems();

        foreach ($items as $item) {
            $item->setQtyCanceled(0);
            $item->save();
        }
    }

    /**
     * Cancel the order by registering payment failure message
     */
    private function cancelOrder()
    {
        if ($this->orderData->hasInvoices()) {
            $this->invoice = $this->orderData->getInvoiceCollection()->getLastItem();
            $this->invoice->cancel();
            $this->orderData->addRelatedObject($this->invoice);
        }

        $orderMessage = __(
            'Payment failed. %1, please contact our support if you have any questions.',
            ucfirst($this->charge->failure_message)
        );
        $this->orderData->registerCancellation($orderMessage)->save();
    }
}

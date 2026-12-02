<?php declare(strict_types=1);

namespace MoptAvalara6\Subscriber;

use Monolog\Level;
use MoptAvalara6\Bootstrap\Form;
use MoptAvalara6\Service\LogHelper;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Order\OrderEvents;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use MoptAvalara6\Adapter\AvalaraSDKAdapter;
use Shopware\Core\Framework\Context;

class OrderChangesSubscriber implements EventSubscriberInterface
{
    private SystemConfigService $systemConfigService;

    private EntityRepository $orderRepository;

    /**
     * @param SystemConfigService $systemConfigService
     * @param EntityRepository $orderRepository
     */
    public function __construct(
        SystemConfigService $systemConfigService,
        EntityRepository $orderRepository
    )
    {
        $this->systemConfigService = $systemConfigService;
        $this->orderRepository = $orderRepository;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            OrderEvents::ORDER_WRITTEN_EVENT => 'onOrderWritten',
        ];
    }

    /**
     * @param EntityWrittenEvent $event
     * @return void
     * @throws \Doctrine\DBAL\Driver\Exception
     * @throws \Doctrine\DBAL\Exception
     */
    public function onOrderWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            $payload = $result->getPayload();
            if (is_array($payload) && array_key_exists('stateId', $payload)) {
                $this->processOrder($payload, $event->getContext());
            }
        }
    }

    /**
     * @param array $payload
     * @param Context $context
     * @return void
     * @throws \Doctrine\DBAL\Driver\Exception
     * @throws \Doctrine\DBAL\Exception
     */
    private function processOrder(array $payload, Context $context)
    {
        if (!$order = $this->getOrder($payload['id'], $context)){
            return;
        }

        if (!$docCode = $order->getOrderNumber()){
            return;
        }

        $adapter = new AvalaraSDKAdapter($this->systemConfigService, $order->getSalesChannelId());

        $country = $order->getDeliveries()?->first()?->getShippingOrderAddress()?->getCountry();
        if ($country === null) {
            return;
        }
        if (!$adapter->getFactory('AddressFactory')->checkCountryRestriction($country->getIso3())) {
            return;
        }

        $cancelStatus = $adapter->getPluginConfig(Form::CANCEL_ORDER_STATUS_FIELD);
        $refundStatus = $adapter->getPluginConfig(Form::REFUND_ORDER_STATUS_FIELD);

        $newOrderStatus = $payload['stateId'];
        switch ($newOrderStatus) {
            case $cancelStatus:
            {
                $this->processAvalaraTax($docCode, $order->getSalesChannelId(), 'CancelOrder', $order->getOrderDate());
                break;
            }
            case $refundStatus:
            {
                $this->processAvalaraTax($docCode, $order->getSalesChannelId(), 'RefundOrder', $order->getOrderDate());
                break;
            }
            default :
            {
                break;
            }
        }
    }

    /**
     * @param string $orderId
     * @param Context $context
     * @return OrderEntity|mixed
     */
    private function getOrder(string $orderId, Context $context)
    {
        $criteria = new Criteria([$orderId]);
        $criteria->addAssociation('deliveries.shippingOrderAddress.country');
        $orders = $this->orderRepository->search($criteria, $context);
        /* @var $order OrderEntity */
        foreach ($orders->getElements() as $order) {
            return $order;
        }
        LogHelper::addLog(Level::Error, "There is no order with id = $orderId");
        return false;
    }

    /**
     * @param string $docCode
     * @param string $salesChannelId
     * @param string $service
     * @return void
     */
    private function processAvalaraTax(string $docCode, string $salesChannelId, string $service, \DateTimeInterface $date)
    {
        $adapter = new AvalaraSDKAdapter($this->systemConfigService, $salesChannelId);
        $service = $adapter->getService($service);
        $service->processTransaction($docCode, $date);
    }
}

<?php declare(strict_types=1);

namespace MoptAvalara6\Subscriber;

use Monolog\Level;
use MoptAvalara6\Bootstrap\Form;
use MoptAvalara6\Service\LogHelper;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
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
        // Local fix: react to real order status transitions only. The previous
        // OrderEvents::ORDER_WRITTEN_EVENT listener fired on every order write that
        // contained the current stateId (e.g. the admin reloading/saving the order
        // after "Update status"), which sent duplicate void/refund calls to Avalara.
        return [
            StateMachineTransitionEvent::class => 'onStateTransition',
        ];
    }

    /**
     * @param StateMachineTransitionEvent $event
     * @return void
     * @throws \Doctrine\DBAL\Driver\Exception
     * @throws \Doctrine\DBAL\Exception
     */
    public function onStateTransition(StateMachineTransitionEvent $event): void
    {
        // Only the order status is configurable for cancel/refund (state machine "order.state"),
        // payment and delivery transitions are ignored.
        if ($event->getEntityName() !== OrderDefinition::ENTITY_NAME) {
            return;
        }

        $toStateId = $event->getToPlace()->getId();
        if ($event->getFromPlace()->getId() === $toStateId) {
            return;
        }

        $this->processOrder(
            [
                'id' => $event->getEntityId(),
                'stateId' => $toStateId,
            ],
            $event->getContext()
        );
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

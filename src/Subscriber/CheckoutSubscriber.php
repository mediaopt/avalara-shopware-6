<?php declare(strict_types=1);

namespace MoptAvalara6\Subscriber;

use Avalara\CreateTransactionModel;
use Monolog\Level;
use MoptAvalara6\Adapter\AvalaraSDKAdapter;
use MoptAvalara6\Service\GetTax;
use MoptAvalara6\Service\LogHelper;
use MoptAvalara6\Service\SessionService;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Kernel;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use MoptAvalara6\Bootstrap\Form;
use Avalara\DocumentType;

class CheckoutSubscriber implements EventSubscriberInterface
{
    private SystemConfigService $systemConfigService;

    private Session $session;

    private EntityRepository $categoryRepository;

    /**
     * @param SystemConfigService $systemConfigService
     * @param EntityRepository $categoryRepository
     */
    public function __construct(
        SystemConfigService $systemConfigService,
        EntityRepository $categoryRepository
    )
    {
        $this->systemConfigService = $systemConfigService;
        $this->categoryRepository = $categoryRepository;
        $this->session = new SessionService();
    }

    /**
     * @return array[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutOrderPlacedEvent::class => ['makeAvalaraCommitCall', 1]
        ];
    }

    /**
     * @param CheckoutOrderPlacedEvent $event
     * @return void
     */
    public function makeAvalaraCommitCall(CheckoutOrderPlacedEvent $event): void
    {
        $salesChannelId = $event->getSalesChannelId();
        $adapter = new AvalaraSDKAdapter($this->systemConfigService, $salesChannelId);
        if ($adapter->getPluginConfig(Form::SEND_GET_TAX_ONLY)) {
            return;
        }

        $sessionModel = $this->session->getValue(Form::SESSION_AVALARA_MODEL, $adapter);

        if (!empty($sessionModel)) {
            $orderNumber = $event->getOrder()->getOrderNumber();
            /* @var CreateTransactionModel */
            $avalaraRequestModel = unserialize($sessionModel);
            $avalaraRequestModel->commit = true;
            $avalaraRequestModel->code = $orderNumber;
            $avalaraRequestModel->type = DocumentType::C_SALESINVOICE;

            $service = $adapter->getService('GetTax');
            $result = $service->calculate($avalaraRequestModel);

            if (!is_object($result)) {
                LogHelper::addLog(Level::Error, 'Unexpected response from Avalara.', $result);
            } else {
                if (is_null($result->code)) {
                    LogHelper::addLog(Level::Error, 'Can not get tax document code from Avalara response.', $result);
                } elseif ($result->code != $orderNumber) {
                    LogHelper::addLog(Level::Error, "Tax code ({$result->code}) is not the same as order number {$orderNumber}", $result);
                }
            }

            $this->cleanSession($adapter);
        } else {
            $order = $event->getOrder();
            $orderNumber = $order->getOrderNumber();
            $customer = $order->getOrderCustomer()->getCustomer();

            $customerCode = GetTax::getCustomerCode($customer);
            $entityUseCode = GetTax::getEntityUseCode($customer);
            $currencyIso = $order->getCurrency()->getIsoCode();
            $taxIncluded = $this->isTaxIncluded($customer);
            $context = $event->getContext();

            $customerAddress = $order->getDeliveries()->getShippingAddress()->first();

            if ($customerAddress === null || $customerAddress->getCountry() === null) {
                return;
            }
            $shippingCountryIso3 = $customerAddress->getCountry()->getIso3();
            if (!$adapter->getFactory('AddressFactory')->checkCountryRestriction($shippingCountryIso3)) {
                return;
            }
            $lineItems = $order->getLineItems()->getElements();
            $shippingMethod = $order->getDeliveries()->first()->getShippingMethod();
            $shippingPrice = $order->getShippingCosts()->getUnitPrice();

            $avalaraRequestModel = $adapter->getFactory('TransactionModelFactory')
                ->build(
                    $customerAddress,
                    $lineItems,
                    $shippingMethod,
                    $shippingPrice,
                    $customerCode,
                    $currencyIso,
                    $taxIncluded,
                    $this->categoryRepository,
                    $context,
                    true,
                    $entityUseCode
                );

            $avalaraRequestModel->code = $orderNumber;
            $avalaraRequestModel->type = DocumentType::C_SALESINVOICE;

            $service = $adapter->getService('GetTax');
            $result = $service->calculate($avalaraRequestModel);

            if (!is_object($result)) {
                LogHelper::addLog(Level::Error, 'Unexpected response from Avalara.', $result);
            } else {
                if (is_null($result->code)) {
                    LogHelper::addLog(Level::Error, 'Can not get tax document code from Avalara response.', $result);
                } elseif ($result->code != $orderNumber) {
                    LogHelper::addLog(Level::Error, "Tax code ({$result->code}) is not the same as order number {$orderNumber}", $result);
                }
            }
        }
    }

    /**
     * @param CustomerEntity $customer
     * @return bool
     * @throws \Doctrine\DBAL\Driver\Exception
     * @throws \Doctrine\DBAL\Exception
     */
    private function isTaxIncluded(CustomerEntity $customer): bool
    {
        $isTaxIncluded = Kernel::getConnection()->createQueryBuilder()
            ->select('display_gross')
            ->from('customer_group')
            ->where('id = UNHEX(:groupId)')
            ->setParameter('groupId', $customer->getGroupId())
            ->executeQuery()
            ->fetchAssociative();

        return $isTaxIncluded['display_gross'] == false;
    }

    /**
     * @param AvalaraSDKAdapter $adapter
     * @return void
     */
    private function cleanSession(AvalaraSDKAdapter $adapter)
    {
        foreach (Form::SESSION_KEYS as $key) {
            $this->session->setValue($key, null, $adapter);
        }
    }
}

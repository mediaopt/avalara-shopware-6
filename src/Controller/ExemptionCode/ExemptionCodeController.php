<?php

namespace MoptAvalara6\Controller\ExemptionCode;

use MoptAvalara6\Adapter\AvalaraSDKAdapter;
use MoptAvalara6\Bootstrap\Form;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SystemConfig\SystemConfigService;

#[Route(defaults: ['_routeScope' => ['api']])]
class ExemptionCodeController extends AbstractController
{
    private SystemConfigService $systemConfigService;
    private EntityRepository $salesChannelRepository;

    public function __construct(SystemConfigService $systemConfigService, EntityRepository $salesChannelRepository)
    {
        $this->systemConfigService = $systemConfigService;
        $this->salesChannelRepository = $salesChannelRepository;
    }

    #[Route(
        path: '/api/_action/avalara-exemption-code/list',
        name: 'api.action.avalara-exemption-code.list',
        methods: ['POST']
    )]
    public function list(Request $request): JsonResponse
    {
        $rawChannelId = $request->request->get('salesChannelId');
        $salesChannelId = ($rawChannelId === null || $rawChannelId === 'null') ? null : $rawChannelId;

        $salesChannelId = $this->resolveCredentialsSalesChannelId($salesChannelId);

        try {
            $adapter = new AvalaraSDKAdapter($this->systemConfigService, $salesChannelId);
            $client = $adapter->getAvaTaxClient();

            $response = $client->listEntityUseCodes(null, null, null, 'code ASC');

            if (is_string($response)) {
                return new JsonResponse(['success' => false, 'exemptionCodes' => [], 'message' => $response]);
            }

            $exemptionCodes = [];
            if (!empty($response->value)) {
                foreach ($response->value as $item) {
                    $exemptionCodes[] = [
                        'value' => $item->code,
                        'label' => $item->code . ' — ' . $item->name,
                    ];
                }
            }

            return new JsonResponse(['success' => true, 'exemptionCodes' => $exemptionCodes]);
        } catch (\Exception $e) {
            return new JsonResponse(['success' => false, 'exemptionCodes' => [], 'message' => $e->getMessage()]);
        }
    }

    private function resolveCredentialsSalesChannelId(?string $salesChannelId): ?string
    {
        if ($salesChannelId !== null) {
            return $salesChannelId;
        }

        $globalAccount = $this->systemConfigService->get(Form::ACCOUNT_NUMBER_FIELD, null);
        $globalLicense = $this->systemConfigService->get(Form::LICENSE_KEY_FIELD, null);

        if (!empty($globalAccount) && !empty($globalLicense)) {
            return null;
        }

        $salesChannels = $this->salesChannelRepository->search(new Criteria(), Context::createDefaultContext());

        foreach ($salesChannels->getEntities() as $salesChannel) {
            $channelId = $salesChannel->getId();
            $account = $this->systemConfigService->get(Form::ACCOUNT_NUMBER_FIELD, $channelId);
            $license = $this->systemConfigService->get(Form::LICENSE_KEY_FIELD, $channelId);

            if (!empty($account) && !empty($license)) {
                return $channelId;
            }
        }

        return null;
    }
}

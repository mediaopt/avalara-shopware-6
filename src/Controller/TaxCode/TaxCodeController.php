<?php

namespace MoptAvalara6\Controller\TaxCode;

use MoptAvalara6\Adapter\AvalaraSDKAdapter;
use MoptAvalara6\Service\SalesChannel;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;

#[Route(defaults: ['_routeScope' => ['api']])]
class TaxCodeController extends AbstractController
{
    private const MAX_RESULTS = 500;

    private SystemConfigService $systemConfigService;
    private EntityRepository $salesChannelRepository;

    public function __construct(SystemConfigService $systemConfigService, EntityRepository $salesChannelRepository)
    {
        $this->systemConfigService = $systemConfigService;
        $this->salesChannelRepository = $salesChannelRepository;
    }

    #[Route(
        path: '/api/_action/avalara-tax-code/list',
        name: 'api.action.avalara-tax-code.list',
        methods: ['POST']
    )]
    public function list(Request $request): JsonResponse
    {
        $rawChannelId = $request->request->get('salesChannelId');
        $salesChannelId = ($rawChannelId === null || $rawChannelId === 'null') ? null : $rawChannelId;
        $filter = $request->request->get('filter');

        $salesChannelId = SalesChannel::resolveCredentialsSalesChannelId($this->systemConfigService, $this->salesChannelRepository, $salesChannelId);

        try {
            $adapter = new AvalaraSDKAdapter($this->systemConfigService, $salesChannelId);
            $client = $adapter->getAvaTaxClient();

            $avalaraFilter = null;
            if (!empty($filter)) {
                $escaped = str_replace("'", "\\'", $filter);
                $avalaraFilter = "taxCode startsWith '{$escaped}' OR description contains '{$escaped}'";
            }

            $response = $client->listTaxCodes($avalaraFilter, self::MAX_RESULTS, null, 'taxCode ASC');

            if (is_string($response)) {
                return new JsonResponse(['success' => false, 'taxCodes' => [], 'message' => $response]);
            }

            $taxCodes = [];
            if (!empty($response->value)) {
                foreach ($response->value as $taxCode) {
                    if (isset($taxCode->isActive) && $taxCode->isActive === false) {
                        continue;
                    }
                    $taxCodes[] = [
                        'value' => $taxCode->taxCode,
                        'label' => $taxCode->taxCode . ' — ' . $taxCode->description,
                    ];
                }
            }

            return new JsonResponse(['success' => true, 'taxCodes' => $taxCodes]);
        } catch (\Exception $e) {
            return new JsonResponse(['success' => false, 'taxCodes' => [], 'message' => $e->getMessage()]);
        }
    }

}
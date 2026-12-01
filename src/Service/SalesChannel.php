<?php

namespace MoptAvalara6\Service;

use MoptAvalara6\Bootstrap\Form;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class SalesChannel
{
    /**
     * @param SystemConfigService $systemConfigService
     * @param EntityRepository $salesChannelRepository
     * @param string|null $salesChannelId
     * @return string|null
     */
    public static function resolveCredentialsSalesChannelId(
        SystemConfigService $systemConfigService,
        EntityRepository $salesChannelRepository,
        ?string $salesChannelId
    ): ?string {
        if ($salesChannelId !== null) {
            return $salesChannelId;
        }

        $globalAccount = $systemConfigService->get(Form::ACCOUNT_NUMBER_FIELD, null);
        $globalLicense = $systemConfigService->get(Form::LICENSE_KEY_FIELD, null);

        if (!empty($globalAccount) && !empty($globalLicense)) {
            return null;
        }

        $salesChannels = $salesChannelRepository->search(new Criteria(), Context::createDefaultContext());

        foreach ($salesChannels->getEntities() as $channel) {
            $channelId = $channel->getId();
            $account = $systemConfigService->get(Form::ACCOUNT_NUMBER_FIELD, $channelId);
            $license = $systemConfigService->get(Form::LICENSE_KEY_FIELD, $channelId);

            if (!empty($account) && !empty($license)) {
                return $channelId;
            }
        }

        return null;
    }
}

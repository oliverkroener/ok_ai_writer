<?php

declare(strict_types=1);

namespace OliverKroener\OkAiWriter\Service;

use OliverKroener\OkAiWriter\Domain\Repository\AiWriterConfigurationRepository;

/**
 * Resolves which ok_ai_base endpoint the AI Writer should use for a site.
 * The actual model credentials are owned by ok_ai_base; this only carries
 * the per-site endpoint *selection* (empty = use the site's default endpoint).
 */
class ConfigurationService
{
    public function __construct(
        private readonly AiWriterConfigurationRepository $configurationRepository,
    ) {}

    public function getSelectedAlias(int $siteRootPageId = 0): string
    {
        if ($siteRootPageId <= 0) {
            return '';
        }

        return $this->configurationRepository->findEndpointAlias($siteRootPageId);
    }
}

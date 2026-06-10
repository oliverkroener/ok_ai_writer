<?php

declare(strict_types=1);

namespace OliverKroener\OkAiWriter\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Stores only which ok_ai_base endpoint a site selects for the AI Writer.
 * All model credentials live in ok_ai_base.
 */
class AiWriterConfigurationRepository
{
    private const TABLE = 'tx_okaiwriter_configuration';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * The selected endpoint alias for a site, or '' when none is selected
     * (callers then fall back to the site's default endpoint).
     */
    public function findEndpointAlias(int $siteRootPageId): string
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $qb->getRestrictions()->removeAll();
        $alias = $qb->select('endpoint_alias')
            ->from(self::TABLE)
            ->where($qb->expr()->eq(
                'site_root_page_id',
                $qb->createNamedParameter($siteRootPageId, Connection::PARAM_INT)
            ))
            ->executeQuery()
            ->fetchOne();

        return $alias === false ? '' : trim((string)$alias);
    }

    /**
     * Upsert the selected endpoint alias by site_root_page_id.
     */
    public function saveEndpointAlias(int $siteRootPageId, string $endpointAlias): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $fields = ['endpoint_alias' => trim($endpointAlias)];

        $exists = $connection->count('*', self::TABLE, ['site_root_page_id' => $siteRootPageId]) > 0;
        if ($exists) {
            $connection->update(self::TABLE, $fields, ['site_root_page_id' => $siteRootPageId]);
        } else {
            $connection->insert(self::TABLE, $fields + ['site_root_page_id' => $siteRootPageId]);
        }
    }
}

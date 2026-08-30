<?php

declare(strict_types=1);

namespace OliverKroener\OkAiWriter\Service;

use OliverKroener\OkAiBase\Domain\Repository\EndpointRepository;
use OliverKroener\OkAiBase\Domain\Repository\PromptRepository;
use OliverKroener\OkAiBase\Prompt\PromptDefaults;
use OliverKroener\OkAiWriter\Domain\Repository\AiWriterConfigurationRepository;

/**
 * Resolves which ok_ai_base endpoint the AI Writer should use for a site.
 * The actual model credentials are owned by ok_ai_base; this only carries
 * the per-site endpoint *selection* (empty = use the site's default endpoint).
 *
 * It also builds the two option lists the CKEditor dialog offers the editor:
 * the chat endpoints usable for the site ("model") and the shared prompt
 * library entries ("prompt"), each with the site/extension default first.
 */
class ConfigurationService
{
    /** The prompt the AI Text dialog uses when the editor picks nothing else. */
    public const DEFAULT_PROMPT_IDENTIFIER = PromptDefaults::AI_WRITER_SEO_HTML;

    /** Prompt category that is offered first — these are written for the RTE. */
    private const PREFERRED_PROMPT_CATEGORY = 'ai_writer';

    public function __construct(
        private readonly AiWriterConfigurationRepository $configurationRepository,
        private readonly EndpointRepository $endpointRepository,
        private readonly PromptRepository $promptRepository,
    ) {}

    public function getSelectedAlias(int $siteRootPageId = 0): string
    {
        if ($siteRootPageId <= 0) {
            return '';
        }

        return $this->configurationRepository->findEndpointAlias($siteRootPageId);
    }

    /**
     * Chat endpoints the editor may pick from, default first.
     *
     * The default is the alias configured for the site in the AI Writer module;
     * when that is empty (or points at an endpoint this site cannot use) the
     * endpoint flagged as the site default wins, then simply the first one.
     *
     * @return list<array{alias: string, title: string, model: string, provider: string, isDefault: bool}>
     */
    public function getEndpointOptions(int $siteRootPageId = 0): array
    {
        $endpoints = array_values(array_filter(
            $this->endpointRepository->findAllForSite($siteRootPageId),
            static fn(array $endpoint): bool => $endpoint['type'] === 'chat' && $endpoint['alias'] !== ''
        ));
        if ($endpoints === []) {
            return [];
        }

        $defaultAlias = $this->resolveDefaultAlias($endpoints, $siteRootPageId);

        $options = array_map(static fn(array $endpoint): array => [
            'alias' => $endpoint['alias'],
            'title' => $endpoint['title'] !== '' ? $endpoint['title'] : $endpoint['alias'],
            'model' => $endpoint['model'],
            'provider' => $endpoint['provider'],
            'isDefault' => $endpoint['alias'] === $defaultAlias,
        ], $endpoints);

        // Default first, the rest alphabetically (as the repository returns them).
        usort(
            $options,
            static fn(array $a, array $b): int => [$b['isDefault'], $a['title']] <=> [$a['isDefault'], $b['title']]
        );

        return $options;
    }

    /**
     * Prompt library entries the editor may pick from, the AI Writer prompts
     * first and the SEO/HTML default at the very top.
     *
     * The built-in default is always offered, even before the prompt library
     * has been seeded — PromptService falls back to the PromptDefaults literal.
     *
     * @return list<array{identifier: string, title: string, category: string, isDefault: bool}>
     */
    public function getPromptOptions(): array
    {
        $prompts = [];
        foreach ($this->promptRepository->findAll() as $prompt) {
            if ($prompt['identifier'] === '') {
                continue;
            }
            $prompts[$prompt['identifier']] = [
                'identifier' => $prompt['identifier'],
                'title' => $prompt['title'] !== '' ? $prompt['title'] : $prompt['identifier'],
                'category' => $prompt['category'],
                'isDefault' => $prompt['identifier'] === self::DEFAULT_PROMPT_IDENTIFIER,
            ];
        }

        if (!isset($prompts[self::DEFAULT_PROMPT_IDENTIFIER])) {
            $prompts[self::DEFAULT_PROMPT_IDENTIFIER] = $this->defaultPromptOption();
        }

        $options = array_values($prompts);
        usort($options, static function (array $a, array $b): int {
            $rank = static fn(array $p): array => [
                $p['isDefault'] ? 0 : 1,
                $p['category'] === self::PREFERRED_PROMPT_CATEGORY ? 0 : 1,
                $p['category'],
                $p['title'],
            ];

            return $rank($a) <=> $rank($b);
        });

        return $options;
    }

    /**
     * True when the identifier may be used as a system prompt: it is either the
     * built-in default or a record in the shared prompt library.
     */
    public function isKnownPromptIdentifier(string $identifier): bool
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $identifier === self::DEFAULT_PROMPT_IDENTIFIER) {
            return $identifier === self::DEFAULT_PROMPT_IDENTIFIER;
        }

        return $this->promptRepository->findByIdentifier($identifier) !== null;
    }

    /**
     * True when the alias belongs to a chat endpoint this site may use — the
     * dialog sends whatever the editor picked, so it is re-checked server-side.
     */
    public function isAllowedEndpointAlias(string $alias, int $siteRootPageId = 0): bool
    {
        $alias = trim($alias);
        if ($alias === '') {
            return false;
        }

        foreach ($this->getEndpointOptions($siteRootPageId) as $endpoint) {
            if ($endpoint['alias'] === $alias) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{alias: string, title: string, model: string, provider: string, is_default: bool}> $endpoints
     */
    private function resolveDefaultAlias(array $endpoints, int $siteRootPageId): string
    {
        $aliases = array_column($endpoints, 'alias');

        $selected = $this->getSelectedAlias($siteRootPageId);
        if ($selected !== '' && in_array($selected, $aliases, true)) {
            return $selected;
        }

        foreach ($endpoints as $endpoint) {
            if ($endpoint['is_default']) {
                return $endpoint['alias'];
            }
        }

        return (string)($aliases[0] ?? '');
    }

    /**
     * @return array{identifier: string, title: string, category: string, isDefault: bool}
     */
    private function defaultPromptOption(): array
    {
        foreach (PromptDefaults::all() as $prompt) {
            if ($prompt['identifier'] === self::DEFAULT_PROMPT_IDENTIFIER) {
                return [
                    'identifier' => $prompt['identifier'],
                    'title' => $prompt['title'],
                    'category' => $prompt['category'],
                    'isDefault' => true,
                ];
            }
        }

        return [
            'identifier' => self::DEFAULT_PROMPT_IDENTIFIER,
            'title' => self::DEFAULT_PROMPT_IDENTIFIER,
            'category' => self::PREFERRED_PROMPT_CATEGORY,
            'isDefault' => true,
        ];
    }
}

<?php

declare(strict_types=1);

namespace OliverKroener\OkAiWriter\Controller;

use OliverKroener\OkAiBase\Domain\Dto\AiCallContext;
use OliverKroener\OkAiBase\Domain\Dto\ResolvedEndpoint;
use OliverKroener\OkAiBase\Log\AiFeature;
use OliverKroener\OkAiBase\Prompt\PromptDefaults;
use OliverKroener\OkAiBase\Service\AiClient;
use OliverKroener\OkAiBase\Service\EndpointResolver;
use OliverKroener\OkAiBase\Service\PromptService;
use OliverKroener\OkAiWriter\Service\ConfigurationService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\JsonResponse;

class AiTextController
{
    public function __construct(
        private readonly EndpointResolver $endpointResolver,
        private readonly AiClient $aiClient,
        private readonly PromptService $promptService,
        private readonly ConfigurationService $configurationService,
    ) {}

    /**
     * Option lists for the CKEditor dialog: the chat endpoints ("model") the
     * site may use and the shared prompt library entries, each with the default
     * first. Fetched when the dialog opens, so a newly added endpoint or prompt
     * shows up without a backend reload.
     */
    public function optionsAction(ServerRequestInterface $request): ResponseInterface
    {
        $siteRootPageId = (int)($request->getQueryParams()['siteRootPageId'] ?? 0);

        return new JsonResponse([
            'endpoints' => $this->configurationService->getEndpointOptions($siteRootPageId),
            'prompts' => $this->configurationService->getPromptOptions(),
        ]);
    }

    public function generateAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $body = json_decode((string)$request->getBody(), true);
            $clientMessages = $body['messages'] ?? null;
            $prompt = trim($body['prompt'] ?? '');

            $endpoint = $this->resolveEndpoint($body);
            if ($endpoint instanceof JsonResponse) {
                return $endpoint;
            }

            [$systemPrompt, $promptIdentifier] = $this->resolveSystemPrompt($body);
            $systemMessage = [
                'role' => 'system',
                'content' => $systemPrompt,
            ];

            if (is_array($clientMessages) && count($clientMessages) > 0) {
                $apiMessages = [$systemMessage];
                foreach ($clientMessages as $msg) {
                    if (
                        isset($msg['role'], $msg['content'])
                        && in_array($msg['role'], ['user', 'assistant'], true)
                        && is_string($msg['content'])
                        && trim($msg['content']) !== ''
                    ) {
                        $apiMessages[] = [
                            'role' => $msg['role'],
                            'content' => trim($msg['content']),
                        ];
                    }
                }
                if (count($apiMessages) < 2) {
                    return new JsonResponse(['error' => 'No valid messages provided.'], 400);
                }
            } elseif ($prompt !== '') {
                $apiMessages = [$systemMessage, ['role' => 'user', 'content' => $prompt]];
            } else {
                return new JsonResponse(['error' => 'Missing messages or prompt.'], 400);
            }

            return $this->callApi($endpoint, $apiMessages, 2000, AiCallContext::for(
                AiFeature::AI_WRITER_GENERATE,
                $promptIdentifier,
                (int)($body['siteRootPageId'] ?? 0)
            ));
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    public function translateAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $body = json_decode((string)$request->getBody(), true);
            $content = trim($body['content'] ?? '');
            $language = trim($body['language'] ?? '');

            if ($content === '' || $language === '') {
                return new JsonResponse(['error' => 'Missing content or language.'], 400);
            }

            $endpoint = $this->resolveEndpoint($body);
            if ($endpoint instanceof JsonResponse) {
                return $endpoint;
            }

            $apiMessages = [
                [
                    'role' => 'system',
                    'content' => $this->promptService->render(
                        PromptDefaults::AI_WRITER_HTML_TRANSLATOR,
                        [],
                        PromptDefaults::get(PromptDefaults::AI_WRITER_HTML_TRANSLATOR)
                    ),
                ],
                [
                    'role' => 'user',
                    'content' => 'Translate the following HTML content to ' . $language . ":\n\n" . $content,
                ],
            ];

            return $this->callApi($endpoint, $apiMessages, 4000, AiCallContext::for(
                AiFeature::AI_WRITER_TRANSLATE,
                PromptDefaults::AI_WRITER_HTML_TRANSLATOR,
                (int)($body['siteRootPageId'] ?? 0)
            ));
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * The system prompt for a generation: the prompt library entry the editor
     * picked in the dialog, or the AI Writer default. An unknown identifier
     * (stale dialog, tampered request) falls back to the default instead of
     * silently running with no system prompt.
     *
     * Returns the rendered text *and* the identifier it came from, so the call
     * log records which prompt was actually used.
     *
     * @param array<string, mixed> $body
     * @return array{0: string, 1: string} [system prompt, prompt identifier]
     */
    private function resolveSystemPrompt(array $body): array
    {
        $identifier = trim((string)($body['promptIdentifier'] ?? ''));
        if ($identifier !== '' && $this->configurationService->isKnownPromptIdentifier($identifier)) {
            $rendered = trim($this->promptService->render($identifier, []));
            if ($rendered !== '') {
                return [$rendered, $identifier];
            }
        }

        return [
            $this->promptService->render(
                PromptDefaults::AI_WRITER_SEO_HTML,
                [],
                PromptDefaults::get(PromptDefaults::AI_WRITER_SEO_HTML)
            ),
            PromptDefaults::AI_WRITER_SEO_HTML,
        ];
    }

    /**
     * Resolve the AI endpoint purely via ok_ai_base: the selected alias wins,
     * otherwise the site's default endpoint. Model credentials live in ok_ai_base.
     *
     * @param array<string, mixed> $body
     */
    private function resolveEndpoint(array $body): ResolvedEndpoint|JsonResponse
    {
        $siteRootPageId = (int)($body['siteRootPageId'] ?? 0);
        $alias = trim((string)($body['endpointAlias'] ?? ''));

        // The dialog lets the editor pick a model, so the alias is re-checked
        // against the endpoints this site may use; anything else falls back to
        // the site default rather than reaching an unrelated endpoint.
        if ($alias !== '' && !$this->configurationService->isAllowedEndpointAlias($alias, $siteRootPageId)) {
            $alias = '';
        }

        $resolved = $this->endpointResolver->resolve($alias !== '' ? $alias : null, $siteRootPageId);
        if ($resolved !== null && $resolved->isConfigured()) {
            return $resolved;
        }

        return new JsonResponse(['error' => 'No AI endpoint is configured. Please set up an ok_ai_base endpoint.'], 400);
    }

    /**
     * @param list<array{role: string, content: string}> $apiMessages
     */
    private function callApi(
        ResolvedEndpoint $endpoint,
        array $apiMessages,
        int $maxTokens = 2000,
        ?AiCallContext $context = null,
    ): JsonResponse {
        try {
            $result = $this->aiClient->chat($endpoint, $apiMessages, [
                'temperature' => 0.3,
                'maxTokens' => $maxTokens,
                'stripCodeFences' => true,
            ], $context);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 502);
        }

        return new JsonResponse($result['raw']);
    }
}

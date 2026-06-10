<?php

declare(strict_types=1);

namespace OliverKroener\OkAiWriter\Controller\Backend;

use OliverKroener\OkAiBase\Domain\Repository\EndpointRepository;
use OliverKroener\OkAiWriter\Domain\Repository\AiWriterConfigurationRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsController]
class ConfigurationController
{
    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly AiWriterConfigurationRepository $configurationRepository,
        private readonly EndpointRepository $endpointRepository,
        private readonly SiteFinder $siteFinder,
        private readonly UriBuilder $uriBuilder,
        private readonly IconFactory $iconFactory,
    ) {}

    public function editAction(ServerRequestInterface $request): ResponseInterface
    {
        $id = (int)($request->getQueryParams()['id'] ?? 0);
        $view = $this->moduleTemplateFactory->create($request);

        $languageService = $this->getLanguageService();
        $moduleTitle = $languageService->sL(
            'LLL:EXT:ok_ai_writer/Resources/Private/Language/locallang_be_module.xlf:module.title'
        );

        $pageInfo = BackendUtility::readPageAccess(
            $id,
            $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW)
        ) ?: [];

        $view->setTitle($moduleTitle, $pageInfo['title'] ?? '');

        if ($pageInfo !== []) {
            $view->getDocHeaderComponent()->setMetaInformation($pageInfo);
        }

        if ($id === 0) {
            $view->assign('noPageSelected', true);
            return $view->renderResponse('Backend/Configuration/Edit');
        }

        try {
            $site = $this->siteFinder->getSiteByPageId($id);
            $siteRootPageId = $site->getRootPageId();
        } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException) {
            $view->assign('noSiteFound', true);
            return $view->renderResponse('Backend/Configuration/Edit');
        }

        $endpoints = $this->endpointRepository->findAllForSite($siteRootPageId);
        $defaultAlias = '';
        foreach ($endpoints as $endpoint) {
            if ($endpoint['is_default']) {
                $defaultAlias = $endpoint['alias'];
                break;
            }
        }

        $saveUrl = (string)$this->uriBuilder->buildUriFromRoute(
            'web_okaiwriter.save',
            ['id' => $id]
        );

        $this->configureDocHeader($view);

        $view->assignMultiple([
            'selectedAlias' => $this->configurationRepository->findEndpointAlias($siteRootPageId),
            'endpoints' => $endpoints,
            'defaultAlias' => $defaultAlias,
            'hasEndpoints' => $endpoints !== [],
            'siteRootPageId' => $siteRootPageId,
            'siteIdentifier' => $site->getIdentifier(),
            'saveUrl' => $saveUrl,
        ]);

        return $view->renderResponse('Backend/Configuration/Edit');
    }

    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $id = (int)($request->getQueryParams()['id'] ?? $parsedBody['id'] ?? 0);
        $data = $parsedBody['data'] ?? [];

        $configPageId = 0;
        if ($id > 0) {
            try {
                $site = $this->siteFinder->getSiteByPageId($id);
                $configPageId = $site->getRootPageId();
            } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException) {
                // no site found
            }
        }

        if ($configPageId > 0) {
            $this->configurationRepository->saveEndpointAlias(
                $configPageId,
                trim((string)($data['endpointAlias'] ?? ''))
            );

            $this->addFlashMessage('message.saved.title', 'message.saved.body', ContextualFeedbackSeverity::OK);
        }

        return new RedirectResponse(
            (string)$this->uriBuilder->buildUriFromRoute('web_okaiwriter', ['id' => $id])
        );
    }

    private function configureDocHeader($view): void
    {
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();

        $saveButton = $buttonBar->makeInputButton()
            ->setTitle($this->getLanguageService()->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:rm.saveDoc'))
            ->setName('_savedok')
            ->setValue('1')
            ->setShowLabelText(true)
            ->setForm('aiWriterConfigForm')
            ->setIcon($this->iconFactory->getIcon(
                'actions-document-save',
                class_exists(\TYPO3\CMS\Core\Imaging\IconSize::class)
                    ? \TYPO3\CMS\Core\Imaging\IconSize::SMALL
                    : \TYPO3\CMS\Core\Imaging\Icon::SIZE_SMALL
            ));

        $buttonBar->addButton($saveButton, ButtonBar::BUTTON_POSITION_LEFT, 2);
    }

    private function addFlashMessage(string $titleKey, string $bodyKey, ContextualFeedbackSeverity $severity): void
    {
        $languageService = $this->getLanguageService();
        $flashMessage = GeneralUtility::makeInstance(
            FlashMessage::class,
            $languageService->sL('LLL:EXT:ok_ai_writer/Resources/Private/Language/locallang_be_module.xlf:' . $bodyKey),
            $languageService->sL('LLL:EXT:ok_ai_writer/Resources/Private/Language/locallang_be_module.xlf:' . $titleKey),
            $severity,
            true
        );
        GeneralUtility::makeInstance(FlashMessageService::class)
            ->getMessageQueueByIdentifier()
            ->enqueue($flashMessage);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}

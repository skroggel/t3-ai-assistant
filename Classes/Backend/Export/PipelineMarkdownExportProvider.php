<?php
declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, version 3.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Madj2k\AiAssistant\Backend\Export;

use Madj2k\AiAssistant\Assistant\Domain\Repository\AssistantProfileRepository;
use Madj2k\AiAssistant\Assistant\Presentation\UIComponents\UIComponentProvider as UiComponentProvider;
use Madj2k\AiAssistant\Assistant\Presentation\Rules\PresentationRuleProvider;
use Madj2k\AiCore\Assistant\Export\PipelineMarkdownExporter;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Class PipelineMarkdownExportProvider
 *
 * Provides assistant profile choices and Markdown pipeline exports.
 *
 * @author Steffen Kroggel <developer@steffenkroggel.de>
 * @copyright Steffen Kroggel <developer@steffenkroggel.de>, Maximilian Fäßler <maximilian@faesslerweb.de>
 * @package Madj2k\AiAssistant
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License, version 3
 */
final readonly class PipelineMarkdownExportProvider
{
    public function __construct(
        private AssistantProfileRepository $profileRepository,
        private PipelineMarkdownExporter $exporter,
        private UiComponentProvider $uiComponentProvider,
        private PresentationRuleProvider $presentationRuleProvider,
        private SiteFinder $siteFinder,
    ) {
    }

    /**
     * @param ServerRequestInterface $request Backend request.
     * @return array<string,mixed> View data.
     */
    public function getViewData(ServerRequestInterface $request): array
    {
        $query = $request->getQueryParams();
        $selectedLanguage = trim((string)($query['language'] ?? ''));
        $profiles = [];
        foreach ($this->profileRepository->findAll() as $profile) {
            $profiles[] = ['uid' => $profile->getUid(), 'title' => $profile->getTitle()];
        }

        $selectedUid = (int)(
            $query['assistantProfile']
            ?? $query['tx_aiassistant']['assistantProfile']
            ?? $query['tx_aiassistant_web_aiassistant']['assistantProfile']
            ?? 0
        );
        $profile = $selectedUid > 0 ? $this->profileRepository->findByUid($selectedUid) : null;

        return [
            'pipelineExportProfiles' => $profiles,
            'pipelineExportLanguages' => $this->getAvailableLanguages(),
            'pipelineExportLanguage' => $selectedLanguage,
            'pipelineExportProfileUid' => $selectedUid,
            'pipelineExportMarkdown' => $profile === null ? '' : $this->exportProfile($profile, $selectedLanguage),
        ];
    }

    /**
     * Exports one assistant profile by UID.
     *
     * @param int $profileUid Assistant profile UID.
     * @return string|null Markdown export or null when the profile is unknown.
     */
    public function export(int $profileUid, string $language = ''): ?string
    {
        $profile = $profileUid > 0 ? $this->profileRepository->findByUid($profileUid) : null;

        return $profile === null ? null : $this->exportProfile($profile, $language);
    }

    private function exportProfile(object $profile, string $language = ''): string
    {
        return $this->exporter->export(
            $profile,
            $this->uiComponentProvider->getDefinitionsForProfile((int)$profile->getUid()),
            $this->presentationRuleProvider->getAll(),
            $language,
        );
    }

    /**
     * Returns unique languages configured on all TYPO3 sites.
     *
     * @return array<string,string> Language code to display title.
     */
    private function getAvailableLanguages(): array
    {
        $languages = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            foreach ($site->getLanguages() as $language) {
                $code = str_replace('_', '-', $language->getLocale()->getName());
                $code = (string)preg_replace('/\.utf8$/i', '', $code);
                if ($code !== '') {
                    $languages[$code] = $language->getTitle() . ' (' . $code . ')';
                }
            }
        }

        asort($languages, SORT_NATURAL | SORT_FLAG_CASE);
        return $languages;
    }
}

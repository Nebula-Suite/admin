<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Preview;

use Magento\Email\Model\AbstractTemplate;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\State;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Filter\Input\MaliciousCode;
use Magento\Framework\View\DesignInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renders a live preview of an email template/header/footer.
 *
 * Mirrors \Magento\Email\Block\Adminhtml\Template\Preview::_toHtml() (emulate a
 * real store's design, run getProcessedTemplate() inside the frontend area),
 * but fixes the two things that make the stock preview useless for a live
 * editor: it renders against a REAL store id supplied by the caller instead of
 * "any store view", and it renders with POPULATED variables (sample data or a
 * real record, resolved upstream by the controller) instead of an empty
 * variable array.
 */
class Renderer
{
    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly State $appState,
        private readonly MaliciousCode $maliciousCode,
        private readonly DesignInterface $design,
        private readonly LoggerInterface $logger,
        private readonly PreviewStyles $previewStyles
    ) {
    }

    /**
     * @param array $req Resolved preview request. Same shape as the
     *                    `PreviewRequest` in ts/email/types.ts, plus a `vars`
     *                    array the controller has already resolved (sample
     *                    data or a real record) and merged in.
     * @param bool $forSending Keeps the CSS as written, external files included, for
     *                         a mail that is sent. Never taken from the request.
     * @return array{html: string, warnings: string[], error: string|null}
     */
    public function render(array $req, bool $forSending = false): array
    {
        $storeId = (int) ($req['storeId'] ?? 0);
        $cssMode = (string) ($req['cssMode'] ?? 'theme');
        $customCss = (string) ($req['customCss'] ?? '');
        $forceThemeId = $req['forceThemeId'] ?? null;

        $vars = is_array($req['vars'] ?? null) ? $req['vars'] : [];
        if ($cssMode !== 'theme' && $customCss !== '') {
            $vars['custom_email_css'] = $customCss;
        }

        $type = ($req['type'] ?? 'html') === 'text'
            ? TemplateTypesInterface::TYPE_TEXT
            : TemplateTypesInterface::TYPE_HTML;

        /** @var \Magento\Email\Model\Template $template */
        $template = $this->templateFactory->create();
        $template->setTemplateType($type);
        // Only the rendered output is purified: the purifier URL-encodes `{{...}}` in src and href.
        $template->setTemplateText((string) ($req['text'] ?? ''));
        $template->setTemplateStyles((string) ($req['styles'] ?? ''));
        $template->setVars($vars);

        $warnings = [];
        $error = null;
        $html = '';

        try {
            $template->emulateDesign($storeId);

            try {
                if (!empty($forceThemeId)) {
                    // AbstractTemplate::setForcedTheme($templateId, $theme) resolves the design
                    // area by looking $templateId up in email_templates.xml (Template\Config)
                    // and throws for anything not registered there. This editor deals in
                    // numeric DB template ids and free-form custom templates, not XML template
                    // codes, so that lookup does not apply. Email templates always render in
                    // the frontend area (AbstractTemplate::DEFAULT_DESIGN_AREA), so instead we
                    // force the theme directly on the shared design instance that
                    // emulateDesign() just configured for this store. Inside the try so a bad
                    // forced theme still reverts the emulation below.
                    $this->design->setDesignTheme((int) $forceThemeId, AbstractTemplate::DEFAULT_DESIGN_AREA);
                }

                $html = (string) $this->appState->emulateAreaCode(
                    AbstractTemplate::DEFAULT_DESIGN_AREA,
                    [$template, 'getProcessedTemplate'],
                    [$vars]
                );
                // The purifier drops the whole <head>, so its styles go back in after it.
                $headStyles = $template->isPlain() ? '' : $this->previewStyles->fromHead($html, !$forSending);
                $html = $this->maliciousCode->filter($html);

                if ($cssMode !== 'theme' && $customCss !== '') {
                    $html = $this->injectCustomCss(
                        $html,
                        $this->previewStyles->tag($customCss, sanitize: !$forSending)
                    );
                }
                $html = $headStyles . $html;

                if ($template->isPlain()) {
                    $html = '<pre>' . htmlspecialchars($html, ENT_QUOTES, 'UTF-8') . '</pre>';
                }
            } finally {
                // emulateDesign() succeeded, so ALWAYS revert it — a forced-theme
                // failure or a render error must not leave the shared design instance
                // emulating this store's frontend for the rest of the admin request.
                try {
                    $template->revertDesign();
                } catch (Throwable $ignored) {
                    // Best effort — the outer catch already owns error reporting.
                }
            }
        } catch (Throwable $e) {
            // Log the detail (commonly a misconfigured/undeployed FRONTEND theme —
            // "Required parameter 'theme_dir' was not passed") but never echo the raw
            // exception to the browser: it can carry filesystem/theme/config internals.
            $this->logger->error(
                'Nebula EmailTemplateEditor preview render failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
            $error = (string) __(
                'The preview could not be rendered. Check the store\'s frontend theme and the admin error log.'
            );
            $html = $this->errorHtml($error);
        }

        return ['html' => $html, 'warnings' => $warnings, 'error' => $error];
    }

    /**
     * Inject the author's custom CSS as a <style> block so the render reflects
     * cssMode=custom|both even though the theme's own template rendering has no
     * notion of it.
     */
    private function injectCustomCss(string $html, string $style): string
    {
        if (stripos($html, '</head>') !== false) {
            $replaced = preg_replace('/<\/head>/i', $style . '</head>', $html, 1);
            return $replaced ?? ($style . $html);
        }

        if (preg_match('/<body[^>]*>/i', $html) === 1) {
            $replaced = preg_replace('/(<body[^>]*>)/i', '$1' . $style, $html, 1);
            return $replaced ?? ($style . $html);
        }

        return $style . $html;
    }

    private function errorHtml(string $message): string
    {
        return '<div style="padding:16px;font-family:sans-serif;color:#b00">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }
}

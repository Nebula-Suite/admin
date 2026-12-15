<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\TaxRule;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Save extends AbstractTaxRule implements HttpPostActionInterface
{
    public function execute(): \Magento\Framework\Controller\ResultInterface
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $postData = $this->getRequest()->getPostValue();

        if (!$postData) {
            if ($this->isAjaxRequest()) {
                return $this->resultJsonFactory->create()->setData([
                    'success' => false,
                    'message' => (string) __('No tax rule data was submitted.'),
                ]);
            }

            return $resultRedirect->setPath('tax/rule/index');
        }

        // Read the id BEFORE the assignment below: phpstan narrows $postData to the shape it can
        // see once a literal key is written to it, after which it believes
        // `$postData['tax_calculation_rule_id'] ?? 0` is always 0. Same behaviour, no false positive.
        $ruleId = (int) ($postData['tax_calculation_rule_id'] ?? 0);
        $postData['calculate_subtotal'] = (int) $this->getRequest()->getParam('calculate_subtotal', 0);

        try {
            // Both save events fire around this entity's own persistence. A before-observer's
            // rewrite reaches populateTaxRule(), so it can change what is persisted rather than only
            // observe it. See SavePipeline::around().
            $saved = $this->savePipeline->around(
                'tax_rule_edit',
                $postData,
                ['entityId' => $ruleId ?: null],
                fn (array $payload): array => [
                    'entityId' => $this->ruleService->save($this->populateTaxRule($payload))->getId(),
                ]
            );

            $this->messageManager->addSuccess(__('You saved the tax rule.'));

            if ($this->isAjaxRequest()) {
                return $this->resultJsonFactory->create()->setData([
                    'success' => true,
                    'message' => (string) __('You saved the tax rule.'),
                    'redirectUrl' => $this->getUrl('tax/rule/index'),
                    'entityId' => (int) $saved['entityId'],
                ]);
            }

            return $resultRedirect->setPath('tax/rule/index');
        } catch (\Magento\Framework\Exception\LocalizedException $exception) {
            $message = $exception->getMessage();
        } catch (\Exception) {
            $message = (string) __('We can\'t save this tax rule right now.');
        }

        $this->backendSession->setRuleData($postData);
        $this->registerFormDataFromSession();

        if ($ruleId > 0) {
            $this->registerValue('tax_rule_id', $ruleId);
        }

        $this->messageManager->addError($message);

        if ($this->isAjaxRequest()) {
            $payload = $this->createFormPayload($ruleId > 0);
            $payload['success'] = false;
            $payload['message'] = $message;

            return $this->resultJsonFactory->create()->setData($payload);
        }

        return $resultRedirect->setPath(
            $ruleId > 0 ? 'nebula/taxrule/edit' : 'nebula/taxrule/new',
            $ruleId > 0 ? ['rule' => $ruleId] : []
        );
    }
}
